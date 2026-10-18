<?php

namespace Tests\Unit\Support\Auth;

use App\Support\Auth\Base32;
use App\Support\Auth\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Phase 16b: TOTP against the RFC test vectors — the codes every authenticator app computes. */
class TotpTest extends TestCase
{
    /** The RFC test secret: ASCII "12345678901234567890". */
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /** Inside a step: 1 800 000 015 = 60 000 000 × 30 + 15. */
    private const NOW = 1_800_000_015;

    /** RFC 6238 Appendix B (SHA1): time → the 8-digit TOTP. */
    public static function rfc6238(): array
    {
        return [
            [59, '94287082'],
            [1111111109, '07081804'],
            [1111111111, '14050471'],
            [1234567890, '89005924'],
            [2000000000, '69279037'],
            [20000000000, '65353130'],
        ];
    }

    #[DataProvider('rfc6238')]
    public function test_rfc_6238_vectors(int $time, string $code): void
    {
        $this->assertSame($code, Totp::codeAt(self::SECRET, Totp::step($time), 8));
        // The six digits an app shows are the same value modulo 10^6.
        $this->assertSame(substr($code, -6), Totp::codeAt(self::SECRET, Totp::step($time)));
    }

    public function test_rfc_4226_hotp_vectors(): void
    {
        $expected = ['755224', '287082', '359152', '969429', '338314', '254676', '287922', '162583', '399871', '520489'];

        foreach ($expected as $counter => $code) {
            $this->assertSame($code, Totp::codeAt(self::SECRET, $counter), "counter {$counter}");
        }
    }

    public function test_the_parameters_are_the_authenticator_app_defaults(): void
    {
        $this->assertSame([30, 6, 1], [Totp::PERIOD, Totp::DIGITS, Totp::WINDOW]);
        $this->assertSame(0, Totp::step(29));
        $this->assertSame(1, Totp::step(30));
        $this->assertSame(60_000_000, Totp::step(self::NOW));
    }

    public function test_codes_one_step_either_side_are_accepted_as_their_own_step(): void
    {
        $step = Totp::step(self::NOW);

        foreach ([-1, 0, 1] as $offset) {
            $this->assertSame($step + $offset, Totp::verify(self::SECRET, Totp::codeAt(self::SECRET, $step + $offset), self::NOW), "offset {$offset}");
        }
        foreach ([-3, -2, 2, 3] as $offset) {
            $this->assertNull(Totp::verify(self::SECRET, Totp::codeAt(self::SECRET, $step + $offset), self::NOW), "offset {$offset}");
        }
    }

    public function test_a_step_at_or_before_the_last_used_one_is_refused(): void
    {
        $step = Totp::step(self::NOW);
        $code = Totp::codeAt(self::SECRET, $step);

        $this->assertNull(Totp::verify(self::SECRET, $code, self::NOW, $step));
        $this->assertNull(Totp::verify(self::SECRET, $code, self::NOW, $step + 1));
        $this->assertNull(Totp::verify(self::SECRET, Totp::codeAt(self::SECRET, $step - 1), self::NOW, $step - 1));
        $this->assertSame($step, Totp::verify(self::SECRET, $code, self::NOW, $step - 1));
        $this->assertSame($step + 1, Totp::verify(self::SECRET, Totp::codeAt(self::SECRET, $step + 1), self::NOW, $step));
    }

    public function test_only_exactly_six_digits_are_a_code(): void
    {
        $code = Totp::codeAt(self::SECRET, Totp::step(self::NOW));

        foreach ([" {$code}", "{$code} ", "{$code}\n", substr($code, 1), "{$code}0", Totp::codeAt(self::SECRET, Totp::step(self::NOW), 8), '', 'abcdef', '12 345'] as $wrong) {
            $this->assertNull(Totp::verify(self::SECRET, $wrong, self::NOW), var_export($wrong, true));
        }
    }

    public function test_secrets_are_160_random_bits_in_base32(): void
    {
        $secret = Totp::generateSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertSame(20, strlen(Base32::decode($secret)));
        $this->assertNotSame($secret, Totp::generateSecret());
    }

    public function test_the_uri_is_the_key_uri_format_authenticator_apps_scan(): void
    {
        $this->assertSame(
            'otpauth://totp/Carpet%20Platform:boss%40example.uz?secret='.self::SECRET.'&issuer=Carpet%20Platform&algorithm=SHA1&digits=6&period=30',
            Totp::uri(self::SECRET, 'boss@example.uz', 'Carpet Platform'),
        );
    }
}
