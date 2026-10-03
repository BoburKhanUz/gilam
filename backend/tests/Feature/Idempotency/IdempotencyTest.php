<?php

namespace Tests\Feature\Idempotency;

use App\Http\Middleware\EnsureIdempotency;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Phase 15, QF2: an Idempotency-Key makes order placement, order payments
 * and subscription payments safe to retry — one logical write per key.
 */
class IdempotencyTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    private ?User $admin = null;

    private function key(): string
    {
        return (string) Str::uuid();
    }

    private function place(User $customer, int $factoryId, array $body, ?string $key): TestResponse
    {
        return $this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$factoryId}/orders", $body, $key === null ? [] : [EnsureIdempotency::HEADER => $key]);
    }

    private function pay(Factory $factory, int $orderId, array $body, ?string $key): TestResponse
    {
        return $this->asOwnerOf($factory)->postJson("/api/v1/organization/orders/{$orderId}/payments", $body, $key === null ? [] : [EnsureIdempotency::HEADER => $key]);
    }

    private function subscriptionPayment(Factory $factory, array $body, ?string $key, ?User $admin = null): TestResponse
    {
        $this->admin ??= User::factory()->superAdmin()->create();

        return $this->signedInAs($admin ?? $this->admin)->postJson("/api/v1/admin/factories/{$factory->id}/subscription/payments", $body, $key === null ? [] : [EnsureIdempotency::HEADER => $key]);
    }

    private function orders(): int
    {
        return Order::query()->withoutGlobalScopes()->count();
    }

    public function test_a_retried_order_placement_returns_the_first_result_and_creates_one_order(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $key = $this->key();
        $body = ['items' => $this->referenceItems($c), 'customer_note' => 'Call first'];

        $first = $this->place($customer, $c['factory']->id, $body, $key);
        $first->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $audits = AuditLog::query()->count();
        $notifications = UserNotification::query()->count();

        foreach (range(1, 3) as $_) {
            $again = $this->place($customer, $c['factory']->id, $body, $key);
            $again->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');
            $this->assertSame($first->getContent(), $again->getContent(), 'byte-identical replay');
        }

        $this->assertSame(1, $this->orders());
        $this->assertSame(1, DB::table('order_status_histories')->count());
        $this->assertSame($audits, AuditLog::query()->count(), 'nothing audited again');
        $this->assertSame($notifications, UserNotification::query()->count(), 'nobody notified again');
        $this->assertSame(1, DB::table('idempotency_keys')->count());
    }

    public function test_without_a_key_nothing_changes(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $body = ['items' => $this->referenceItems($c)];

        $this->place($customer, $c['factory']->id, $body, null)->assertStatus(201);
        $this->place($customer, $c['factory']->id, $body, null)->assertStatus(201);

        $this->assertSame(2, $this->orders());
        $this->assertSame(0, DB::table('idempotency_keys')->count());
    }

    public function test_the_same_key_with_a_different_request_is_refused(): void
    {
        $c = $this->factoryWithCatalog();
        $other = $this->factoryWithCatalog();
        $customer = $this->customer();
        $key = $this->key();
        $this->place($customer, $c['factory']->id, ['items' => $this->referenceItems($c)], $key)->assertStatus(201);

        foreach ([
            [$c['factory']->id, ['items' => $this->referenceItems($c), 'customer_note' => 'changed']],
            [$c['factory']->id, ['items' => [$this->referenceItems($c)[0]]]],
            [$other['factory']->id, ['items' => $this->referenceItems($other)]],
        ] as [$factoryId, $body]) {
            $refused = $this->place($customer, $factoryId, $body, $key);
            $refused->assertStatus(422)->assertJsonPath('code', EnsureIdempotency::KEY_REUSED)->assertJsonPath('success', false);
        }

        $this->assertSame(1, $this->orders());
    }

    public function test_body_key_order_does_not_change_the_request(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $key = $this->key();
        $this->place($customer, $c['factory']->id, ['customer_note' => 'x', 'items' => [['service_id' => $c['wash']->id, 'length' => '3.50', 'width' => '2.10']]], $key)->assertStatus(201);

        $this->place($customer, $c['factory']->id, ['items' => [['width' => '2.10', 'length' => '3.50', 'service_id' => $c['wash']->id]], 'customer_note' => 'x'], $key)
            ->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, $this->orders());
    }

    public function test_malformed_keys_are_refused_before_anything_happens(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();

        foreach (['', 'short', str_repeat('a', 101), 'has space in it 123456', 'ключ-ключ-ключ-ключ', "abc\ndefghijklmnopq", 'semi;colon;semi;colon'] as $bad) {
            $this->place($customer, $c['factory']->id, ['items' => $this->referenceItems($c)], $bad)
                ->assertStatus(422)->assertJsonStructure(['errors' => [EnsureIdempotency::HEADER]]);
        }

        $this->assertSame(0, $this->orders());
        $this->assertSame(0, DB::table('idempotency_keys')->count());
    }

    public function test_a_refused_request_releases_its_key(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $key = $this->key();
        $body = ['items' => $this->referenceItems($c)];
        $c['factory']->forceFill(['accepts_orders' => false])->save();

        $this->place($customer, $c['factory']->id, $body, $key)->assertStatus(422)->assertJsonPath('code', 'factory_not_accepting_orders');
        $this->assertSame(0, DB::table('idempotency_keys')->count(), 'nothing remembered for a refusal');

        $c['factory']->forceFill(['accepts_orders' => true])->save();
        $this->place($customer, $c['factory']->id, $body, $key)->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(1, $this->orders());
    }

    public function test_a_caller_without_access_never_claims_a_key(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $this->asEmployeeOf($c['factory'])->postJson("/api/v1/organization/orders/{$order->id}/payments", ['amount' => 1_000, 'method' => 'cash'],
            [EnsureIdempotency::HEADER => $this->key()])->assertStatus(403);
        $this->pay(Factory::factory()->create(), $order->id, ['amount' => 1_000, 'method' => 'cash'], $this->key())->assertStatus(404);
        $this->signedInAs($this->customer())->postJson("/api/v1/admin/factories/{$c['factory']->id}/subscription/payments", ['amount' => 1, 'method' => 'cash'],
            [EnsureIdempotency::HEADER => $this->key()])->assertStatus(403);

        $this->assertSame(0, DB::table('idempotency_keys')->count());
        $this->assertSame(0, Payment::query()->withoutGlobalScopes()->count());
    }

    public function test_keys_belong_to_one_user_and_one_operation(): void
    {
        $c = $this->factoryWithCatalog();
        $key = $this->key();
        $body = ['items' => $this->referenceItems($c)];

        $this->place($this->customer(), $c['factory']->id, $body, $key)->assertStatus(201);
        $this->place($this->customer(), $c['factory']->id, $body, $key)->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(2, $this->orders(), 'another customer\'s identical key is their own');

        $order = $this->manualOrder($c);
        $this->pay($c['factory'], $order->id, ['amount' => 1_000, 'method' => 'cash'], $key)->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->count(), 'a key used for an order is free for a payment');
    }

    public function test_a_retried_order_payment_is_recorded_once(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $key = $this->key();
        $body = ['amount' => 50_000, 'method' => 'cash', 'reference' => 'POS-1'];

        $first = $this->pay($c['factory'], $order->id, $body, $key);
        $first->assertStatus(201);
        $again = $this->pay($c['factory'], $order->id, $body, $key);
        $again->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->getContent(), $again->getContent());
        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->count());
        $this->assertSame(50_000, $order->fresh()->paid_amount);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.recorded')->count());

        $this->pay($c['factory'], $order->id, [...$body, 'amount' => 40_000], $key)->assertStatus(422)->assertJsonPath('code', EnsureIdempotency::KEY_REUSED);
        $second = $this->manualOrder($c);
        $this->pay($c['factory'], $second->id, $body, $key)->assertStatus(422)->assertJsonPath('code', EnsureIdempotency::KEY_REUSED);
        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->count());
    }

    public function test_an_overpayment_is_still_refused_and_not_remembered(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $key = $this->key();

        $this->pay($c['factory'], $order->id, ['amount' => $order->remaining_amount + 1, 'method' => 'cash'], $key)->assertStatus(422);
        $this->assertSame(0, DB::table('idempotency_keys')->count());
        $this->assertSame(0, Payment::query()->withoutGlobalScopes()->count());
    }

    public function test_a_retried_manual_order_is_created_once(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = FactoryCustomerFactory::new()->for($c['factory'])->create();
        $key = $this->key();
        $body = ['factory_customer_id' => $customer->id, 'items' => $this->referenceItems($c), 'internal_note' => 'walk-in'];

        $this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/orders', $body, [EnsureIdempotency::HEADER => $key])->assertStatus(201);
        $this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/orders', $body, [EnsureIdempotency::HEADER => $key])
            ->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, $this->orders());
    }

    public function test_a_retried_subscription_payment_extends_the_term_once(): void
    {
        $factory = Factory::factory()->create();
        $key = $this->key();
        $body = ['amount' => 199_000, 'method' => 'bank_transfer', 'reference' => 'BANK-7'];
        $end = fn () => DB::table('subscriptions')->where('factory_id', $factory->id)->value('current_period_ends_at');

        $first = $this->subscriptionPayment($factory, $body, $key);
        $first->assertStatus(201);
        $afterFirst = $end();
        $this->subscriptionPayment($factory, $body, $key)->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($afterFirst, $end(), 'the term is extended once');
        $this->assertSame(1, SubscriptionPayment::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'subscription.renewed')->count());

        $this->subscriptionPayment($factory, [...$body, 'amount' => 1], $key)->assertStatus(422)->assertJsonPath('code', EnsureIdempotency::KEY_REUSED);
        $this->subscriptionPayment($factory, $body, $this->key())->assertStatus(201);
        $this->assertSame(2, SubscriptionPayment::query()->count(), 'a new key is a new payment');
        $this->subscriptionPayment($factory, $body, $key, User::factory()->superAdmin()->create())->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(3, SubscriptionPayment::query()->count(), 'another administrator\'s key is their own');
    }

    public function test_a_stored_result_answers_for_24_hours_then_the_key_is_new(): void
    {
        // expires_at is stored to the second: start on a whole second so
        // "24 h minus 1 s" is never past it because the clock ran on.
        $this->freezeSecond();
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $key = $this->key();
        $body = ['items' => $this->referenceItems($c)];
        $this->place($customer, $c['factory']->id, $body, $key)->assertStatus(201);

        $this->travel(24)->hours(); // the documented retention (API README)
        $this->travel(-1)->seconds();
        $this->place($customer, $c['factory']->id, $body, $key)->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, $this->orders());

        $this->travel(2)->seconds();
        $this->place($customer, $c['factory']->id, $body, $key)->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(2, $this->orders());
        $this->assertSame(1, DB::table('idempotency_keys')->count(), 'the expired result was replaced');
    }

    public function test_prune_deletes_only_expired_results_and_runs_hourly(): void
    {
        $user = $this->customer();
        foreach ([[-2, 'a'], [-1, 'b'], [1, 'c']] as [$hours, $suffix]) {
            DB::table('idempotency_keys')->insert(['user_id' => $user->id, 'operation' => 'op', 'key' => str_repeat($suffix, 20), 'fingerprint' => str_repeat('0', 64),
                'response_status' => 201, 'response_body' => '{}', 'created_at' => now(), 'expires_at' => now()->addHours($hours)]);
        }

        $this->artisan('idempotency:prune')->expectsOutput('Idempotency keys deleted: 2')->assertSuccessful();
        $this->assertSame([str_repeat('c', 20)], DB::table('idempotency_keys')->pluck('key')->all());

        $event = collect($this->app->make(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'idempotency:prune'));
        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue(CarbonImmutable::now()->isValid());
    }

    public function test_the_header_is_allowed_and_the_replay_marker_exposed_for_browser_clients(): void
    {
        $this->assertContains('Idempotency-Key', config('cors.allowed_headers'));
        $this->assertContains('Idempotent-Replayed', config('cors.exposed_headers'));
    }
}
