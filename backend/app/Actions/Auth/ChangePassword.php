<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Events\Auth\PasswordChanged;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Changes the password and signs out every other device (all other tokens are
 * revoked); the session that made the change stays signed in.
 */
final class ChangePassword
{
    public function handle(User $user, string $newPassword, ?int $currentTokenId, ?string $ip): void
    {
        $revoked = DB::transaction(function () use ($user, $newPassword, $currentTokenId) {
            $user->forceFill(['password' => $newPassword])->save();

            return $user->tokens()
                ->when($currentTokenId !== null, fn ($query) => $query->whereKeyNot($currentTokenId))
                ->delete();
        });

        PasswordChanged::dispatch($user, $revoked, $ip);
    }
}
