<?php

namespace Tests\Unit\Support;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function formats(): array
    {
        return [
            ['+998901112233', '+998901112233'],
            ['+998 90 111 22 33', '+998901112233'],
            ['+998 (90) 111-22-33', '+998901112233'],
            ['00998901112233', '+998901112233'],
            ['  +998.90.111.22.33  ', '+998901112233'],
        ];
    }

    #[DataProvider('formats')]
    public function test_normalizes_common_formats_to_e164(string $input, string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
        $this->assertTrue(PhoneNumber::isValid(PhoneNumber::normalize($input)));
    }

    public function test_rejects_non_e164_values(): void
    {
        foreach (['901112233', '+0998901112233', '+99890ABC2233', '+12', ''] as $invalid) {
            $this->assertFalse(PhoneNumber::isValid(PhoneNumber::normalize($invalid)), $invalid);
        }
    }

    public function test_login_identifier_normalization(): void
    {
        $this->assertSame('aziz@example.com', PhoneNumber::normalizeLoginIdentifier(' Aziz@Example.COM '));
        $this->assertSame('+998901112233', PhoneNumber::normalizeLoginIdentifier('+998 90 111 22 33'));
    }
}
