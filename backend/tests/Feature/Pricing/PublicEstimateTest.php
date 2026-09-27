<?php

namespace Tests\Feature\Pricing;

use App\Domain\Services\ManageService;
use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Models\Factory;
use Database\Factories\ServiceFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class PublicEstimateTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    /** @return array<string, mixed> */
    private function catalog(): array
    {
        return $this->factoryWithCatalog();
    }

    private function estimate(Factory $factory, array $body): TestResponse
    {
        return $this->postJson("/api/v1/factories/{$factory->id}/estimate", $body);
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        return collect(['orders', 'order_items', 'service_prices', 'services', 'audit_logs', 'factory_customers'])
            ->mapWithKeys(fn ($t) => [$t => md5(json_encode(DB::table($t)->orderBy('id')->get()))])->all();
    }

    public function test_the_reference_estimate_without_login(): void
    {
        $c = $this->catalog();

        $data = $this->assertApiSuccess($this->estimate($c['factory'], ['items' => [
            ['service_id' => $c['wash']->id, 'length' => '3.50', 'width' => '2.10'],
            ['service_id' => $c['disinfection']->id],
            ['service_id' => $c['delivery']->id],
        ]]));

        $this->assertFalse($data['is_final']);
        $this->assertSame($c['factory']->id, $data['factory']['id']);
        $e = $data['estimate'];
        $this->assertSame(['3.50', '2.10', '7.3500', 12_000, 88_200], [$e['lines'][0]['length'], $e['lines'][0]['width'], $e['lines'][0]['quantity'], $e['lines'][0]['unit_price'], $e['lines'][0]['amount']]);
        $this->assertSame('Carpet washing', $e['lines'][0]['service_name']);
        $this->assertSame([88_200, 20_000, 15_000, 0, 0, 123_200], [$e['subtotal'], $e['additional_total'], $e['delivery_total'], $e['discount'], $e['minimum_order_adjustment'], $e['total']]);
    }

    public function test_json_numbers_are_read_exactly_and_results_are_deterministic(): void
    {
        $c = $this->catalog();
        $body = ['items' => [['service_id' => $c['wash']->id, 'length' => 3.15, 'width' => 4.1], ['service_id' => $c['blanket']->id, 'quantity' => 2]]];

        $first = $this->assertApiSuccess($this->estimate($c['factory'], $body))['estimate'];
        $second = $this->assertApiSuccess($this->estimate($c['factory'], $body))['estimate'];

        $this->assertSame($first, $second);
        $this->assertSame(154_980 + 70_000, $first['total']);
        $this->assertSame('12.9150', $first['lines'][0]['quantity']);
    }

    public function test_minimum_order_is_applied_and_shown(): void
    {
        $c = $this->catalog();
        $c['factory']->forceFill(['minimum_order_amount' => 100_000])->save();

        $e = $this->assertApiSuccess($this->estimate($c['factory'], ['items' => [
            ['service_id' => $c['wash']->id, 'quantity' => '6.25'],   // 75,000
            ['service_id' => $c['delivery']->id],
        ]]))['estimate'];

        $this->assertSame([100_000, 25_000, 115_000], [$e['minimum_order_amount'], $e['minimum_order_adjustment'], $e['total']]);
    }

    public function test_the_client_cannot_dictate_money_or_the_factory(): void
    {
        $c = $this->catalog();
        $other = Factory::factory()->create();
        $item = ['service_id' => $c['wash']->id, 'length' => '3.50', 'width' => '2.10'];

        foreach ([
            ['items' => [[...$item, 'unit_price' => 1]]],
            ['items' => [[...$item, 'amount' => 1]]],
            ['items' => [[...$item, 'price' => 1]]],
            ['items' => [$item], 'total' => 1],
            ['items' => [$item], 'factory_id' => $other->id],
            ['items' => [$item], 'discount_type' => 'fixed', 'discount_value' => 50_000],
            ['items' => [$item], 'discount_code' => 'WELCOME'],
        ] as $body) {
            $this->assertApiError($this->estimate($c['factory'], $body), 422);
        }
    }

    public function test_measurement_validation(): void
    {
        $c = $this->catalog();
        $wash = $c['wash']->id;

        foreach ([
            [], ['items' => []], ['items' => [['length' => '1', 'width' => '1']]],
            ['items' => [['service_id' => $wash, 'length' => '-3', 'width' => '2']]],
            ['items' => [['service_id' => $wash, 'length' => '0', 'width' => '2']]],
            ['items' => [['service_id' => $wash, 'length' => '3.505', 'width' => '2']]],
            ['items' => [['service_id' => $wash, 'length' => '3']]],
            ['items' => [['service_id' => $wash, 'length' => '101', 'width' => '2']]],
            ['items' => [['service_id' => $wash, 'quantity' => '0.00001']]],
            ['items' => [['service_id' => $wash, 'length' => '1e2', 'width' => '2']]],
            ['items' => [['service_id' => $c['blanket']->id, 'quantity' => '1.5']]],
            ['items' => [['service_id' => $c['disinfection']->id, 'length' => '1', 'width' => '1']]],
            ['items' => array_fill(0, 51, ['service_id' => $c['disinfection']->id])],
        ] as $body) {
            $this->assertApiError($this->estimate($c['factory'], $body), 422);
        }
    }

    public function test_services_must_be_this_factorys_active_priced_services(): void
    {
        $c = $this->catalog();
        $foreign = $this->factoryWithCatalog()['wash'];
        $unpriced = ServiceFactory::new()->for($c['factory'])->create();
        $this->app->make(ManageService::class)->setActive($c['factory']->owner, $c['blanket'], false);

        foreach ([$foreign->id, $unpriced->id, $c['blanket']->id, 999_999] as $serviceId) {
            $this->assertApiError($this->estimate($c['factory'], ['items' => [['service_id' => $serviceId, 'quantity' => '1']]]), 422);
        }
    }

    public function test_delivery_needs_a_factory_that_delivers(): void
    {
        $c = $this->catalog();
        $c['factory']->forceFill(['accepts_delivery' => false, 'accepts_pickup' => false])->save();

        $this->assertApiError($this->estimate($c['factory'], ['items' => [['service_id' => $c['delivery']->id]]]), 422);
        $this->assertApiSuccess($this->estimate($c['factory'], ['items' => [['service_id' => $c['disinfection']->id]]]));
    }

    public function test_suspended_deleted_and_unknown_factories_are_not_found(): void
    {
        $c = $this->catalog();
        $body = ['items' => [['service_id' => $c['disinfection']->id]]];
        $c['factory']->forceFill(['status' => 'suspended'])->save();

        $this->assertApiError($this->estimate($c['factory'], $body), 404);
        $this->assertApiError($this->postJson('/api/v1/factories/999999/estimate', $body), 404);
        $this->assertApiError($this->postJson('/api/v1/factories/abc/estimate', $body), 404);
    }

    public function test_an_estimate_stores_nothing_and_is_rate_limited(): void
    {
        $c = $this->catalog();
        $before = $this->snapshot();
        $body = ['items' => [['service_id' => $c['wash']->id, 'length' => '2', 'width' => '2']]];

        for ($i = 0; $i < 30; $i++) {
            $this->assertApiSuccess($this->estimate($c['factory'], $body));
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertApiError($this->estimate($c['factory'], $body), 429);
    }

    public function test_a_price_change_is_reflected_in_new_estimates_only(): void
    {
        $c = $this->catalog();
        $body = ['items' => [['service_id' => $c['wash']->id, 'length' => '3.50', 'width' => '2.10']]];

        $this->assertSame(88_200, $this->assertApiSuccess($this->estimate($c['factory'], $body))['estimate']['total']);
        $this->app->make(ManageService::class)->changePrice($c['factory']->owner, $c['wash'], 15_000);
        $this->assertSame(110_250, $this->assertApiSuccess($this->estimate($c['factory'], $body))['estimate']['total']);
    }

    public function test_piece_and_area_services(): void
    {
        $c = $this->catalog();
        $runner = ServiceFactory::new()->for($c['factory'])->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(12_500)->create();

        $e = $this->assertApiSuccess($this->estimate($c['factory'], ['items' => [
            ['service_id' => $runner->id, 'quantity' => '0.0002'],  // 2.5 → 3
            ['service_id' => $c['blanket']->id, 'quantity' => '3'], // 105,000
        ]]))['estimate'];

        $this->assertSame([3, 105_000], array_column($e['lines'], 'amount'));
        $this->assertSame(105_003, $e['total']);
    }
}
