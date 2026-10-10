<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Domain\Pricing\ChangeServicePrice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A factory's price catalog. kind and pricing_unit are fixed at creation:
 * changing "12,000 per m²" into "12,000 per piece" would silently change what
 * the price means — create a new service instead.
 */
final class ManageService
{
    public function __construct(
        private readonly ChangeServicePrice $prices,
        private readonly AuditLogger $audit,
        private readonly ServiceCatalogue $catalogue,
    ) {}

    /** @param array<string, mixed> $data name, description, kind, pricing_unit, is_active, category_id */
    public function create(User $actor, array $data, ?int $initialPrice = null): Service
    {
        $service = DB::transaction(function () use ($actor, $data, $initialPrice) {
            $service = new Service(array_intersect_key($data, array_flip(['name', 'description', 'kind', 'pricing_unit', 'is_active', 'category_id'])));
            $service->forceFill([
                'sort_order' => (int) Service::query()->max('sort_order') + 1,
                'created_by' => $actor->id,
            ])->save();

            $this->audit->record($actor, AuditAction::SERVICE_CREATED, $service, [
                'name' => $service->name, 'kind' => $service->kind->value, 'pricing_unit' => $service->pricing_unit->value,
                'category_id' => $service->category_id,
            ]);

            if ($initialPrice !== null) {
                $this->changePrice($actor, $service, $initialPrice);
            }

            return $service;
        });
        $this->refreshCatalogue($service);

        return $service;
    }

    /** @param array<string, mixed> $data name, description, category_id (null = unlisted) */
    public function update(User $actor, Service $service, array $data): Service
    {
        $previousCategory = $service->category_id;

        DB::transaction(function () use ($actor, $service, $data) {
            $service->fill(array_intersect_key($data, array_flip(['name', 'description', 'category_id'])));
            $changes = AuditLogger::changes($service);

            if ($changes !== []) {
                $service->forceFill(['updated_by' => $actor->id])->save();
                $this->audit->record($actor, AuditAction::SERVICE_UPDATED, $service, ['changes' => $changes]);
            }
        });

        if ($service->category_id !== $previousCategory) {
            $this->catalogue->forget();
        }

        return $service;
    }

    public function setActive(User $actor, Service $service, bool $active): Service
    {
        DB::transaction(function () use ($actor, $service, $active) {
            $service->forceFill(['is_active' => $active, 'updated_by' => $actor->id])->save();
            $this->audit->record($actor, $active ? AuditAction::SERVICE_ACTIVATED : AuditAction::SERVICE_DEACTIVATED, $service);
        });
        $this->refreshCatalogue($service);

        return $service;
    }

    /** @param list<int> $serviceIds new display order (a subset keeps the others' positions after them) */
    public function reorder(User $actor, array $serviceIds): void
    {
        DB::transaction(function () use ($actor, $serviceIds) {
            $services = Service::query()->whereKey($serviceIds)->get()->keyBy('id');

            if ($services->count() !== count(array_unique($serviceIds))) {
                throw new DomainRuleViolation('Unknown service in the new order.');
            }

            foreach (array_values($serviceIds) as $position => $id) {
                $services[$id]->forceFill(['sort_order' => $position + 1])->save();
            }

            $this->audit->record($actor, AuditAction::SERVICES_REORDERED, metadata: ['order' => array_values($serviceIds)]);
        });
    }

    public function changePrice(User $actor, Service $service, int $amount): void
    {
        DB::transaction(function () use ($actor, $service, $amount) {
            $previous = $service->currentPrice?->amount;
            $this->prices->handle($service, $amount, $actor);
            $this->audit->record($actor, AuditAction::SERVICE_PRICE_CHANGED, $service, ['from' => $previous, 'to' => $amount]);
        });
        $this->refreshCatalogue($service);
    }

    /** A listed service changing who offers its category: the public counts follow at once. */
    private function refreshCatalogue(Service $service): void
    {
        if ($service->category_id !== null) {
            $this->catalogue->forget();
        }
    }
}
