<?php

namespace Tests\Feature\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/** subscription_payments constraints (DATABASE_DESIGN.md, Phase 11). */
class SubscriptionLedgerSchemaTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    private function row(array $overrides): array
    {
        return [
            'amount' => 10_000, 'method' => 'cash', 'paid_at' => now(), 'period_starts_at' => now(), 'period_ends_at' => now()->addMonth(),
            'created_at' => now(), ...$overrides,
        ];
    }

    private function rejected(array $row, string $constraint): void
    {
        DB::beginTransaction();
        try {
            DB::table('subscription_payments')->insert($row);
            $this->fail("{$constraint} accepted the row");
        } catch (QueryException $e) {
            $this->assertStringContainsString($constraint, $e->getMessage());
        } finally {
            DB::rollBack();
        }
    }

    public function test_the_ledger_refuses_invalid_rows_and_cross_factory_links(): void
    {
        $a = Factory::factory()->create();
        $b = Factory::factory()->create();
        $sa = $this->subscribe($a, $this->allFeatures(), SubscriptionStatus::ACTIVE, '+10 days');
        $admin = User::factory()->superAdmin()->create();
        $base = ['factory_id' => $a->id, 'subscription_id' => $sa->id, 'recorded_by' => $admin->id];

        DB::table('subscription_payments')->insert($this->row($base));

        $this->rejected($this->row([...$base, 'amount' => 0]), 'subscription_payments_values_check');
        $this->rejected($this->row([...$base, 'period_ends_at' => now()->subDay()]), 'subscription_payments_values_check');
        $this->rejected($this->row([...$base, 'factory_id' => $b->id]), 'subscription_payments_factory_id_subscription_id_foreign');
        $this->rejected($this->row([...$base, 'method' => 'crypto']), 'subscription_payments_method_check');
        $this->rejected($this->row([...$base, 'recorded_by' => null]), 'recorded_by');
    }
}
