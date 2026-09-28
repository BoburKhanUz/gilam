<?php

namespace Tests\Feature\Finance;

use App\Domain\Audit\AuditAction;
use App\Domain\DomainRuleViolation;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\RecordRefund;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsFinance;
use Tests\Concerns\BuildsPricedOrders;
use Tests\TestCase;

/** Refunds settle credit only (BUSINESS_RULES §13, FINANCE_ANALYTICS.md §6.2). */
class RefundTest extends TestCase
{
    use ActsInOrganization, BuildsFinance, BuildsPricedOrders, RefreshDatabase;

    private function url(Order $order): string
    {
        return "/api/v1/organization/orders/{$order->id}/refunds";
    }

    private function refund(Order $order, array $body, ?User $as = null)
    {
        return $this->signedInAs($as ?? $order->factory->owner)->postJson($this->url($order), ['method' => 'cash', ...$body]);
    }

    private function detail(Order $order, ?User $as = null): array
    {
        return $this->assertApiSuccess($this->signedInAs($as ?? $order->factory->owner)->getJson("/api/v1/organization/orders/{$order->id}"))['order'];
    }

    public function test_an_order_without_credit_cannot_be_refunded(): void
    {
        $catalog = $this->factoryWithCatalog();
        $unpaid = $this->pricedOrder($catalog);
        $paid = $this->pricedOrder($catalog);
        (new RecordPayment)->handle($paid, 189_980, PaymentMethod::CASH, $catalog['factory']->owner);
        $cancelledUnpaid = $this->newOrder($catalog['factory']);
        (new ChangeOrderStatus)->handle($cancelledUnpaid, OrderStatus::CANCELLED, note: 'Test reason');

        foreach ([$unpaid, $paid->fresh(), $cancelledUnpaid->fresh()] as $order) {
            $this->assertApiError($this->refund($order, ['amount' => 1]), 422)->assertJsonPath('code', 'no_credit');
            $this->assertArrayNotHasKey('refund', $this->detail($order)['staff_actions']);
        }
        $this->assertSame(0, Payment::where('type', PaymentType::REFUND)->count());
    }

    public function test_a_refund_never_exceeds_the_credit(): void
    {
        $order = $this->closedPaidOrder($this->factoryWithCatalog(), 50_000);

        $this->assertApiError($this->refund($order, ['amount' => 50_001]), 422)->assertJsonPath('code', 'refund_exceeds_credit');
        $this->assertSame(50_000, $order->fresh()->credit_amount);
        $this->assertSame(0, Payment::where('type', PaymentType::REFUND)->count());
    }

    public function test_partial_then_full_refund_of_a_cancelled_order(): void
    {
        $order = $this->closedPaidOrder($this->factoryWithCatalog(), 50_000);
        $this->assertSame(['max_amount' => 50_000], $this->detail($order)['staff_actions']['refund']);

        $first = $this->assertApiSuccess($this->refund($order, ['amount' => 20_000, 'method' => 'card', 'reference' => 'RRN-1', 'notes' => 'Returned at desk']), 201);
        $this->assertSame(['type' => 'refund', 'method' => 'card', 'status' => 'completed', 'amount' => 20_000, 'reference' => 'RRN-1'],
            array_intersect_key($first['payment'], array_flip(['type', 'method', 'status', 'amount', 'reference'])));
        $this->assertNotNull($first['payment']['paid_at']);
        $this->assertSame([30_000, 0, 30_000], array_values(array_intersect_key($first['order']['payment'], array_flip(['paid_amount', 'remaining_amount', 'credit_amount']))));
        $this->assertSame(['max_amount' => 30_000], $first['order']['staff_actions']['refund']);

        $second = $this->assertApiSuccess($this->refund($order, ['amount' => 30_000]), 201);
        $this->assertSame([0, 0, 0], array_values(array_intersect_key($second['order']['payment'], array_flip(['paid_amount', 'remaining_amount', 'credit_amount']))));
        $this->assertArrayNotHasKey('refund', $second['order']['staff_actions']);

        $this->assertApiError($this->refund($order->fresh(), ['amount' => 1]), 422)->assertJsonPath('code', 'no_credit');
        // The original payment row is untouched: refunds are new rows.
        $this->assertSame([50_000, 20_000, 30_000], Payment::where('order_id', $order->id)->orderBy('id')->pluck('amount')->all());
        $this->assertSame(['completed', 'completed', 'completed'], Payment::where('order_id', $order->id)->orderBy('id')->get()->map(fn ($p) => $p->status->value)->all());
    }

    public function test_a_rejected_order_is_refunded(): void
    {
        $order = $this->closedPaidOrder($this->factoryWithCatalog(), 40_000, OrderStatus::REJECTED);

        $response = $this->assertApiSuccess($this->refund($order, ['amount' => 40_000, 'method' => 'bank_transfer']), 201);
        $this->assertSame('rejected', $response['order']['status']);
        $this->assertSame(0, $response['order']['payment']['credit_amount']);
    }

