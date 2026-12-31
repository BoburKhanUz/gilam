<?php

namespace Tests\Feature\Contract;

use App\Enums\Permission;
use App\Http\Requests\Api\V1\Auth\TelegramWebhookRequest;
use App\Models\Factory;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Auth\Totp;
use App\Support\Telegram\TelegramBotApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\Concerns\ValidatesOpenApi;
use Tests\TestCase;

/**
 * Phase 15 (QF4): every documented operation is called for real and its
 * response is validated against docs/api/openapi.yaml — success bodies
 * (required fields, types, nullable fields, enums, dates, money integers,
 * arrays, pagination) and the main error responses. The last assertion
 * proves all 147 operations were covered with a 2xx.
 */
class OpenApiResponseContractTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase, ValidatesOpenApi;

    private const V1 = '/api/v1';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
    }

    /** Calls, checks the status and validates the response; returns `data`. */
    private function hit(callable $as, string $method, string $path, array $body = [], int $status = 200, array $headers = []): array
    {
        $uri = self::V1.$path;
        $response = $as()->json($method, $uri, $body, $headers);

        return $this->validated($response, $method, $uri, $status);
    }

    private function upload(callable $as, string $path, array $fields, int $status = 200): array
    {
        $uri = self::V1.$path;

        return $this->validated($as()->post($uri, $fields, ['Accept' => 'application/json']), 'POST', $uri, $status);
    }

    private function validated(TestResponse $response, string $method, string $uri, int $status): array
    {
        $this->assertSame($status, $response->getStatusCode(), "{$method} {$uri}: ".mb_substr((string) $response->getContent(), 0, 800));
        $this->assertMatchesOpenApi($response, $method, $uri);

        return $response->headers->get('Content-Type') === 'application/json' ? ($response->json('data') ?? []) : [];
    }

    private function week(): array
    {
        return array_map(fn (int $d) => ['day_of_week' => $d, 'opens_at' => $d === 7 ? null : '09:00', 'closes_at' => $d === 7 ? null : '19:00', 'is_closed' => $d === 7], range(1, 7));
    }

    private function image(string $name = 'i.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 128, 128);
    }

    public function test_the_validator_rejects_a_response_that_drifts_from_the_document(): void
    {
        $uri = self::V1.'/organization/orders/summary';
        $drifted = TestResponse::fromBaseResponse(new JsonResponse(['success' => true, 'message' => 'OK', 'data' => ['summary' => 'not an object']]));

        try {
            $this->assertMatchesOpenApi($drifted, 'GET', $uri);
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('does not match openapi.yaml', $e->getMessage());
        }

        // A field the document does not declare is drift too.
        $count = self::V1.'/notifications/unread-count';
        $this->assertMatchesOpenApi(TestResponse::fromBaseResponse(new JsonResponse(['success' => true, 'message' => 'OK', 'data' => ['unread_count' => 3]])), 'GET', $count);
        try {
            $this->assertMatchesOpenApi(TestResponse::fromBaseResponse(new JsonResponse(['success' => true, 'message' => 'OK', 'data' => ['unread_count' => 3, 'leaked' => 'x']])), 'GET', $count);
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('does not declare', $e->getMessage());
            $this->assertStringContainsString('data.leaked', $e->getMessage());

            return;
        }
        $this->fail('An undocumented field was accepted.');
    }

    public function test_every_operation_answers_as_documented(): void
    {
        $this->seedPermissions();
        $c = $this->factoryWithCatalog();
        $factory = $c['factory'];
        $owner = fn () => $this->asOwnerOf($factory);
        $admin = User::factory()->superAdmin()->create();
        $asAdmin = fn () => $this->signedInAs($admin);
        $anon = fn () => $this->anonymous();
        $customerUser = $this->customer();
        $customer = fn () => $this->signedInAs($customerUser);
        $home = $this->addressOf($customerUser, ['address_line' => 'Yunusobod 4, 12'], default: true);

        // ---- Public and authentication.
        $this->hit($anon, 'GET', '/factories');
        $this->hit($anon, 'GET', '/factories/nearby?latitude=41.31&longitude=69.28');
        $this->hit($anon, 'GET', "/factories/{$factory->id}");
        $district = $this->hit($anon, 'GET', '/regions')['regions'][0]['districts'][0];
        $this->hit($anon, 'GET', "/factories?district_id={$district['id']}");
        $this->hit($anon, 'POST', "/factories/{$factory->id}/estimate", ['items' => $this->referenceItems($c)]);
        $registered = $this->hit($anon, 'POST', '/auth/register', ['name' => 'Aziz Karimov', 'phone' => '+998 90 555 11 22', 'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234', 'device_name' => 'contract'], 201);
        $token = $this->hit($anon, 'POST', '/auth/login', ['login' => '+998905551122', 'password' => 'Secret1234', 'device_name' => 'contract'])['token']['access_token'];
        $asNew = fn () => $this->anonymous()->withToken($token);
        $this->hit($asNew, 'GET', '/auth/me');
        $this->hit($asNew, 'POST', '/auth/change-password', ['current_password' => 'Secret1234', 'password' => 'Secret5678', 'password_confirmation' => 'Secret5678']);
        // Sign-in with Telegram; Telegram itself calls the webhook.
        config(['platform.auth.telegram' => ['bot_token' => '123:contract', 'bot_username' => 'contract_bot']]);
        $telegram = $this->hit($anon, 'POST', '/auth/telegram/start', ['locale' => 'uz', 'device_name' => 'contract'], 201)['telegram_login'];
        $person = ['from' => ['id' => 77], 'chat' => ['id' => 77, 'type' => 'private']];
        $say = fn (array $message) => $anon()->postJson(self::V1.'/auth/telegram/webhook', ['update_id' => 1, 'message' => [...$person, ...$message]],
            [TelegramWebhookRequest::SECRET_HEADER => TelegramBotApi::webhookSecret()])->assertOk();
        $this->assertMatchesOpenApi($say(['text' => '/start '.Str::after($telegram['bot_url'], 'start=')]), 'POST', self::V1.'/auth/telegram/webhook');
        $code = $say(['contact' => ['phone_number' => '998905551133', 'first_name' => 'Zuhra', 'user_id' => 77]])->json('reply_markup.inline_keyboard.0.0.copy_text.text');
        $this->hit($anon, 'POST', '/auth/telegram/verify', ['request' => $telegram['request'], 'code' => $code]);
        $this->hit($anon, 'POST', '/auth/telegram/verify', ['request' => $telegram['request'], 'code' => $code], 401);
        // Sign-in with an SMS code.
        config(['platform.sms.driver' => 'log']);
        $sent = '';
        Event::listen(function (MessageLogged $log) use (&$sent) {
            $sent = $log->context['message'] ?? $sent;
        });
        $sms = $this->hit($anon, 'POST', '/auth/sms/start', ['phone' => '+998905551144', 'locale' => 'uz', 'device_name' => 'contract'], 201)['sms_login'];
        $code = Str::match('/\d{6}/', $sent);
        $this->hit($anon, 'POST', '/auth/sms/verify', ['request' => $sms['request'], 'code' => $code]);
        $this->hit($anon, 'POST', '/auth/sms/verify', ['request' => $sms['request'], 'code' => $code], 401);
        $newUser = User::query()->findOrFail($registered['user']['id']);
        $asNewFresh = fn () => $this->signedInAs($newUser);
        $this->hit($asNewFresh, 'POST', '/auth/logout');

        // ---- Customer profile and address book.
        $this->hit($customer, 'GET', '/customer/profile');
        $this->hit($customer, 'PATCH', '/customer/profile', ['first_name' => 'Dilnoza', 'language' => 'ru']);
        $this->upload($customer, '/customer/profile/avatar', ['avatar' => $this->image('me.png')]);
        $this->hit($customer, 'DELETE', '/customer/profile/avatar');
        $this->hit($customer, 'GET', '/customer/addresses');
        $second = $this->hit($customer, 'POST', '/customer/addresses', ['title' => 'Ish', 'address_line' => 'Chilonzor 9', 'latitude' => 41.28, 'longitude' => 69.20], 201)['address'];
        $this->hit($customer, 'GET', "/customer/addresses/{$second['id']}");
        $this->hit($customer, 'PATCH', "/customer/addresses/{$second['id']}", ['apartment' => '14']);
        $this->hit($customer, 'POST', "/customer/addresses/{$second['id']}/default");
        $this->hit($customer, 'POST', "/customer/addresses/{$home->id}/default");
        $this->hit($customer, 'DELETE', "/customer/addresses/{$second['id']}");

        $this->hit($customer, 'POST', "/customer/district-waitlist/{$district['id']}", [], 201);
        $this->hit($customer, 'GET', '/customer/district-waitlist');
        $this->hit($customer, 'DELETE', "/customer/district-waitlist/{$district['id']}");

        // ---- Customer orders: one to progress, one to cancel.
        $appOrder = $this->hit($customer, 'POST', "/customer/factories/{$factory->id}/orders", ['items' => $this->referenceItems($c, withDelivery: true),
            'delivery_required' => true, 'delivery_address_id' => $home->id, 'customer_note' => 'Call first'], 201, ['Idempotency-Key' => (string) Str::uuid()])['order'];
        $toCancel = $this->hit($customer, 'POST', "/customer/factories/{$factory->id}/orders", ['items' => $this->referenceItems($c)], 201)['order'];
        $this->hit($customer, 'GET', '/customer/orders');
        $this->hit($customer, 'GET', "/customer/orders/{$appOrder['id']}");
        $this->hit($customer, 'GET', "/customer/orders/{$appOrder['id']}/calculation");
        $this->hit($customer, 'POST', "/customer/orders/{$toCancel['id']}/cancel", ['reason' => 'Changed my mind']);

        // ---- Organization: context, profile, settings.
        $this->hit($owner, 'GET', '/organization/context');
        $this->hit($owner, 'GET', '/organization/profile');
        $this->hit($owner, 'PATCH', '/organization/profile', ['description' => 'Carpets and blankets']);
        $this->upload($owner, '/organization/profile/logo', ['logo' => $this->image('logo.png')]);
        $this->hit($owner, 'GET', '/organization/settings');
        $this->hit($owner, 'PATCH', '/organization/settings', ['accepts_orders' => true]);
        $this->hit($owner, 'GET', '/organization/settings/working-hours');
        $this->hit($owner, 'PUT', '/organization/settings/working-hours', ['days' => $this->week()]);
        $this->hit($owner, 'GET', '/organization/settings/districts');
        $this->hit($owner, 'PUT', '/organization/settings/districts', ['district_ids' => [$district['id']]]);
        $this->hit($owner, 'GET', '/organization/permissions');
        $this->hit($owner, 'GET', '/organization/subscription');

        // ---- Employees.
        $this->hit($owner, 'GET', '/organization/employees');
        $employee = $this->hit($owner, 'POST', '/organization/employees', ['first_name' => 'Jasur', 'last_name' => 'Aliyev', 'phone' => '+998 90 777 66 55',
            'password' => 'Worker1234', 'password_confirmation' => 'Worker1234', 'position' => 'Washer'], 201)['employee'];
        $e = "/organization/employees/{$employee['id']}";
        $this->hit($owner, 'GET', $e);
        $this->hit($owner, 'PATCH', $e, ['position' => 'Senior washer']);
        $this->hit($owner, 'GET', "{$e}/permissions");
        $this->hit($owner, 'PUT', "{$e}/permissions", ['permissions' => [Permission::ORDERS_VIEW->value]]);
        $this->hit($owner, 'POST', "{$e}/reset-password", ['password' => 'Worker5678', 'password_confirmation' => 'Worker5678']);
        $this->hit($owner, 'POST', "{$e}/deactivate");
        $this->hit($owner, 'POST', "{$e}/activate");
        $this->hit($owner, 'POST', "{$e}/suspend");
        $this->hit($owner, 'POST', "{$e}/activate");
        $this->hit($owner, 'POST', "{$e}/revoke-access");

        // ---- Services and prices.
        $this->hit($owner, 'GET', '/organization/services');
        $service = $this->hit($owner, 'POST', '/organization/services', ['name' => 'Rug fringe repair', 'kind' => 'additional', 'pricing_unit' => 'fixed', 'price' => 25_000], 201)['service'];
        $s = "/organization/services/{$service['id']}";
        $this->hit($owner, 'PUT', '/organization/services/order', ['service_ids' => [$service['id'], $c['wash']->id, $c['blanket']->id, $c['disinfection']->id, $c['delivery']->id]]);
        $this->hit($owner, 'GET', $s);
        $this->hit($owner, 'PATCH', $s, ['description' => 'Per rug']);
        $this->hit($owner, 'POST', "{$s}/deactivate");
        $this->hit($owner, 'POST', "{$s}/activate");
        $this->hit($owner, 'GET', "{$s}/prices");
        $this->hit($owner, 'POST', "{$s}/prices", ['amount' => 27_000], 201);

        // ---- Factory customers.
        $this->hit($owner, 'GET', '/organization/customers');
        $walkIn = $this->hit($owner, 'POST', '/organization/customers', ['name' => 'Walk-in Nodira', 'phone' => '+998 90 123 45 67'], 201)['customer'];
        $fc = "/organization/customers/{$walkIn['id']}";
        $this->hit($owner, 'GET', $fc);
        $this->hit($owner, 'PATCH', $fc, ['notes' => 'Calls in the morning']);
        $this->hit($owner, 'POST', "{$fc}/block", ['reason' => 'Did not pay twice']);
        $this->hit($owner, 'POST', "{$fc}/unblock");

        // ---- Manual order: edit, price, confirm, pay, deliver.
        $this->hit($owner, 'POST', '/organization/pricing/preview', ['items' => $this->referenceItems($c)]);
        $manual = $this->hit($owner, 'POST', '/organization/orders', ['factory_customer_id' => $walkIn['id'], 'items' => $this->referenceItems($c),
            'internal_note' => 'Walk-in'], 201, ['Idempotency-Key' => (string) Str::uuid()])['order'];
        $o = "/organization/orders/{$manual['id']}";
        $this->hit($owner, 'GET', '/organization/orders');
        $this->hit($owner, 'GET', '/organization/orders/summary');
        $this->hit($owner, 'GET', $o);
        $this->hit($owner, 'PATCH', $o, ['internal_note' => 'Heavy stains']);
        $this->hit($owner, 'PUT', "{$o}/discount", ['discount_type' => 'fixed', 'discount_value' => 5_000]);
        $added = $this->hit($owner, 'POST', "{$o}/items", ['service_id' => $c['blanket']->id, 'quantity' => '1'], 201)['order'];
        $blanketItem = collect($added['items'])->firstWhere('service_id', $c['blanket']->id);
        $this->hit($owner, 'PATCH', "{$o}/items/{$blanketItem['id']}", ['quantity' => '2']);
        $this->hit($owner, 'DELETE', "{$o}/items/{$blanketItem['id']}");
        $this->hit($owner, 'GET', "{$o}/calculation");
        $this->hit($owner, 'POST', "{$o}/accept");
        $this->hit($owner, 'POST', "{$o}/status", ['status' => 'received']);
        $this->hit($owner, 'POST', "{$o}/status", ['status' => 'measuring']);
        $washItem = collect($this->hit($owner, 'GET', $o)['order']['items'])->firstWhere('service_id', $c['wash']->id);
        $this->hit($owner, 'POST', "{$o}/calculation/preview", ['items' => [['order_item_id' => $washItem['id'], 'length' => '3.40', 'width' => '2.10']]]);
        $this->hit($owner, 'POST', "{$o}/items/{$washItem['id']}/measurement", ['length' => '3.40', 'width' => '2.10']);
        $this->hit($owner, 'POST', "{$o}/finalize");
        $this->hit($owner, 'POST', "{$o}/confirm-final");
        $paymentKey = (string) Str::uuid();
        $first = $this->hit($owner, 'POST', "{$o}/payments", ['amount' => 50_000, 'method' => 'cash'], 201, ['Idempotency-Key' => $paymentKey]);
        // A replay (QF2) is the documented 201 body, byte for byte.
        $this->assertSame($first, $this->hit($owner, 'POST', "{$o}/payments", ['amount' => 50_000, 'method' => 'cash'], 201, ['Idempotency-Key' => $paymentKey]));
        $this->hit($owner, 'POST', "{$o}/payments", ['amount' => 40_000, 'method' => 'cash'], 422, ['Idempotency-Key' => $paymentKey]);
        $this->hit($owner, 'GET', "{$o}/payments");
        $this->hit($owner, 'GET', "{$fc}/statistics");
        $this->hit($owner, 'GET', "{$fc}/orders");
        $this->hit($owner, 'GET', "{$fc}/payments");

        // ---- The app order: staff progress, the customer confirms the final price.
        $a = "/organization/orders/{$appOrder['id']}";
        $this->hit($owner, 'POST', "{$a}/accept");
        $this->hit($owner, 'POST', "{$a}/status", ['status' => 'received']);
        $this->hit($owner, 'POST', "{$a}/status", ['status' => 'measuring']);
        $appWash = collect($this->hit($owner, 'GET', $a)['order']['items'])->firstWhere('service_id', $c['wash']->id);
        $this->hit($owner, 'POST', "{$a}/items/{$appWash['id']}/measurement", ['length' => '3.50', 'width' => '2.10']);
        $this->hit($owner, 'POST', "{$a}/finalize");
        $this->hit($customer, 'POST', "/customer/orders/{$appOrder['id']}/confirm-final");
        foreach (['washing', 'drying', 'ready', 'delivering', 'completed'] as $status) {
            $this->hit($owner, 'POST', "{$a}/status", ['status' => $status]);
        }
        $this->hit($customer, 'POST', "/customer/orders/{$appOrder['id']}/review", ['rating' => 5], 201);
        $this->hit($customer, 'POST', "/customer/orders/{$appOrder['id']}/review", ['rating' => 5], 422);
        $this->hit($owner, 'GET', $a);
        $this->hit($anon, 'GET', "/factories/{$factory->id}");

        // ---- Reject one order; overpay and cancel another, then refund its credit.
        $rejected = $this->hit($customer, 'POST', "/customer/factories/{$factory->id}/orders", ['items' => $this->referenceItems($c)], 201)['order'];
        $this->hit($owner, 'POST', "/organization/orders/{$rejected['id']}/reject", ['reason' => 'Fully booked this week']);
        $credit = $this->manualOrder($c);
        $this->hit($owner, 'POST', "/organization/orders/{$credit->id}/payments", ['amount' => 30_000, 'method' => 'card'], 201);
        $this->hit($owner, 'POST', "/organization/orders/{$credit->id}/cancel", ['reason' => 'Customer asked to cancel']);
        $this->hit($owner, 'POST', "/organization/orders/{$credit->id}/refunds", ['amount' => 30_000, 'method' => 'cash'], 201);

        // ---- Expenses (JSON and with a receipt).
        $today = now('Asia/Tashkent')->format('Y-m-d');
        $expense = $this->hit($owner, 'POST', '/organization/expenses', ['category' => 'rent', 'amount' => 3_000_000, 'spent_on' => $today], 201)['expense'];
        $withReceipt = $this->upload($owner, '/organization/expenses', ['category' => 'water', 'amount' => '120000', 'spent_on' => $today, 'receipt' => $this->image('r.png')], 201)['expense'];
        $x = "/organization/expenses/{$expense['id']}";
        $this->hit($owner, 'GET', '/organization/expenses');
        $this->hit($owner, 'GET', "/organization/expenses/{$withReceipt['id']}");
        $this->hit($owner, 'PUT', $x, ['category' => 'rent', 'amount' => 3_100_000, 'spent_on' => $today, 'description' => 'October']);
        $this->upload($owner, "{$x}/receipt", ['receipt' => $this->image('bill.png')]);
        $this->hit($owner, 'DELETE', "{$x}/receipt");
        $this->hit($owner, 'DELETE', $x);

        // ---- Reports, analytics, journal, activity, audit, exports.
        $this->hit($owner, 'GET', '/organization/dashboard?period=month');
        $this->hit($owner, 'GET', '/organization/analytics/trend?period=year');
        $this->hit($owner, 'GET', '/organization/analytics/services?period=year');
        $this->hit($owner, 'GET', '/organization/analytics/customers?period=year');
        $this->hit($owner, 'GET', '/organization/payments');
        $this->hit($owner, 'GET', '/organization/activity');
        $this->hit($owner, 'GET', '/organization/audit-logs');
        foreach (['payments', 'expenses', 'report'] as $export) {
            $this->hit($owner, 'GET', "/organization/exports/{$export}?period=month");
        }

        // ---- Notifications and devices (customer).
        $this->hit($customer, 'GET', '/customer/notifications');
        $this->hit($customer, 'GET', '/notifications');
        $this->hit($customer, 'GET', '/notifications/unread-count');
        $notification = UserNotification::query()->for($customerUser)->latest('created_at')->firstOrFail();
        $this->hit($customer, 'POST', "/notifications/{$notification->id}/read");
        $this->hit($customer, 'POST', '/notifications/read-all');
        $this->hit($customer, 'POST', '/devices', ['token' => 'fcm-contract-token-0123456789', 'platform' => 'android', 'locale' => 'uz'], 201);
        $this->hit($customer, 'POST', '/devices', ['token' => 'fcm-contract-token-0123456789', 'platform' => 'android', 'locale' => 'ru'], 200);
        $this->hit($customer, 'DELETE', '/devices', ['token' => 'fcm-contract-token-0123456789']);

        // ---- Employee removal last (it was used above).
        $this->hit($owner, 'DELETE', $e);

        // ---- Super Admin: platform, plans, factories, owners, subscriptions.
        $this->hit($asAdmin, 'GET', '/admin/permissions');
        $this->hit($asAdmin, 'GET', '/admin/dashboard');
        $this->hit($asAdmin, 'GET', '/admin/subscription-payments');
        $this->hit($asAdmin, 'GET', '/admin/audit-logs');
        $region = $this->hit($asAdmin, 'GET', '/admin/regions')['regions'][0];
        $this->hit($asAdmin, 'GET', "/admin/regions/{$region['id']}");
        $this->hit($asAdmin, 'PATCH', "/admin/regions/{$region['id']}", ['is_open' => true]);
        $this->hit($asAdmin, 'PATCH', "/admin/districts/{$district['id']}", ['is_open' => true, 'required_factories' => 6]);
        $this->hit($customer, 'POST', "/customer/district-waitlist/{$district['id']}", [], 422);
        $this->hit($asAdmin, 'GET', '/admin/subscription-plans');
        $plan = $this->hit($asAdmin, 'POST', '/admin/subscription-plans', ['code' => 'GROWTH', 'name' => 'Growth', 'price' => 249_000, 'billing_interval' => 'month',
            'trial_days' => 14, 'features' => ['analytics' => true, 'exports' => true, 'advanced_reports' => false, 'max_employees' => 5]], 201)['plan'];
        $p = "/admin/subscription-plans/{$plan['id']}";
        $this->hit($asAdmin, 'GET', $p);
        $this->hit($asAdmin, 'PATCH', $p, ['description' => 'For growing factories']);
        $this->hit($asAdmin, 'POST', "{$p}/deactivate");
        $this->hit($asAdmin, 'POST', "{$p}/activate");
        $this->hit($asAdmin, 'GET', '/admin/factories');
        $created = $this->hit($asAdmin, 'POST', '/admin/factories', ['subscription_plan_id' => $plan['id'], 'legal_name' => 'Yangi Gilam LLC', 'display_name' => 'Yangi Gilam',
            'phone' => '+998 71 200-00-09', 'city' => 'Tashkent', 'owner' => ['first_name' => 'Bobur', 'last_name' => 'Valiyev', 'phone' => '+998 90 222 33 44',
                'password' => 'Owner1234', 'password_confirmation' => 'Owner1234']], 201)['factory'];
        $f = "/admin/factories/{$created['id']}";
        $this->hit($asAdmin, 'GET', $f);
        $this->hit($asAdmin, 'PATCH', $f, ['district' => 'Chilonzor']);
        $this->hit($asAdmin, 'POST', "{$f}/suspend", ['reason' => 'Documents pending']);
        $this->hit($asAdmin, 'POST', "{$f}/activate", ['reason' => 'Documents received']);
        $ownerId = Factory::query()->findOrFail($created['id'])->owner_id;
        $fo = "/admin/factory-owners/{$ownerId}";
        $this->hit($asAdmin, 'GET', $fo);
        $this->hit($asAdmin, 'PATCH', $fo, ['first_name' => 'Bobir']);
        $this->hit($asAdmin, 'POST', "{$fo}/suspend", ['reason' => 'Security check']);
        $this->hit($asAdmin, 'POST', "{$fo}/activate");
        $this->hit($asAdmin, 'POST', "{$fo}/reset-password", ['password' => 'Owner5678', 'password_confirmation' => 'Owner5678']);
        // Customer support (Phase 16b, Q13).
        $this->hit($asAdmin, 'GET', '/admin/customers/lookup?'.http_build_query(['login' => $customerUser->phone]));
        $this->hit($asAdmin, 'POST', "/admin/customers/{$customerUser->id}/reset-password", ['password' => 'Client5678', 'password_confirmation' => 'Client5678']);
        // Super Admin two-factor authentication (Phase 16b, Q10): set up, renew, sign in, turn off.
        $secured = User::factory()->superAdmin()->create(['email' => 'secure@example.uz', 'password' => 'Admin1234']);
        $asSecured = fn () => $this->signedInAs($secured);
        $this->hit($asSecured, 'GET', '/auth/two-factor');
        $secret = $this->hit($asSecured, 'POST', '/auth/two-factor', ['password' => 'Admin1234'])['setup']['secret'];
        $this->hit($asSecured, 'POST', '/auth/two-factor/confirm', ['code' => Totp::codeAt($secret, Totp::step(now()->getTimestamp()))]);
        // The next step's code: the one just used works once.
        $codes = $this->hit($asSecured, 'POST', '/auth/two-factor/recovery-codes', ['password' => 'Admin1234', 'code' => Totp::codeAt($secret, Totp::step(now()->getTimestamp()) + 1)])['recovery_codes'];
        $challenge = $this->hit($anon, 'POST', '/auth/login', ['login' => 'secure@example.uz', 'password' => 'Admin1234', 'device_name' => 'contract'], 202)['two_factor']['challenge'];
        $this->hit($anon, 'POST', '/auth/two-factor/challenge', ['challenge' => $challenge, 'recovery_code' => $codes[0]]);
        $this->hit($asSecured, 'POST', '/auth/two-factor/disable', ['password' => 'Admin1234', 'recovery_code' => $codes[1]]);
        $sub = "{$f}/subscription";
        $this->hit($asAdmin, 'GET', $sub);
        $this->hit($asAdmin, 'POST', "{$sub}/payments", ['amount' => 249_000, 'method' => 'bank_transfer', 'reference' => 'BANK-1'], 201, ['Idempotency-Key' => (string) Str::uuid()]);
        $other = SubscriptionPlan::factory()->create(['trial_days' => 7]);
        $this->hit($asAdmin, 'POST', $sub, ['plan_id' => $other->id]);
        $this->hit($asAdmin, 'POST', "{$sub}/cancel", ['immediately' => false]);

        // ---- Important error responses are documented and shaped as documented.
        $this->hit($anon, 'GET', '/organization/orders', status: 401);
        $this->hit($customer, 'GET', '/organization/orders', status: 403);
        $this->hit($owner, 'GET', '/organization/orders/999999', status: 404);
        $this->hit($owner, 'POST', '/organization/expenses', ['amount' => -1], 422);
        $this->hit($owner, 'POST', "{$o}/payments", ['amount' => 999_999_999, 'method' => 'cash'], 422);
        $this->hit($customer, 'POST', "/customer/factories/{$factory->id}/orders", ['items' => []], 422);
        $this->hit($asAdmin, 'GET', '/admin/factories/999999', status: 404);
        $this->hit($owner, 'POST', "{$o}/payments", ['amount' => 1, 'method' => 'cash'], 422, ['Idempotency-Key' => 'short']);
        $this->hit($anon, 'POST', '/auth/two-factor/challenge', ['challenge' => Str::random(64), 'code' => '123456'], 401);
        $this->hit($asSecured, 'POST', '/auth/two-factor/confirm', ['code' => '123456'], 409);
        config(['platform.auth.super_admin_two_factor' => 'required']);
        $this->hit($asAdmin, 'GET', '/admin/permissions', status: 403);
        config(['platform.auth.super_admin_two_factor' => 'optional']);

        // Object storage down (QF1): 503 storage_unavailable, as documented.
        config(['filesystems.disks.broken' => ['driver' => 'local', 'root' => '/dev/null/contract', 'throw' => false], 'filesystems.default' => 'broken']);
        $this->upload($owner, '/organization/profile/logo', ['logo' => $this->image('logo.png')], 503);
        config(['filesystems.default' => 'local']);
        // The per-IP login limit: 429 with Retry-After, as documented.
        foreach (range(1, 5) as $_) {
            $this->hit($anon, 'POST', '/auth/login', ['login' => '+998901119988', 'password' => 'wrong-password', 'device_name' => 'contract'], 401);
        }
        $this->hit($anon, 'POST', '/auth/login', ['login' => '+998901119988', 'password' => 'wrong-password', 'device_name' => 'contract'], 429);

        // ---- Every documented operation was exercised with a success.
        $missing = array_values(array_diff(self::documentedOperations(), array_keys(self::$validatedSuccess)));
        $this->assertSame([], $missing, 'operations never validated with a 2xx');
        $this->assertCount(160, self::documentedOperations());
    }
}
