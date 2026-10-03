<?php

namespace Tests\Feature\Platform;

use Tests\TestCase;

/**
 * The documented token lifetimes are the configuration defaults, so a
 * deployment that does not set the variables still gets them: Super Admin
 * (web panel) sessions 8 hours (Phase 12, D3), other tokens 30 days.
 * Docker Compose sets both variables, which is why this reads the
 * configuration file with them removed.
 */
class TokenLifetimeDefaultsTest extends TestCase
{
    private const VARIABLES = ['AUTH_ADMIN_TOKEN_TTL_MINUTES', 'AUTH_TOKEN_TTL_MINUTES'];

    public function test_token_lifetimes_default_to_8_hours_for_admins_and_30_days_otherwise(): void
    {
        $saved = [];
        foreach (self::VARIABLES as $name) {
            $saved[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }

        try {
            $auth = (require config_path('platform.php'))['auth'];
        } finally {
            foreach ($saved as $name => [$env, $server, $process]) {
                if ($env !== null) {
                    $_ENV[$name] = $env;
                }
                if ($server !== null) {
                    $_SERVER[$name] = $server;
                }
                if ($process !== false) {
                    putenv("{$name}={$process}");
                }
            }
        }

        $this->assertSame(480, $auth['admin_token_ttl_minutes']);
        $this->assertSame(43_200, $auth['token_ttl_minutes']);
    }
}
