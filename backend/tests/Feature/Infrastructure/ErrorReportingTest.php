<?php

namespace Tests\Feature\Infrastructure;

use App\Domain\DomainRuleViolation;
use App\Exceptions\DependencyUnavailable;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use RedisException;
use RuntimeException;
use Sentry\ClientBuilder;
use Sentry\HttpClient\HttpClient;
use Sentry\Laravel\ServiceProvider as SentryServiceProvider;
use Sentry\Laravel\Tracing\Middleware as SentryTracingMiddleware;
use Sentry\Laravel\Tracing\ServiceProvider as SentryTracingServiceProvider;
use Sentry\State\HubInterface;
use Sentry\State\Scope;
use Tests\Support\RecordingSentryHttpClient;
use Tests\TestCase;

/**
 * Phase 16c (Q7): with a DSN, unhandled errors are reported to GlitchTip —
 * the exception (message scrubbed, stack trace without argument values),
 * the request's method and path, the route and the request id — and
 * nothing personal: no query, headers, cookies, body, user, Laravel context
 * or SQL values. Refusals (4xx), business rules and outages are not
 * reported, and a report never changes the response. The envelope checked
 * is the one the SDK's own transport would send.
 */
class ErrorReportingTest extends TestCase
{
    use RefreshDatabase;

    // Unreachable on purpose: nothing can leave even without the recorder.
    private const DSN = 'http://public-key@127.0.0.1:1/7';

    private const RELEASE = 'v1.2.3-test';

    private RecordingSentryHttpClient $reports;

    private string|false $exceptionIgnoreArgs;

    protected function setUp(): void
    {
        // Read while the application boots, like in production.
        self::setEnvironment(['SENTRY_LARAVEL_DSN' => self::DSN, 'APP_VERSION' => self::RELEASE]);
        // Argument values in stack traces, as in the default PHP image.
        $this->exceptionIgnoreArgs = ini_set('zend.exception_ignore_args', '0');

        parent::setUp();

        $this->reports = RecordingSentryHttpClient::install($this->app);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        self::setEnvironment(['SENTRY_LARAVEL_DSN' => '', 'APP_VERSION' => '']);
        ini_set('zend.exception_ignore_args', (string) $this->exceptionIgnoreArgs);
    }

    /** @param  array<string, string>  $values */
    private static function setEnvironment(array $values): void
    {
        foreach ($values as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv("{$name}={$value}");
        }
    }