    public function test_a_completed_overpaid_order_is_refunded_and_its_payment_state_follows(): void
    {
        $catalog = $this->factoryWithCatalog();
        $order = $this->overpaidOrder($catalog, complete: true);
        $state = fn () => collect($this->assertApiSuccess($this->asOwnerOf($catalog['factory'])->getJson('/api/v1/organization/orders'))['items'])
            ->firstWhere('id', $order->id)['payment_state'];

        $this->assertSame('completed', $order->status->value);
        $this->assertSame(37_020, $order->credit_amount);
        $this->assertSame('overpaid', $state());
        // The maximum is the credit, not what was paid (192,000).
        $this->assertSame(['max_amount' => 37_020], $this->detail($order)['staff_actions']['refund']);

        $this->assertApiSuccess($this->refund($order, ['amount' => 17_020]), 201);
        $this->assertSame('overpaid', $state());
        $this->assertApiSuccess($this->refund($order, ['amount' => 20_000, 'method' => 'online']), 201);
        $this->assertSame('paid', $state());
        $fresh = $order->fresh();
        $this->assertSame([154_980, 0, 0], [$fresh->paid_amount, $fresh->remaining_amount, $fresh->credit_amount]);
        // No more payments or refunds are possible.
        $this->assertFalse($this->detail($order)['staff_actions']['record_payment']);
    }

    public function test_refunds_reach_the_dashboard_journal_and_credits(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $cancelled = $this->closedPaidOrder($catalog, 50_000);
        $overpaid = $this->overpaidOrder($catalog);
        $before = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard'))['dashboard'];
        $this->assertSame(['outstanding' => 87_020, 'orders_with_credit' => 2], $before['credits']);

        $this->assertApiSuccess($this->refund($cancelled, ['amount' => 50_000, 'method' => 'cash']), 201);
        $this->assertApiSuccess($this->refund($overpaid, ['amount' => 7_020, 'method' => 'card']), 201);

        $d = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard'))['dashboard'];
        $this->assertSame(57_020, $d['refunds']);
        $this->assertSame(50_000 + 192_000, $d['cash_collected']);
        $this->assertSame(242_000 - 57_020, $d['net_cash']);
        $this->assertSame(['outstanding' => 30_000, 'orders_with_credit' => 1], $d['credits']);
        $this->assertSame([50_000, 7_020], [$d['by_method'][0]['refunds'], $d['by_method'][1]['refunds']]);

        $journal = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/payments?type=refund&period=today'));
        $this->assertCount(2, $journal['items']);
        $this->assertSame(57_020, $journal['totals']['refunds']);
        $all = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/payments?period=today'));
        $this->assertSame($d['net_cash'], $all['totals']['net']);
    }

    public function test_the_customer_app_sees_the_reduced_credit(): void
    {
        $catalog = $this->factoryWithCatalog();
        $customer = User::factory()->customer()->create();
        $link = FactoryCustomerFactory::new()->for($catalog['factory'])->forUser($customer)->create();
        $order = $this->overpaidOrder($catalog, customer: $link);
        $view = fn () => $this->assertApiSuccess($this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$order->id}"))['order'];

        $list = fn () => collect($this->assertApiSuccess($this->signedInAs($customer)->getJson('/api/v1/customer/orders'))['items'])->firstWhere('id', $order->id);

        $this->assertSame([37_020, 'overpaid'], [$view()['payment']['credit_amount'], $view()['payment']['state']]);
        $this->assertSame([37_020, 'overpaid'], [$list()['credit_amount'], $list()['payment_state']]);
        $this->assertApiSuccess($this->refund($order, ['amount' => 30_000]), 201);
        $this->assertSame([7_020, 'overpaid', 162_000], [$view()['payment']['credit_amount'], $view()['payment']['state'], $view()['payment']['paid_amount']]);
        $this->assertApiSuccess($this->refund($order, ['amount' => 7_020]), 201);
        $this->assertSame([0, 'paid'], [$view()['payment']['credit_amount'], $view()['payment']['state']]);
        $this->assertSame([0, 'paid', 154_980], [$list()['credit_amount'], $list()['payment_state'], $list()['paid_amount']]);
        $this->assertArrayNotHasKey('staff_actions', $view());
    }

    public function test_refund_is_audited_without_sensitive_data(): void
    {
        $order = $this->closedPaidOrder($this->factoryWithCatalog(), 50_000);
        $this->assertApiSuccess($this->refund($order, ['amount' => 12_000, 'method' => 'online', 'reference' => 'GW-TX-9']), 201);

        $log = AuditLog::where('action', AuditAction::PAYMENT_REFUNDED->value)->sole();
        $metadata = $log->metadata;
        ksort($metadata);
        $this->assertSame(['amount' => 12_000, 'credit_after' => 38_000, 'credit_before' => 50_000, 'method' => 'online', 'order_id' => $order->id], $metadata);
        $this->assertSame($order->factory_id, $log->factory_id);
        $this->assertSame($order->factory->owner_id, $log->actor_id);
        $this->assertSame('payment', $log->subject_type);
    }

