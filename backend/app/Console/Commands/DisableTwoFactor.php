<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Auth\TwoFactorAuthentication;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;

/**
 * Break-glass for a Super Admin who lost the authenticator device and every
 * recovery code (Phase 16b; docs/operations/RUNBOOK.md §12): needs a shell on
 * the server. Turns two-factor off, ends every session of the account and
 * is logged (security log `via: console`, audit log without an actor). Never
 * reads the key, so it also works when the key cannot be decrypted.
 */
class DisableTwoFactor extends Command
{
    protected $signature = 'auth:two-factor:disable {login : The e-mail or phone the Super Admin signs in with} {--force : Do not ask for confirmation}';

    protected $description = 'Turn off two-factor authentication of a Super Admin who lost the device and the recovery codes (ends every session)';

    public function handle(TwoFactorAuthentication $twoFactor): int
    {
        $identifier = PhoneNumber::normalizeLoginIdentifier((string) $this->argument('login'));
        $user = User::query()
            ->where('role', UserRole::SUPER_ADMIN)
            ->where(str_contains($identifier, '@') ? 'email' : 'phone', $identifier)
            ->first();

        if ($user === null) {
            $this->components->error('No Super Admin signs in with that e-mail or phone.');

            return self::FAILURE;
        }

        if (! $user->hasTwoFactorSecret()) {
            $this->components->info('Two-factor authentication is not set up for this account; nothing to do.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Turn off two-factor authentication of Super Admin #{$user->getKey()} and end every session?")) {
            $this->components->warn('Nothing changed.');

            return self::FAILURE;
        }

        $revoked = $twoFactor->disableFromConsole($user);
        $this->components->info("Two-factor authentication is off and {$revoked} session(s) ended. Set it up again at the next sign-in.");

        return self::SUCCESS;
    }
}
