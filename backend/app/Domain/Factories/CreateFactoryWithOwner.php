<?php

declare(strict_types=1);

namespace App\Domain\Factories;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Staff\StaffAccounts;
use App\Enums\FactoryStatus;
use App\Enums\UserRole;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Super Admin only: a factory and its owner are always created together. */
final class CreateFactoryWithOwner
{
    public function __construct(private readonly StaffAccounts $accounts, private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $factory  profile fields
     * @param  array<string, mixed>  $owner  first_name, last_name, phone, email, password
     */
    public function handle(User $admin, array $factory, array $owner): Factory
    {
        return DB::transaction(function () use ($admin, $factory, $owner) {
            $ownerUser = $this->accounts->create(UserRole::FACTORY_OWNER, $owner);

            $model = new Factory($factory);
            $model->forceFill([
                'owner_id' => $ownerUser->id,
                'status' => FactoryStatus::ACTIVE,
                'created_by' => $admin->id,
            ])->save();

            $this->audit->record($admin, AuditAction::FACTORY_CREATED, $model, factoryId: $model->id);
            $this->audit->record($admin, AuditAction::OWNER_CREATED, $ownerUser, ['phone' => $ownerUser->phone], factoryId: $model->id);

            return $model;
        });
    }
}
