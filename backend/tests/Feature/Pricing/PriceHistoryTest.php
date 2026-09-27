<?php

namespace Tests\Feature\Pricing;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Pricing\ChangeServicePrice;
use App\Domain\Pricing\OrderCalculation;
use App\Domain\Pricing\PriceResolver;
use App\Domain\Pricing\QuoteCalculator;
use App\Domain\Services\ManageService;
use App\Enums\Permission;
use App\Models\ServicePrice;
use Carbon\CarbonImmutable;
use Database\Factories\ServiceFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsPricingScenarios;
use Tests\TestCase;

class PriceHistoryTest extends TestCase
{
    use ActsInOrganization, BuildsPricingScenarios, RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_an_existing_order_keeps_its_price_and_new_orders_take_the_new_one(): void
    {
        ['order' => $orderA, 'catalog' => $catalog] = $this->estimatedOrder();
        $this->app->make(ManageService::class)->changePrice($catalog['factory']->owner, $catalog['wash'], 15_000);

        $orderB = $this->newOrder($catalog['factory']);
        $itemB = (new AddOrderItem)->handle($orderB, $catalog['wash']->fresh(), length: '3.50', width: '2.10');

        $this->assertSame(12_000, $orderA->items()->orderBy('id')->first()->unit_price);
        $this->assertSame(123_200, $orderA->fresh()->estimated_total);
        $this->assertSame(123_200, $this->app->make(OrderCalculation::class)->estimate($orderA->fresh())->totals->total, 'recomputed from the snapshot');
        $this->assertSame(15_000, $itemB->unit_price);
        $this->assertSame(110_250, $itemB->estimated_amount);
    }

    public function test_several_changes_in_the_same_second_keep_one_open_price(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-10 10:00:00'));
        $catalog = $this->factoryWithCatalog(); // 12,000 since 2026-09-09
        $this->travelTo(CarbonImmutable::parse('2026-09-15 10:00:00'));
        $change = $this->app->make(ChangeServicePrice::class);

        foreach ([13_000, 14_000, 15_000] as $amount) {
            $change->handle($catalog['wash'], $amount);
        }

        $rows = ServicePrice::withoutGlobalScopes()->where('service_id', $catalog['wash']->id)->orderBy('id')->get();
        $this->assertSame([12_000, 13_000, 14_000, 15_000], $rows->pluck('amount')->all());
        $this->assertSame(1, $rows->whereNull('effective_to')->count());
        $this->assertSame(15_000, $catalog['wash']->fresh()->currentPrice->amount);
        $this->assertSame(15_000, $this->app->make(PriceResolver::class)->at($catalog['wash'], CarbonImmutable::parse('2026-09-15 10:00:00'))->amount,
            'zero-length periods never match; the latest wins');
    }

    public function test_as_of_lookup_follows_the_history(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-10 10:00:00'));
        $catalog = $this->factoryWithCatalog(); // 12,000 since 2026-09-09 10:00
        $wash = $catalog['wash'];
        $change = $this->app->make(ChangeServicePrice::class);

        $this->travelTo(CarbonImmutable::parse('2026-09-15 09:00:00'));
        $change->handle($wash, 13_000);
        $this->travelTo(CarbonImmutable::parse('2026-09-20 09:00:00'));
        $change->handle($wash, 15_000);

        $at = fn (string $t) => $this->app->make(PriceResolver::class)->at($wash, CarbonImmutable::parse($t))?->amount;
        $this->assertSame(12_000, $at('2026-09-15 08:59:59'));
        $this->assertSame(13_000, $at('2026-09-15 09:00:00'));
        $this->assertSame(13_000, $at('2026-09-19 23:59:59'));
        $this->assertSame(15_000, $at('2026-09-20 09:00:00'));
        $this->assertSame(15_000, $at('2027-01-01 00:00:00'));
        $this->assertSame(12_000, $at('2026-09-09 10:00:00'));
        $this->assertNull($at('2026-09-09 09:59:59'));

        $data = $this->assertApiSuccess($this->asOwnerOf($catalog['factory'])->getJson("/api/v1/organization/services/{$wash->id}/prices?at=2026-09-16T12:00:00Z"));
        $this->assertSame(13_000, $data['effective_price']['amount']);
        $this->assertCount(3, $data['prices']);
        $this->assertArrayNotHasKey('effective_price', $this->assertApiSuccess($this->asOwnerOf($catalog['factory'])->getJson("/api/v1/organization/services/{$wash->id}/prices")));
        $this->assertApiError($this->asOwnerOf($catalog['factory'])->getJson("/api/v1/organization/services/{$wash->id}/prices?at=yesterday-ish"), 422);
        $this->assertApiError($this->asEmployeeOf($catalog['factory'], [Permission::SERVICES_VIEW])->getJson("/api/v1/organization/services/{$wash->id}/prices?at=2026-09-16"), 403);
    }

    public function test_inactive_and_unpriced_services_are_refused_for_new_calculations_but_history_stays(): void
    {
        ['order' => $order, 'catalog' => $catalog] = $this->estimatedOrder();
        $this->app->make(ManageService::class)->setActive($catalog['factory']->owner, $catalog['wash'], false);

        try {
            (new AddOrderItem)->handle($this->newOrder($catalog['factory']), $catalog['wash']->fresh(), length: '1', width: '1');
            $this->fail('Inactive service ordered.');
        } catch (DomainRuleViolation) {
        }

        try {
            $this->app->make(QuoteCalculator::class)->quote($catalog['factory'], [['service_id' => $catalog['wash']->id, 'length' => '1', 'width' => '1']]);
            $this->fail('Inactive service quoted.');
        } catch (DomainRuleViolation) {
        }

        $unpriced = ServiceFactory::new()->for($catalog['factory'])->create();
        $this->expectException(DomainRuleViolation::class);
        try {
            $this->assertSame(123_200, $this->app->make(OrderCalculation::class)->estimate($order->fresh())->totals->total, 'history intact');
        } finally {
            $this->app->make(QuoteCalculator::class)->quote($catalog['factory'], [['service_id' => $unpriced->id, 'quantity' => '1']]);
        }
    }

    public function test_price_changes_lock_the_service_row(): void
    {
        $catalog = $this->factoryWithCatalog();
        DB::enableQueryLog();
        $this->app->make(ChangeServicePrice::class)->handle($catalog['wash'], 13_000);
        $sql = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();

        $this->assertMatchesRegularExpression('/from "services" where "services"\."id" = \? limit 1 for update/i', $sql);
    }
}
