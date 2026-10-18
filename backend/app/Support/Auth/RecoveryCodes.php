<?php

declare(strict_types=1);

namespace App\Support\Auth;

/**
 * Single-use recovery codes for two-factor authentication (Phase 16b):
 * XXXXX-XXXXX from 32 unambiguous characters (no 0/O, 1/I), 50 random bits
 * each. Only their SHA-256 hashes are stored — high-entropy random values
 * need no slow hash.
 */
final class RecoveryCodes
{
    public const COUNT = 10;

    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** @return list<string> */
    public static function generate(): array
    {
        $codes = [];
        while (count($codes) < self::COUNT) {
            $chars = '';
            for ($i = 0; $i < 10; $i++) {
                $chars .= self::ALPHABET[random_int(0, 31)];
            }
            $codes[substr($chars, 0, 5).'-'.substr($chars, 5)] = true;
        }

        return array_keys($codes);
    }

    /** As typed: case, spaces and dashes do not matter. */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalize($code));
    }
}