    public function test_validation_and_client_controlled_fields(): void
    {
        $catalog = $this->factoryWithCatalog();
        $order = $this->closedPaidOrder($catalog, 50_000);
        $other = $this->closedPaidOrder($catalog, 10_000);

        foreach ([
            ['amount' => 0], ['amount' => -5], ['amount' => 1.5], ['amount' => 'abc'], ['amount' => null], ['amount' => 1_000_000_000_001],
            ['amount' => 100, 'method' => 'crypto'], ['amount' => 100, 'method' => null], ['amount' => 100, 'method' => 'CASH'],
            ['amount' => 100, 'order_id' => $other->id], ['amount' => 100, 'type' => 'payment'], ['amount' => 100, 'status' => 'pending'],
            ['amount' => 100, 'paid_at' => '2026-01-01 00:00:00'], ['amount' => 100, 'factory_id' => 1], ['amount' => 100, 'credit_amount' => 1],
            ['amount' => 100, 'reference' => str_repeat('r', 101)], ['amount' => 100, 'notes' => str_repeat('n', 501)],
        ] as $body) {
            $this->assertApiError($this->refund($order, $body), 422);
        }
        $this->assertSame(0, Payment::where('type', PaymentType::REFUND)->count());
        $this->assertSame([50_000, 10_000], [$order->fresh()->credit_amount, $other->fresh()->credit_amount]);

        // Amounts are refused at the boundary, as a field error (before any domain rule).
        foreach ([0, -5] as $amount) {
            $this->assertArrayHasKey('amount', $this->assertApiError($this->refund($order, ['amount' => $amount]), 422)->json('errors'));
        }
    }

    public function test_the_order_row_is_locked_before_the_credit_is_read(): void
    {
        $order = $this->closedPaidOrder($this->factoryWithCatalog(), 50_000);
        $this->actAsTenant($order->factory);

        DB::enableQueryLog();
        (new RecordRefund)->handle($order, 1_000, PaymentMethod::CASH);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $lock = collect($queries)->search(fn (string $q) => str_contains($q, 'from "orders"') && str_contains($q, 'for update'));
        $insert = collect($queries)->search(fn (string $q) => str_starts_with($q, 'insert into "payments"'));
        $this->assertIsInt($lock, 'the order row is locked');
        $this->assertIsInt($insert);
        $this->assertLessThan($insert, $lock, 'locked before the refund row is written');
    }

    public function test_domain_action_guards(): void
    {
        $order = $this->closedPaidOrder($this->factoryWithCatalog(), 50_000);
        $this->actAsTenant($order->factory);

        foreach ([0, -1] as $amount) {
            try {
                (new RecordRefund)->handle($order, $amount, PaymentMethod::CASH);
                $this->fail('A non-positive refund was accepted.');
            } catch (DomainRuleViolation $e) {
                $this->assertNull($e->rule);
            }
        }

        $payment = (new RecordRefund)->handle($order, 50_000, PaymentMethod::CASH);
        $this->assertSame(PaymentType::REFUND, $payment->type);
        $this->assertSame(0, $order->credit_amount); // the passed order is refreshed

        try {
            (new RecordRefund)->handle($order, 1, PaymentMethod::CASH);
            $this->fail('A refund without credit was accepted.');
        } catch (DomainRuleViolation $e) {
            $this->assertSame(RecordRefund::NO_CREDIT, $e->rule);
        }
    }

    public function test_permission_is_payments_create(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $order = $this->closedPaidOrder($catalog, 50_000);
        $viewer = $this->employeeOf($factory, [Permission::ORDERS_VIEW, Permission::PAYMENTS_VIEW, Permission::REPORTS_VIEW]);
        $cashier = $this->employeeOf($factory, [Permission::ORDERS_VIEW, Permission::PAYMENTS_CREATE]);

        $this->assertApiError($this->refund($order, ['amount' => 1_000], $viewer->user), 403);
        $this->assertArrayNotHasKey('refund', $this->detail($order, $viewer->user)['staff_actions']);

        $this->assertSame(['max_amount' => 50_000], $this->detail($order, $cashier->user)['staff_actions']['refund']);
        $this->assertApiSuccess($this->refund($order, ['amount' => 1_000], $cashier->user), 201);
        $this->assertSame($cashier->user_id, Payment::where('type', PaymentType::REFUND)->sole()->created_by);

        $this->assertApiError($this->signedInAs(User::factory()->customer()->create())->postJson($this->url($order), ['amount' => 1, 'method' => 'cash']), 403);
        $this->assertApiError($this->anonymous()->postJson($this->url($order), ['amount' => 1, 'method' => 'cash']), 401);
    }

    public function test_another_factorys_order_cannot_be_refunded(): void
    {
        $order = $this->closedPaidOrder($this->factoryWithCatalog(), 50_000);
        $stranger = $this->factoryWithCatalog()['factory'];

        $this->assertApiError($this->refund($order, ['amount' => 1_000], $stranger->owner), 404);
        $this->assertSame(50_000, $order->fresh()->credit_amount);
        $this->assertSame(0, Payment::where('type', PaymentType::REFUND)->count());
    }
}
