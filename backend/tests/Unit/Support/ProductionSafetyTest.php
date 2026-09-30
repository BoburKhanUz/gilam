<?php

namespace Tests\Unit\Support;

use App\Support\ProductionSafety;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Phase 14, D9 (F9): production never starts with debug output on; development is unaffected. */
class ProductionSafetyTest extends TestCase
{
    public function test_production_with_debug_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_DEBUG must be false when APP_ENV=production');

        ProductionSafety::assertSafe('production', true);
    }

    public function test_every_other_combination_is_accepted(): void
    {
        foreach ([['production', false], ['local', true], ['local', false], ['testing', true], ['staging', true], ['Production', false]] as [$env, $debug]) {
            ProductionSafety::assertSafe($env, $debug);
        }

        $this->addToAssertionCount(1);
    }

    /** @return array{int, string} exit code and output of booting the real application */
    private function boot(string $env, string $debug): array
    {
        $process = new Process(['php', 'artisan', 'about', '--only=environment'], dirname(__DIR__, 3),
            ['APP_ENV' => $env, 'APP_DEBUG' => $debug]);
        $process->run();

        return [$process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    }

    public function test_the_application_refuses_to_boot_in_production_with_debug(): void
    {
        [$code, $output] = $this->boot('production', 'true');

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('APP_DEBUG must be false when APP_ENV=production', $output);
    }

    public function test_the_application_boots_in_production_without_debug_and_locally_with_debug(): void
    {
        foreach ([['production', 'false'], ['local', 'true']] as [$env, $debug]) {
            [$code, $output] = $this->boot($env, $debug);
            $this->assertSame(0, $code, "{$env} / debug {$debug}: {$output}");
        }
    }
}
