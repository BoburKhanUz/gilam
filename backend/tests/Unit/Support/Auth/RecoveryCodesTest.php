<?php

namespace Tests\Unit\Support\Auth;

use App\Support\Auth\RecoveryCodes;
use PHPUnit\Framework\TestCase;

/** Phase 16b: recovery codes — readable, distinct, compared as typed. */
class RecoveryCodesTest extends TestCase
{
    public function test_ten_distinct_codes_without_ambiguous_characters(): void
    {
        $codes = RecoveryCodes::generate();

        $this->assertCount(RecoveryCodes::COUNT, $codes);
        $this->assertSame(10, RecoveryCodes::COUNT);
        $this->assertSame($codes, array_values(array_unique($codes)));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[2-9A-HJ-NP-Z]{5}-[2-9A-HJ-NP-Z]{5}$/', $code);
        }
        $this->assertNotSame($codes, RecoveryCodes::generate());
    }

    public function test_case_spaces_and_dashes_do_not_matter(): void
    {
        $hash = RecoveryCodes::hash('AB2CD-EF3GH');

        $this->assertSame(hash('sha256', 'AB2CDEF3GH'), $hash);
        foreach (['ab2cd-ef3gh', 'AB2CDEF3GH', ' AB2CD EF3GH ', "ab2cd\u{2013}ef3gh"] as $typed) {
            $this->assertSame($hash, RecoveryCodes::hash($typed), $typed);
        }
        $this->assertNotSame($hash, RecoveryCodes::hash('AB2CD-EF3GJ'));
    }
}
