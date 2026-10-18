<?php

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use PHPUnit\Framework\Assert;
use Sentry\ClientBuilder;
use Sentry\HttpClient\HttpClientInterface;
use Sentry\HttpClient\Request;
use Sentry\HttpClient\Response;
use Sentry\Options;
use Sentry\State\HubInterface;

/**
 * Stands in for the network under the Sentry SDK (Phase 16c): the SDK's own
 * transport serializes each report into an envelope exactly as it would be
 * sent to GlitchTip, and this keeps it instead of sending it.
 */
final class RecordingSentryHttpClient implements HttpClientInterface
{
    /** @var list<string> */
    public array $envelopes = [];

    /** Rebuilds the application's Sentry client (same options) on top of a recorder. */
    public static function install(Application $app): self
    {
        $recorder = new self;
        $hub = $app->make(HubInterface::class);
        $options = $hub->getClient()?->getOptions();
        Assert::assertNotNull($options, 'The Sentry SDK has no client.');

        $options->setHttpClient($recorder);
        $hub->bindClient((new ClientBuilder($options))->getClient());

        return $recorder;
    }

    public function sendRequest(Request $request, Options $options): Response
    {
        $this->envelopes[] = (string) $request->getStringBody();

        return new Response(200, [], '');
    }

    /**
     * The one report sent: the raw envelope and its decoded event.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function onlyEvent(): array
    {
        Assert::assertCount(1, $this->envelopes, 'Expected exactly one error report.');
        $lines = explode("\n", $this->envelopes[0]);
        Assert::assertGreaterThanOrEqual(3, count($lines));
        Assert::assertSame('event', json_decode($lines[1], true)['type'] ?? null);

        return [$this->envelopes[0], json_decode($lines[2], true, flags: JSON_THROW_ON_ERROR)];
    }
}
