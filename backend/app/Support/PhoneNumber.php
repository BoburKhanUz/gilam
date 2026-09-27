<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Phone numbers are stored in E.164 form (+998901234567). Input may contain
 * spaces, dashes, dots or parentheses, and may use a 00 international prefix.
 */
final class PhoneNumber
{
    public const E164_PATTERN = '/^\+[1-9][0-9]{7,14}$/';

    public static function normalize(string $input): string
    {
        $digits = preg_replace('/[\s().\-]/', '', trim($input)) ?? '';

        return str_starts_with($digits, '00') ? '+'.substr($digits, 2) : $digits;
    }

    public static function isValid(string $phone): bool
    {
        return preg_match(self::E164_PATTERN, $phone) === 1;
    }

    /** Normalizes a login identifier the same way for lookup and rate-limit keys. */
    public static function normalizeLoginIdentifier(string $login): string
    {
        $login = trim($login);

        return str_contains($login, '@') ? mb_strtolower($login) : self::normalize($login);
    }
}
