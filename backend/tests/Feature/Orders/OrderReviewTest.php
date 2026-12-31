<?php

namespace Tests\Feature\Orders;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Orders\ReviewOrder;
use App\Enums\OrderStatus;
use App\Models\Factory;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/** BUSINESS_RULES.md §18: stars for a completed order, once, by its customer. */
class OrderReviewTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    /** @var array<string, mixed> */
    private array $catalog;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog = $this->factoryWithCatalog();
        $this->customer = $this->customer();
    }

    private function order(OrderStatus $status = OrderStatus::COMPLETED, ?User $customer = null): Order
    {
        $record = $this->catalog['factory']->customers()->where('user_id', ($customer ?? $this->customer)->id)->first()
            ?? FactoryCustomerFactory::new()->for($this->catalog['factory'])->forUser($customer ?? $this->customer)->create();
        $order = $this->manualOrder($this->catalog, $record);
        $owner = $this->catalog['factory']->owner;
        $workflow = $this->app->make(OrderWorkflow::class);

        // Through the real workflow up to the wanted status.
        if ($status === OrderStatus::REJECTED) {
            return $workflow->reject($order, $owner, 'Fully booked')->fresh();
        }
        if ($status === OrderStatus::CANCELLED) {
            return $workflow->cancelByStaff($order, $owner, 'Asked by phone')->fresh();
        }
        foreach ([OrderStatus::PENDING, OrderStatus::ACCEPTED, ...OrderWorkflow::PROGRESS] as $step) {
            if ($step === OrderStatus::ACCEPTED) {
                $workflow->accept($order, $owner);
            } elseif ($step === OrderStatus::PICKUP || $step === OrderStatus::DELIVERING) {
                continue;
            } elseif ($step !== OrderStatus::PENDING) {
                $workflow->advance($order->fresh(), $owner, $step);
            }
            if ($step === $status) {
                break;
            }
            if ($step === OrderStatus::MEASURING) {
                (new RecordMeasurement)->handle($order->items()->orderBy('id')->first(), $owner, '3.60', '2.20');
                (new FinalizeOrderPricing)->handle($order->fresh(), $owner);
                $workflow->confirmFinalPrice($order->fresh(), $owner);
            }
        }

        return $order->fresh();
    }

    private function url(Order $order): string
    {
        return "/api/v1/customer/orders/{$order->id}/review";
    }

    /** @return array<string, mixed>|null */
    private function publicRating(?Factory $factory = null): ?array
    {
        $id = ($factory ?? $this->catalog['factory'])->id;

        return $this->assertApiSuccess($this->anonymous()->getJson("/api/v1/factories/{$id}"))['factory']['rating'];
    }

    public function test_a_customer_reviews_a_completed_order_once(): void
    {
        $order = $this->order();
        $view = $this->assertApiSuccess($this->signedInAs($this->customer)->getJson("/api/v1/customer/orders/{$order->id}"))['order'];
        $this->assertTrue($view['customer_actions']['can_review']);
        $this->assertNull($view['review']);

        $reviewed = $this->assertApiSuccess($this->signedInAs($this->customer)->postJson($this->url($order), ['rating' => 4]), 201)['order'];
        $this->assertSame(4, $reviewed['review']['rating']);
        $this->assertNotNull($reviewed['review']['created_at']);
        $this->assertFalse($reviewed['customer_actions']['can_review']);

        $again = $this->signedInAs($this->customer)->postJson($this->url($order), ['rating' => 1]);
        $this->assertApiError($again, 422);
        $again->assertJsonPath('code', 'order_already_reviewed');
        $this->assertSame([4], Review::query()->pluck('rating')->all());

        // The factory sees the stars on the order.
        $staff = $this->assertApiSuccess($this->asOwnerOf($this->catalog['factory'])->getJson("/api/v1/organization/orders/{$order->id}"))['order'];
        $this->assertSame(4, $staff['review']['rating']);
        $this->assertArrayNotHasKey('customer_actions', $staff);
    }

    public function test_only_completed_orders_are_reviewed(): void
    {
        foreach (OrderStatus::cases() as $status) {
            // The two transport statuses need an order with pickup and delivery; the rule does not name them.
            if (in_array($status, [OrderStatus::COMPLETED, OrderStatus::PICKUP, OrderStatus::DELIVERING], true)) {
                continue;
            }
            $order = $this->order($status);
            $view = $this->assertApiSuccess($this->signedInAs($this->customer)->getJson("/api/v1/customer/orders/{$order->id}"))['order'];
            $this->assertFalse($view['customer_actions']['can_review'], $status->value);
            $this->assertApiError($this->signedInAs($this->customer)->postJson($this->url($order), ['rating' => 5]), 422);
        }
        $this->assertSame(0, Review::query()->count());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidRatings(): array
    {
        return ['missing' => [[]], 'zero' => [['rating' => 0]], 'six' => [['rating' => 6]], 'negative' => [['rating' => -1]],
            'half' => [['rating' => 4.5]], 'text' => [['rating' => 'good']], 'null' => [['rating' => null]], 'list' => [['rating' => [5]]]];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('invalidRatings')]
    public function test_whole_stars_from_one_to_five(array $body): void
    {
        $this->assertApiError($this->signedInAs($this->customer)->postJson($this->url($this->order()), $body), 422);
        $this->assertSame(0, Review::query()->count());
    }

    public function test_nobody_else_reviews_the_order(): void
    {
        $order = $this->order();

        $this->assertApiError($this->signedInAs($this->customer())->postJson($this->url($order), ['rating' => 1]), 404);
        $this->assertApiError($this->asOwnerOf($this->catalog['factory'])->postJson($this->url($order), ['rating' => 5]), 403);
        $this->assertApiError($this->anonymous()->postJson($this->url($order), ['rating' => 5]), 401);
        try {
            $this->app->make(ReviewOrder::class)->handle($order, $this->catalog['factory']->owner, 5);
            $this->fail('The owner reviewed their own factory.');
        } catch (DomainRuleViolation) {
            $this->assertSame(0, Review::query()->count());
        }
    }

    public function test_a_second_request_with_a_stale_order_is_refused(): void
    {
        $order = $this->order();
        $stale = $order->fresh()->load('review');
        $reviews = $this->app->make(ReviewOrder::class);
        $reviews->handle($order, $this->customer, 5);

        $this->expectException(DomainRuleViolation::class);
        $reviews->handle($stale, $this->customer, 1);
    }

    public function test_the_factory_shows_the_average_and_the_number_of_reviews(): void
    {
        $this->assertNull($this->publicRating(), 'no invented rating');

        $other = $this->customer();
        foreach ([[5, $this->customer], [4, $this->customer], [4, $other]] as [$stars, $customer]) {
            $this->assertApiSuccess($this->signedInAs($customer)->postJson($this->url($this->order(customer: $customer)), ['rating' => $stars]), 201);
        }
        $this->order(); // completed, not reviewed
        $unrated = Factory::factory()->create();

        $this->assertEquals(['average' => 4.3, 'count' => 3], $this->publicRating());
        $this->assertNull($this->publicRating($unrated), 'other factories are not affected');

        $listed = $this->assertApiSuccess($this->anonymous()->getJson('/api/v1/factories'))['items'];
        $admin = $this->assertApiSuccess($this->signedInAs(User::factory()->superAdmin()->create())->getJson('/api/v1/admin/factories'))['items'];
        foreach ([$listed, $admin] as $factories) {
            $ratings = array_column($factories, 'rating', 'id');
            $this->assertEquals(['average' => 4.3, 'count' => 3], $ratings[$this->catalog['factory']->id]);
            $this->assertNull($ratings[$unrated->id]);
        }
        $one = $this->assertApiSuccess($this->signedInAs(User::factory()->superAdmin()->create())->getJson("/api/v1/admin/factories/{$this->catalog['factory']->id}"))['factory'];
        $this->assertEquals(['average' => 4.3, 'count' => 3], $one['rating']);
    }

    public function test_nearby_factories_carry_their_rating(): void
    {
        $this->catalog['factory']->update(['latitude' => 41.32, 'longitude' => 69.28]);
        $this->app->make(ReviewOrder::class)->handle($this->order(), $this->customer, 3);

        $found = $this->assertApiSuccess($this->anonymous()->getJson('/api/v1/factories/nearby?latitude=41.32&longitude=69.28'))['factories'];
        $this->assertEquals([['average' => 3, 'count' => 1]], array_column($found, 'rating'));
    }

    public function test_reviews_are_never_changed_or_deleted(): void
    {
        $this->app->make(ReviewOrder::class)->handle($this->order(), $this->customer, 2);
        $review = Review::query()->sole();

        foreach ([fn () => $review->forceFill(['rating' => 5])->save(), fn () => $review->fresh()->delete()] as $change) {
            try {
                $change();
                $this->fail('A review was changed.');
            } catch (LogicException) {
                $this->assertSame(2, Review::query()->sole()->rating);
            }
        }
    }

    public function test_the_database_refuses_impossible_reviews(): void
    {
        $order = $this->order();
        $row = ['factory_id' => $order->factory_id, 'order_id' => $order->id, 'rating' => 5];
        $refused = function (array $change) use ($row): void {
            try {
                DB::transaction(fn () => DB::table('reviews')->insert([...$row, ...$change]));
                $this->fail('Stored: '.json_encode($change));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        };

        $refused(['rating' => 0]);
        $refused(['rating' => 6]);
        $refused(['factory_id' => Factory::factory()->create()->id]);
        DB::table('reviews')->insert($row);
        $refused([]);
    }
}
