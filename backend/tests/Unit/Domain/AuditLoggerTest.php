<?php

namespace Tests\Unit\Domain;

use App\Domain\Audit\AuditLogger;
use App\Models\Factory;
use PHPUnit\Framework\TestCase;

class AuditLoggerTest extends TestCase
{
    public function test_redact_drops_secret_keys_recursively_in_any_case(): void
    {
        $this->assertSame(
            ['name' => 'a', 'nested' => ['keep' => 1, 'deeper' => ['x' => 2]], 'list' => [['ok' => true]]],
            AuditLogger::redact([
                'name' => 'a',
                'password' => 'p', 'PASSWORD_CONFIRMATION' => 'p', 'access_token' => 't', 'client_secret' => 's',
                'nested' => ['keep' => 1, 'new_password' => 'p', 'deeper' => ['x' => 2, 'Token' => 't']],
                'list' => [['ok' => true, 'secret' => 's']],
            ]),
        );
    }

    public function test_changes_lists_dirty_fields_with_old_and_new_values(): void
    {
        $factory = new Factory;
        $factory->setRawAttributes(['display_name' => 'Old', 'city' => 'Tashkent', 'phone' => '+998712000001'], sync: true);
        $factory->display_name = 'New';
        $factory->city = 'Tashkent';

        $this->assertSame(['display_name' => ['Old', 'New']], AuditLogger::changes($factory));
        $factory->phone = '+998712000002';
        $this->assertSame(['display_name' => ['Old', 'New'], 'phone' => '[changed]'], AuditLogger::changes($factory, ['phone']));
    }
}
