<?php

declare(strict_types=1);

namespace App\Support\Auth;

/**
 * Time-based one-time passwords, RFC 6238 (TOTP over RFC 4226 HOTP):
 * HMAC-SHA1, 30-second steps, 6 digits — what every authenticator app
 * uses by default. Phase 16b, decision Q10.
 */
final class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    /** Accepted steps either side of now (clock drift, slow typing). */
    public const WINDOW = 1;

    /** A new secret: 160 random bits, Base32. */
    public static function generateSecret(): string
    {
        return Base32::encode(random_bytes(20));
    }

    public static function step(int $timestamp): int
    {
        return intdiv($timestamp, self::PERIOD);
    }

    /** The code of one time step. */
    public static function codeAt(string $secret, int $step, int $digits = self::DIGITS): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), Base32::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * The step a code belongs to, within WINDOW steps of $timestamp and
     * later than $after (each step is accepted once), or null.
     */
    public static function verify(string $secret, string $code, int $timestamp, ?int $after = null): ?int
    {
        if (preg_match('/\A\d{'.self::DIGITS.'}\z/', $code) !== 1) {
            return null;
        }

        $now = self::step($timestamp);
        for ($step = $now - self::WINDOW; $step <= $now + self::WINDOW; $step++) {
            if ($after !== null && $step <= $after) {
                continue;
            }
            if (hash_equals(self::codeAt($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** The otpauth:// URI an authenticator app scans (Key Uri Format). */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account).'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
