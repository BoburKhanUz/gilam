<?php

declare(strict_types=1);

namespace App\Support\Auth;

use InvalidArgumentException;

/** RFC 4648 Base32 (upper case, no padding) — the format authenticator apps read. */
final class Base32
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $bytes === '' ? '' : $encoded;
    }

    /** @throws InvalidArgumentException on a character outside the alphabet */
    public static function decode(string $encoded): string
    {
        $encoded = rtrim(strtoupper($encoded), '=');
        $bits = '';
        foreach (str_split($encoded) as $char) {
            $value = strpos(self::ALPHABET, $char);
            if ($value === false) {
                throw new InvalidArgumentException('Not a Base32 string.');
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr((int) bindec($chunk));
            }
        }

        return $encoded === '' ? '' : $bytes;
    }
}
