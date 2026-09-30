<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Forwarded client addresses are believed only from the proxies listed in
 * TRUSTED_PROXIES (Phase 14, D5): explicit IPs or CIDR ranges, never a
 * wildcard. Anyone else's X-Forwarded-For is ignored, so per-IP rate
 * limits and security logs use the real peer address. Only the client
 * address and scheme are taken from a trusted proxy — never the host.
 *
 * The framework's own resolution is replaced entirely: with no configured
 * proxies it falls back to trusting every caller when the Host header ends
 * in a hosting provider's domain, and the Host header is client-supplied.
 */
class TrustConfiguredProxies extends TrustProxies
{
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;

    protected function setTrustedProxyIpAddresses(Request $request): void
    {
        $request->setTrustedProxies($this->proxies(), $this->getTrustedHeaderNames());
    }

    protected function headers(): int
    {
        return $this->headers;
    }

    /** @return list<string> */
    protected function proxies(): array
    {
        return self::parse(config('platform.trusted_proxies'));
    }

    /**
     * @return list<string>
     *
     * @throws InvalidArgumentException for a wildcard or anything that is not an IP / CIDR
     */
    public static function parse(mixed $value): array
    {
        $entries = array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn (string $e) => $e !== ''));

        foreach ($entries as $entry) {
            [$address, $mask] = array_pad(explode('/', $entry, 2), 2, null);
            $valid = filter_var($address, FILTER_VALIDATE_IP) !== false
                && ($mask === null || (ctype_digit($mask) && (int) $mask <= (str_contains($address, ':') ? 128 : 32)));
            if (! $valid) {
                throw new InvalidArgumentException("TRUSTED_PROXIES entry \"{$entry}\" is not an IP address or CIDR range (wildcards are not allowed).");
            }
        }

        return $entries;
    }
}
