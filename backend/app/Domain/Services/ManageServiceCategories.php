<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Super Admin: the platform service catalogue. Categories are never deleted
 * — factories' services reference them — only deactivated, which hides them
 * from the customer app and from new mappings; existing mappings stay.
 * The code is fixed once created (apps may key icons or analytics on it).
 */
final class ManageServiceCategories
{
    private const EDITABLE = ['name_uz', 'name_ru', 'icon_key', 'sort_order'];

    public function __construct(private readonly AuditLogger $audit, private readonly ServiceCatalogue $catalogue) {}

    /** @param array<string, mixed> $data validated: code, name_uz, name_ru, icon_key, sort_order */
    public function create(User $admin, array $data): ServiceCategory
    {
        $category = DB::transaction(function () use ($admin, $data) {
            $category = new ServiceCategory(array_intersect_key($data, array_flip(['code', ...self::EDITABLE])));
            $category->forceFill(['is_active' => true])->save();

            $this->audit->record($admin, AuditAction::SERVICE_CATEGORY_CREATED, $category, ['code' => $category->code]);

            return $category->refresh();
        });
        $this->catalogue->forget();

        return $category;
    }

    /** @param array<string, mixed> $data validated: any of name_uz, name_ru, icon_key, sort_order */
    public function update(User $admin, ServiceCategory $category, array $data): ServiceCategory
    {
        $category->fill(array_intersect_key($data, array_flip(self::EDITABLE)));

        if (! $category->isDirty()) {
            return $category;
        }

        DB::transaction(function () use ($admin, $category) {
            $changes = AuditLogger::changes($category);
            $category->save();
            $this->audit->record($admin, AuditAction::SERVICE_CATEGORY_UPDATED, $category, ['code' => $category->code, 'changes' => $changes]);
        });
        $this->catalogue->forget();

        return $category;
    }

    public function setActive(User $admin, ServiceCategory $category, bool $active): ServiceCategory
    {
        if ($category->is_active === $active) {
            return $category;
        }

        DB::transaction(function () use ($admin, $category, $active) {
            $category->forceFill(['is_active' => $active])->save();
            $this->audit->record($admin, $active ? AuditAction::SERVICE_CATEGORY_ACTIVATED : AuditAction::SERVICE_CATEGORY_DEACTIVATED,
                $category, ['code' => $category->code]);
        });
        $this->catalogue->forget();

        return $category;
    }
}
