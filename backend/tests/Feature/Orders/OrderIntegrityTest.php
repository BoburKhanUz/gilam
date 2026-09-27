<?php

namespace Tests\Feature\Orders;

use App\Domain\Orders\OrderWorkflow;
use App\Enums\OrderStatus;
use App\Models\OrderStatusHistory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/** The database backs the Phase 7 rules even if application code is bypassed. */
class OrderIntegrityTest extends TestCase
{
    use ActsInOrganization, BuildsOrders, RefreshDatabase;

    private function refusedByDatabase(callable $write, string $why): void
    {
        try {
            DB::transaction($write);
            $this->fail("The database accepted: {$why}");
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_status_history_is_append_only(): void
    {
        $order = $this->manualOrder($this->factoryWithCatalog());
        $history = OrderStatusHistory::withoutGlobalScopes()->where('order_id', $order->id)->firstOrFail();

        $this->refusedByDatabase(fn () => DB::table('order_status_histories')->where('id', $history->id)->update(['note' => 'rewritten']), 'history update');
        $this->refusedByDatabase(fn () => DB::table('order_status_histories')->where('id', $history->id)->delete(), 'history delete');
        $this->expectException(\LogicException::class);
        $history->forceFill(['note' => 'x'])->save();
    }

    public function test_history_rows_belong_to_the_orders_factory(): void
    {
        $order = $this->manualOrder($this->factoryWithCatalog());
        $other = $this->factoryWithCatalog()['factory'];
        $history = OrderStatusHistory::withoutGlobalScopes()->where('order_id', $order->id)->firstOrFail();

        $this->assertSame($order->factory_id, $history->factory_id);
        $this->assertSame(['event' => 'created', 'source' => 'manual', 'actor_role' => 'factory_owner'], array_intersect_key($history->metadata, array_flip(['event', 'source', 'actor_role'])));
        $this->refusedByDatabase(fn () => DB::table('order_status_histories')->insert([
            'factory_id' => $other->id, 'order_id' => $order->id, 'to_status' => 'accepted', 'metadata' => '{}', 'created_at' => now(),
        ]), 'history row in another factory');
    }

    public function test_status_needs_its_prerequisites(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);

        $this->refusedByDatabase(fn () => DB::table('orders')->where('id', $order->id)->update(['status' => 'washing']), 'washing without final price');
        $this->refusedByDatabase(fn () => DB::table('orders')->where('id', $order->id)->update(['status' => 'cancelled']), 'cancelled without cancelled_at');
        $this->refusedByDatabase(fn () => DB::table('orders')->where('id', $order->id)->update(['final_confirmed_at' => now(), 'final_confirmed_by' => $c['factory']->owner_id]), 'confirmation without final price');
        $this->refusedByDatabase(fn () => DB::table('orders')->where('id', $order->id)->update(['final_confirmed_by' => $c['factory']->owner_id]), 'half a confirmation');
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_cancelled_orders_owe_nothing_at_the_database_level(): void
    {
        $order = $this->manualOrder($this->factoryWithCatalog());
        DB::table('orders')->where('id', $order->id)->update(['paid_amount' => 30_000]);
        $this->assertSame([78_200, 0], [$order->fresh()->remaining_amount, $order->fresh()->credit_amount]);

        $this->app->make(OrderWorkflow::class)->cancelByStaff($order->fresh(), $order->factory->owner, 'Customer left');
        $this->assertSame([0, 30_000], [$order->fresh()->remaining_amount, $order->fresh()->credit_amount]);
    }

    public function test_order_numbers_are_unique_and_sequential(): void
    {
        $c = $this->factoryWithCatalog();
        $numbers = collect(range(1, 5))->map(fn () => $this->manualOrder($c)->order_number);

        $this->assertCount(5, $numbers->unique());
        $this->assertTrue($numbers->every(fn ($n) => preg_match('/^GW-\d{4}-\d{6}$/', $n) === 1));
        $this->assertSame($numbers->sort()->values()->all(), $numbers->all());
        $this->refusedByDatabase(fn () => DB::table('orders')->where('order_number', $numbers[1])->update(['order_number' => $numbers[0]]), 'duplicate order number');
    }
}
