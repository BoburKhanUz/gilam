<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\CustomerAccount\CustomerProfiles;
use App\Models\CustomerProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The customer's own profile: identity from `users`, preferences and avatar
 * from `customer_profiles`. Explicit allow-list — no ids, role internals or
 * secrets.
 *
 * @mixin CustomerProfile
 */
class CustomerProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->user;

        return [
            'name' => $user->name,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'phone' => $user->phone,
            'email' => $user->email,
            'verification' => [
                'phone_verified' => $user->phone_verified_at !== null,
                'phone_verified_at' => $user->phone_verified_at?->toIso8601String(),
                'email_verified' => $user->email_verified_at !== null,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            ],
            // False for an account made with Telegram: there is nothing to change or confirm with.
            'has_password' => $user->password !== null,
            'preferred_locale' => $this->preferred_locale,
            'avatar_url' => CustomerProfiles::avatarUrl($this->resource),
            'status' => $user->status->value,
            'member_since' => $user->created_at?->toIso8601String(),
        ];
    }
}