    /**
     * The envelope without the source lines shown around each stack frame:
     * those are the application's code (here, this file, which spells the
     * private values out).
     */
    private function sentData(): string
    {
        [$envelope, $event] = $this->reports->onlyEvent();
        foreach ($event['exception']['values'] ?? [] as $i => $exception) {
            foreach (array_keys($exception['stacktrace']['frames'] ?? []) as $j) {
                unset($event['exception']['values'][$i]['stacktrace']['frames'][$j]['pre_context'],
                    $event['exception']['values'][$i]['stacktrace']['frames'][$j]['context_line'],
                    $event['exception']['values'][$i]['stacktrace']['frames'][$j]['post_context']);
            }
        }
        [$header, $itemHeader] = explode("\n", $envelope);

        return $header."\n".$itemHeader."\n".json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param  list<string>  $middleware */
    private function probe(string $uri, Closure $action, array $middleware = ['api'], string $method = 'GET'): void
    {
        Route::middleware($middleware)->match([$method], $uri, $action);
    }

    public function test_an_unhandled_error_is_reported_without_personal_data(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        // As if something had told the SDK who the user is.
        $this->app->make(HubInterface::class)->configureScope(fn (Scope $scope) => $scope->setUser(['id' => (string) $user->id, 'email' => $user->email]));
        $this->probe('api/v1/_probe/failure', function () {
            $fail = static function (string $secret): never {
                throw new class('Order for jane.doe@example.com (+998 90 111 22 33) failed: Bearer 7|AbCdEfGhIjKlMnOpQrStUvWxYz0123456789abcdef, card 8600 1234 5678 9012.') extends RuntimeException
                {
                    /** @return array<string, string> */
                    public function context(): array
                    {
                        return ['customer' => 'private-exception-context'];
                    }
                };
            };
            $fail('private-argument-value');
        }, ['api', 'auth:sanctum', 'active'], 'POST');

        $response = $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Probe' => 'private-header-value'])
            ->withCredentials()->withUnencryptedCookie('probe', 'private-cookie-value')
            ->postJson('/api/v1/_probe/failure?phone=998901112233&code=private-query-value', [
                'password' => 'private-body-password',
                'note' => 'private-body-note',
            ]);

        $this->assertApiError($response, 500)->assertJsonPath('message', 'Server error.');
        $event = $this->reports->onlyEvent()[1];

        $exception = $event['exception']['values'][0];
        $this->assertStringStartsWith(RuntimeException::class.'@anonymous', $exception['type']);
        $this->assertSame('Order for [email] ([number]) failed: Bearer [token], card [number].', $exception['value']);
        $frames = $exception['stacktrace']['frames'];
        $this->assertNotEmpty(array_filter($frames, fn (array $frame): bool => str_ends_with($frame['filename'], 'tests/Feature/Infrastructure/ErrorReportingTest.php')),
            'The stack trace stays.');
        foreach ($frames as $frame) {
            $this->assertArrayNotHasKey('vars', $frame);
        }

        $this->assertSame(['method' => 'POST', 'url' => url('/api/v1/_probe/failure')], $event['request']);
        $this->assertSame('/api/v1/_probe/failure', $event['transaction']);
        $this->assertSame($response->headers->get('X-Request-Id'), $event['tags']['request_id']);
        $this->assertSame('testing', $event['environment']);
        $this->assertSame(self::RELEASE, $event['release']);
        foreach (['user', 'breadcrumbs', 'extra'] as $key) {
            $this->assertArrayNotHasKey($key, $event);
        }
        $this->assertArrayNotHasKey('laravel', $event['contexts'] ?? []);

        $sent = $this->sentData();
        foreach ([
            'jane.doe@example.com', '90 111 22 33', 'AbCdEfGhIjKlMnOp', '8600 1234', 'private-argument-value', 'private-exception-context',
            'private-header-value', 'X-Probe', 'Authorization', $token, 'private-cookie-value',
            '998901112233', 'private-query-value', 'private-body-password', 'private-body-note',
            (string) $user->email, (string) $user->phone, 'user_id',
        ] as $private) {
            $this->assertStringNotContainsString($private, $sent);
        }
    }

    public function test_a_database_error_is_reported_without_the_values_or_the_sql(): void
    {
        User::factory()->create(['phone' => '+998901112233']);
        $this->probe('api/v1/_probe/database', fn () => User::factory()->create(['phone' => '+998901112233']));

        $this->assertApiError($this->getJson('/api/v1/_probe/database'), 500);
        $event = $this->reports->onlyEvent()[1];

        // The query exception and the PDO exception behind it.
        $this->assertCount(2, $event['exception']['values']);
        foreach ($event['exception']['values'] as $exception) {
            $this->assertSame('SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint "users_phone_unique"', $exception['value']);
        }
        $sent = $this->sentData();
        foreach (['998901112233', 'DETAIL', 'insert into', 'Connection: pgsql', '$2y$'] as $private) {
            $this->assertStringNotContainsString($private, $sent);
        }
    }

    public function test_refusals_business_rules_and_outages_are_not_reported(): void
    {
        $cases = [
            [fn () => validator(['phone' => 'x'], ['phone' => 'integer'])->validate(), 422],
            [fn () => throw new AuthenticationException, 401],
            [fn () => throw new AuthorizationException, 403],
            [fn () => User::query()->findOrFail(PHP_INT_MAX), 404],
            [fn () => abort(409, 'Conflict.'), 409],
            [fn () => throw new ThrottleRequestsException, 429],
            [fn () => throw new DomainRuleViolation('The customer is blocked.', DomainRuleViolation::CUSTOMER_BLOCKED), 422],
            [fn () => throw DependencyUnavailable::storage(new RuntimeException('Disk unreachable.')), 503],
            [fn () => throw new RedisException('Connection refused'), 503],
        ];

        foreach ($cases as $index => [$action, $status]) {
            $this->probe("api/v1/_probe/refusal-{$index}", $action);
            $this->assertApiError($this->getJson("/api/v1/_probe/refusal-{$index}"), $status);
        }
        $this->assertSame([], $this->reports->envelopes);

        // A real error on the same set-up is reported.
        $this->probe('api/v1/_probe/failure', fn () => throw new RuntimeException('Broken.'));
        $this->assertApiError($this->getJson('/api/v1/_probe/failure'), 500);
        $this->assertSame('Broken.', $this->reports->onlyEvent()[1]['exception']['values'][0]['value']);
    }

    /** FINAL_SYSTEM_CHECK.md C6: an answer, like a validation failure — not an ERROR in the application log. */
    public function test_a_business_rule_refusal_is_not_logged_either(): void
    {
        Exceptions::fake();
        $this->probe('api/v1/_probe/rule', fn () => throw new DomainRuleViolation('The customer is blocked.', DomainRuleViolation::CUSTOMER_BLOCKED));
        $this->probe('api/v1/_probe/broken', fn () => throw new RuntimeException('Broken.'));

        $this->assertApiError($this->getJson('/api/v1/_probe/rule'), 422)->assertJsonPath('code', 'customer_blocked');
        $this->assertApiError($this->getJson('/api/v1/_probe/broken'), 500);

        Exceptions::assertNotReported(DomainRuleViolation::class);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_an_unreachable_glitchtip_does_not_change_the_response(): void
    {
        // The SDK's real HTTP client, against the unreachable DSN.
        $hub = $this->app->make(HubInterface::class);
        $options = $hub->getClient()->getOptions();
        $options->setHttpClient(new HttpClient('sentry.php.laravel', 'test'));
        $hub->bindClient((new ClientBuilder($options))->getClient());
        $this->probe('api/v1/_probe/failure', fn () => throw new RuntimeException('Broken.'));

        $started = microtime(true);
        $this->assertApiError($this->getJson('/api/v1/_probe/failure'), 500)->assertJsonPath('message', 'Server error.');
        $this->assertLessThan(2.5, microtime(true) - $started);
        $this->assertSame([], $this->reports->envelopes);
    }

    public function test_outgoing_requests_carry_no_trace_headers(): void
    {
        Http::fake();

        Http::post('https://api.telegram.org/bot0:x/sendMessage', ['text' => 'Alert']);

        Http::assertSent(fn (HttpRequest $request): bool => ! $request->hasHeader('sentry-trace') && ! $request->hasHeader('baggage'));
    }

    public function test_only_error_reporting_is_loaded_never_tracing(): void
    {
        $this->assertNotSame([], $this->app->getProviders(SentryServiceProvider::class));
        $this->assertSame([], $this->app->getProviders(SentryTracingServiceProvider::class));
        $this->assertFalse($this->app->make(Kernel::class)->hasMiddleware(SentryTracingMiddleware::class));
    }
}
