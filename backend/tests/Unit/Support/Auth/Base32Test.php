<?php

namespace Tests\Unit\Support\Auth;

use App\Support\Auth\Base32;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Phase 16b: Base32 against RFC 4648 §10 — written without padding, read with or without. */
class Base32Test extends TestCase
{
    public static function rfc4648(): array
    {
        return [
            ['', ''],
            ['f', 'MY'],
            ['fo', 'MZXQ'],
            ['foo', 'MZXW6'],
            ['foob', 'MZXW6YQ'],
            ['fooba', 'MZXW6YTB'],
            ['foobar', 'MZXW6YTBOI'],
        ];
    }

    #[DataProvider('rfc4648')]
    public function test_rfc_4648_vectors(string $bytes, string $encoded): void
    {
        $this->assertSame($encoded, Base32::encode($bytes));
        $this->assertSame($bytes, Base32::decode($encoded));
        $this->assertSame($bytes, Base32::decode(str_pad($encoded, (int) ceil(strlen($encoded) / 8) * 8, '=')), 'padded');
        $this->assertSame($bytes, Base32::decode(strtolower($encoded)), 'lower case');
    }

    public function test_any_bytes_survive_a_round_trip(): void
    {
        for ($length = 1; $length <= 40; $length++) {
            $bytes = random_bytes($length);
            $this->assertSame($bytes, Base32::decode(Base32::encode($bytes)), "{$length} bytes");
        }
        $this->assertSame("\x00\x00\xff\xff", Base32::decode(Base32::encode("\x00\x00\xff\xff")));
    }

    public function test_characters_outside_the_alphabet_are_refused(): void
    {
        foreach (['MZXW1', 'MZXW0', 'MZXW8', 'MZ XW', 'MZ-XW', 'MZXW!'] as $invalid) {
            try {
                Base32::decode($invalid);
                $this->fail("{$invalid} was accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
