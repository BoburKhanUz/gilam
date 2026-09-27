<?php

declare(strict_types=1);

namespace App\Domain\CustomerAccount;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Media\SingleFileCollection;
use App\Enums\UserRole;
use App\Models\CustomerProfile;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A platform customer's own profile: identity fields on `users`, preferences
 * and avatar on `customer_profiles`. The phone (login + walk-in linking key)
 * is not changeable until OTP verification exists (D4).
 */
final class CustomerProfiles
{
    public const AVATAR = 'avatar';

    public function __construct(private readonly SingleFileCollection $files, private readonly AuditLogger $audit) {}

    /** The customer's profile; created if a legacy account lacks one. */
    public function profileOf(User $customer): CustomerProfile
    {
        if ($customer->role !== UserRole::CUSTOMER) {
            throw new LogicException('Only customers have a customer profile.');
        }

        return $customer->customerProfile ?? tap($customer->customerProfile()->create(), fn () => $customer->load('customerProfile'));
    }

    /**
     * @param  array<string, mixed>  $data  name, first_name, last_name, email, preferred_locale
     * @return list<string> changed fields
     */
    public function update(User $customer, array $data): array
    {
        $profile = $this->profileOf($customer);

        return DB::transaction(function () use ($customer, $profile, $data) {
            $customer->fill(array_intersect_key($data, array_flip(['name', 'first_name', 'last_name', 'email'])));

            // A changed e-mail is no longer verified.
            if ($customer->isDirty('email')) {
                $customer->email_verified_at = null;
            }

            $profile->fill(array_intersect_key($data, array_flip(['preferred_locale'])));
            $changed = [...array_keys($customer->getDirty()), ...array_keys($profile->getDirty())];

            if ($changed !== []) {
                $customer->save();
                $profile->save();
                // Which fields changed — not their values (private data stays out of the log).
                $this->audit->record($customer, AuditAction::CUSTOMER_PROFILE_UPDATED, $profile, ['fields' => $changed]);
            }

            return $changed;
        });
    }

    public function setAvatar(User $customer, UploadedFile $file): Media
    {
        $profile = $this->profileOf($customer);

        return $this->files->replace($profile, self::AVATAR, "customers/{$profile->id}/avatar", $file, $customer,
            fn (Media $media) => $this->audit->record($customer, AuditAction::CUSTOMER_AVATAR_UPDATED, $profile, ['mime_type' => $media->mime_type]));
    }

    public function removeAvatar(User $customer): bool
    {
        $profile = $this->profileOf($customer);

        return $this->files->clear($profile, self::AVATAR,
            fn () => $this->audit->record($customer, AuditAction::CUSTOMER_AVATAR_REMOVED, $profile));
    }

    public static function avatarUrl(CustomerProfile $profile): ?string
    {
        return SingleFileCollection::url($profile, self::AVATAR);
    }
}
