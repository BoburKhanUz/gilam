<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Permission;
use App\Models\Factory;
use App\Models\Order;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsPricedOrders;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use ActsInOrganization, BuildsPricedOrders, RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function refund(Order $order, int $amount): void
    {
        (new Payment)->forceFill([
            'factory_id' => $order->factory_id, 'order_id' => $order->id, 'type' => PaymentType::REFUND,
            'method' => PaymentMethod::CASH, 'status' => PaymentStatus::COMPLETED, 'amount' => $amount, 'paid_at' => now(),
        ])->save();
        $order->forceFill(['paid_amount' => $order->paid_amount - $amount])->save();
    }

    public function test_metrics_follow_their_documented_definitions(): void
    {
        // 10:00 in Tashkent (UTC+5) on 2026-09-27.
        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));

        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];

        $done = $this->pricedOrder($catalog, complete: true);           // 189,980 billed; 12.915 m²
        (new RecordPayment)->handle($done, 189_980, PaymentMethod::CASH, $factory->owner);
        $this->refund($done->fresh(), 10_000);

        $open = $this->pricedOrder($catalog);                           // measuring, 189,980 due
        (new RecordPayment)->handle($open, 90_000, PaymentMethod::CARD, $factory->owner);

        $this->newOrder($factory);                                       // pending
        $cancelled = $this->newOrder($factory);
        (new ChangeOrderStatus)->handle($cancelled, OrderStatus::CANCELLED, note: 'Test reason');
        $rejected = $this->newOrder($factory);
        (new ChangeOrderStatus)->handle($rejected, OrderStatus::REJECTED, note: 'Test reason');

        ExpenseFactory::new()->for($factory)->create(['amount' => 50_000, 'spent_on' => '2026-09-27']);
        ExpenseFactory::new()->for($factory)->create(['amount' => 70_000, 'spent_on' => '2026-09-20']); // outside "today"

        // Another factory's activity never counts.
        $otherCatalog = $this->factoryWithCatalog();
        $this->pricedOrder($otherCatalog, complete: true);
        ExpenseFactory::new()->for($otherCatalog['factory'])->create(['amount' => 999_000, 'spent_on' => '2026-09-27']);

        $d = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard'))['dashboard'];

        // Phase 10 added type / previous / next; from / to / timezone are unchanged.
        $this->assertSame(['type' => 'today', 'from' => '2026-09-27', 'to' => '2026-09-27', 'timezone' => 'Asia/Tashkent',
            'previous' => ['from' => '2026-09-26', 'to' => '2026-09-26'], 'next' => null], $d['period']);
        $this->assertSame(['new' => 1, 'accepted' => 0, 'awaiting_measurement' => 1, 'in_process' => 0, 'ready' => 0, 'delivering' => 0], $d['pipeline']);
        $this->assertSame(['created' => 5, 'completed' => 1, 'cancelled' => 1, 'rejected' => 1], $d['orders']);
        $this->assertSame(189_980, $d['billed_order_value']);
        $this->assertSame(189_980, $d['average_order_value']);
        $this->assertSame('12.9150', $d['area_washed_sqm']);
        $this->assertSame(189_980 + 90_000, $d['cash_collected']);
        $this->assertSame(10_000, $d['refunds']);
        $this->assertSame(269_980, $d['net_cash']);
        $this->assertSame(50_000, $d['expenses']);
        $this->assertSame(219_980, $d['operating_result']);
        // done: 10,000 back after refund; open: 99,980 still due.
        $this->assertSame(['outstanding' => 109_980, 'orders_with_balance' => 2], $d['receivables']);
    }

    public function test_period_is_whole_business_timezone_dates(): void
    {
        // 23:30 UTC on 09-26 is 04:30 on 09-27 in Tashkent.
        $this->travelTo(CarbonImmutable::parse('2026-09-26 23:30:00', 'UTC'));
        $factory = Factory::factory()->create();
        $this->newOrder($factory);
        ExpenseFactory::new()->for($factory)->create(['amount' => 1_000, 'spent_on' => '2026-09-01']);

        $today = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard'))['dashboard'];
        $this->assertSame('2026-09-27', $today['period']['from']);
        $this->assertSame(1, $today['orders']['created']);

        $yesterday = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard?from=2026-09-26&to=2026-09-26'))['dashboard'];
        $this->assertSame(0, $yesterday['orders']['created']);

        $month = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard?from=2026-09-01&to=2026-09-30'))['dashboard'];
        $this->assertSame(1, $month['orders']['created']);
        $this->assertSame(1_000, $month['expenses']);
        $this->assertNull($month['average_order_value']);
    }

    public function test_period_validation(): void
    {
        $factory = Factory::factory()->create();
        $owner = $this->asOwnerOf($factory);

        $this->assertApiError($owner->getJson('/api/v1/organization/dashboard?from=2026-09-10&to=2026-09-01'), 422);
        $this->assertApiError($owner->getJson('/api/v1/organization/dashboard?from=2026-09-10'), 422);
        $this->assertApiError($owner->getJson('/api/v1/organization/dashboard?from=10.09.2026&to=11.09.2026'), 422);
        $this->assertApiError($owner->getJson('/api/v1/organization/dashboard?from=2025-01-01&to=2026-01-02'), 422);
        $this->assertApiSuccess($owner->getJson('/api/v1/organization/dashboard?from=2025-01-01&to=2026-01-01'));
    }

    public function test_requires_reports_view(): void
    {
        $factory = Factory::factory()->create();

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::ORDERS_VIEW])->getJson('/api/v1/organization/dashboard'), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::REPORTS_VIEW])->getJson('/api/v1/organization/dashboard'));
    }
}
