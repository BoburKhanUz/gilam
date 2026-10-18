<?php

namespace Tests\Feature\Infrastructure;

use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/**
 * Phase 16c: production keeps one database connection per PHP-FPM worker
 * (DB_PERSISTENT, config/database.php; docs/operations/LOAD_TEST.md). A kept
 * connection must start every request clean: a transaction the previous
 * request left open (a fatal error, a timeout) is rolled back by PDO, and
 * with it any SET LOCAL (EnsureIdempotency).
 */
class PersistentConnectionTest extends TestCase
{
    public function test_connections_are_kept_only_when_turned_on(): void
    {
        $this->assertArrayNotHasKey(PDO::ATTR_PERSISTENT, $this->pgsqlOptions(null));
        $this->assertArrayNotHasKey(PDO::ATTR_PERSISTENT, $this->pgsqlOptions('false'));
        $this->assertSame([PDO::ATTR_PERSISTENT => true], $this->pgsqlOptions('true'));
    }

    public function test_a_kept_connection_starts_clean_after_a_request_left_its_transaction_open(): void
    {
        config(['database.connections.kept' => [...config('database.connections.pgsql'), 'options' => [PDO::ATTR_PERSISTENT => true]]]);

        $pid = DB::connection('kept')->selectOne('select pg_backend_pid() as pid')->pid;
        DB::connection('kept')->beginTransaction();
        DB::connection('kept')->statement('SET LOCAL lock_timeout = 1234');
        // The request ends without a commit: its PDO object goes away.
        DB::purge('kept');

        $state = DB::selectOne('select state, xact_start from pg_stat_activity where pid = ?', [$pid]);
        $this->assertSame('idle', $state->state, 'the session is kept, but not inside a transaction');
        $this->assertNull($state->xact_start);

        $next = DB::connection('kept');
        $this->assertSame($pid, $next->selectOne('select pg_backend_pid() as pid')->pid, 'the next request gets the same session');
        $this->assertSame('0', $next->selectOne('show lock_timeout')->lock_timeout, 'SET LOCAL ended with the transaction');
        DB::purge('kept');
    }

    /** @return array<int, mixed> config/database.php's pgsql options under DB_PERSISTENT=$value */
    private function pgsqlOptions(?string $value): array
    {
        $previous = getenv('DB_PERSISTENT');
        $this->setVariable($value);

        try {
            return (require config_path('database.php'))['connections']['pgsql']['options'];
        } finally {
            $this->setVariable($previous === false ? null : $previous);
        }
    }

    private function setVariable(?string $value): void
    {
        if ($value === null) {
            unset($_ENV['DB_PERSISTENT'], $_SERVER['DB_PERSISTENT']);
            putenv('DB_PERSISTENT');

            return;
        }
        $_ENV['DB_PERSISTENT'] = $_SERVER['DB_PERSISTENT'] = $value;
        putenv("DB_PERSISTENT={$value}");
    }
}
