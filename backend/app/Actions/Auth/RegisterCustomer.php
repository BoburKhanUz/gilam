<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\Auth\UserRegistered;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

/** The only self-service account creation path. The role is fixed here, never taken from input. */
final class RegisterCustomer
{
    /**
     * @param  array{name: string, phone: string, email?: string|null, password: string}  $data
     * @return array{user: User, token: NewAccessToken}
     */
    public function handle(array $data, string $deviceName, ?string $ip): array
    {
        [$user, $token] = DB::transaction(function () use ($data, $deviceName) {
            $user = User::make([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'],
            ])->forceFill([
                'role' => UserRole::CUSTOMER,
                'status' => UserStatus::ACTIVE,
            ]);
            $user->save();
            $user->customerProfile()->create();

            return [$user, $user->issueAccessToken($deviceName)];
        });

        UserRegistered::dispatch($user, $ip);

        return ['user' => $user, 'token' => $token];
    }
}
