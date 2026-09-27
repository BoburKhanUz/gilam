<?php

namespace Database\Seeders;

use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\PlaceOrder;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Local/testing only: orders of customer@demo.local in the states the
 * customer app must demonstrate (docs/architecture/CUSTOMER_MOBILE_APP.md,
 * Phase 8 demo mode) — awaiting final-price confirmation with a prepayment,
 * washing and partially paid, ready and overpaid (credit). Built through the
 * real domain actions, so history, audit and totals are genuine. Idempotent:
 * skipped when the scenarios exist. Requires DemoDataSeeder.
 */
class DemoOrderScenariosSeeder extends Seeder
{
    private const MARKER = 'Demo scenario';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoOrderScenariosSeeder only runs in local/testing environments.');
        }

        $customer = User::where('email', 'customer@demo.local')->first();
        $record = $customer === null ? null : FactoryCustomer::query()->withoutGlobalScopes()->where('user_id', $customer->id)->orderBy('id')->first();

        if ($record === null) {
            $this->command?->warn('Run DemoDataSeeder first.');

            return;
        }

        if (Order::query()->withoutGlobalScopes()->where('factory_customer_id', $record->id)->where('customer_note', 'like', self::MARKER.'%')->exists()) {
            $this->command?->info('Demo order scenarios already present; skipped.');

            return;
        }

        $owner = $record->factory->owner;
        $services = Service::query()->withoutGlobalScopes()->where('factory_id', $record->factory_id)->pluck('id', 'name');
        $carpet = fn (string $l, string $w) => ['service_id' => $services['Carpet washing'], 'length' => $l, 'width' => $w];
        $place = fn (array $items, string $note, array $details = []) => app(PlaceOrder::class)->handle(
            $record, OrderSource::APP, $customer, $items, ['customer_note' => self::MARKER.': '.$note, ...$details]);
        $workflow = app(OrderWorkflow::class);
        $toMeasuring = function (Order $order) use ($workflow, $owner): void {
            $workflow->accept($order, $owner);
            $workflow->advance($order->fresh(), $owner, OrderStatus::RECEIVED);
            $workflow->advance($order->fresh(), $owner, OrderStatus::MEASURING);
        };
        $price = function (Order $order, array $sizes) use ($owner): Order {
            foreach ($order->items()->where('pricing_unit', 'sqm')->orderBy('id')->get() as $i => $item) {
                (new RecordMeasurement)->handle($item, $owner, ...$sizes[$i]);
            }
            (new FinalizeOrderPricing)->handle($order->fresh(), $owner);

            return $order->fresh();
        };

        DB::transaction(function () use ($place, $carpet, $services, $toMeasuring, $price, $workflow, $customer, $owner) {
            // 1. Final price ready: 123,200 estimated → 130,040 final, 50,000 prepaid.
            $awaiting = $place([$carpet('3.50', '2.10'), ['service_id' => $services['Disinfection']], ['service_id' => $services['Delivery']]],
                'final price waiting for confirmation', ['delivery_required' => true,
                    'delivery_address' => $customer->customerProfile->addresses()->first()?->toSnapshot($customer->phone)]);
            (new RecordPayment)->handle($awaiting, 50_000, PaymentMethod::CARD, $owner, 'DEMO-1');
            $toMeasuring($awaiting);
            $price($awaiting, [['3.60', '2.20']]);

            // 2. Washing, partially paid: two carpets.
            $washing = $place([$carpet('3.00', '2.00'), $carpet('2.00', '1.50')], 'washing, partially paid');
            $toMeasuring($washing);
            $washing = $price($washing, [['3.00', '2.00'], ['2.00', '1.50']]);
            $workflow->confirmFinalPrice($washing, $customer);
            $workflow->advance($washing->fresh(), $owner, OrderStatus::WASHING);
            (new RecordPayment)->handle($washing->fresh(), 40_000, PaymentMethod::CASH, $owner);

            // 3. Ready, overpaid: 144,000 prepaid, measured smaller (135,720) → 8,280 credit.
            $ready = $place([$carpet('3.00', '4.00')], 'ready, overpaid');
            (new RecordPayment)->handle($ready, 144_000, PaymentMethod::CARD, $owner, 'DEMO-3');
            $toMeasuring($ready);
            $ready = $price($ready, [['2.90', '3.90']]);
            $workflow->confirmFinalPrice($ready, $customer);
            foreach ([OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY] as $status) {
                $workflow->advance($ready->fresh(), $owner, $status);
            }
        });

        $this->command?->info('Demo order scenarios seeded.');
    }
}
