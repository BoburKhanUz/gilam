<?php

namespace Tests\Unit\Support\Operations;

use App\Support\Operations\ErrorReportScrubber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Phase 16c: exception messages lose personal data, secrets and SQL values before they reach GlitchTip. */
class ErrorReportScrubberTest extends TestCase
{
    public static function messages(): array
    {
        return [
            'e-mail' => ['No account for Aziz.Karimov+1@mail.example.uz.', 'No account for [email].'],
            'phone, international' => ['Push to +998901112233 failed.', 'Push to [number] failed.'],
            'phone, spaced' => ['Call +998 (90) 111-22-33 now', 'Call [number] now'],
            'phone, dotted' => ['Number 998.90.111.22.33 is taken', 'Number [number] is taken'],
            'phone, local' => ['Number 90 111 22 33 is taken', 'Number [number] is taken'],
            'card' => ['Card 8600 1234 5678 9012 declined', 'Card [number] declined'],
            'short numbers stay' => ['Order 123456 failed with 500 on port 5432', 'Order 123456 failed with 500 on port 5432'],
            'bearer' => ['Header was Bearer 12|AbCdEfGhIjKlMnOpQrStUvWxYz0123456789abcd, refused', 'Header was Bearer [token], refused'],
            'token with digits' => ['Token 7|a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0 expired', 'Token 7|[token] expired'],
            'hash' => ['Challenge 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08 unknown', 'Challenge [token] unknown'],
            'mixed-case key' => ['Key AbCdEfGhIjKlMnOpQrStUvWxYzAbCdEfGh rejected', 'Key [token] rejected'],
            'long names stay' => ['Column two_factor_recovery_codes_generated_at missing', 'Column two_factor_recovery_codes_generated_at missing'],
            'paths stay' => ['File /var/www/html/vendor/laravel/framework/src/Illuminate/Foundation/Application.php', 'File /var/www/html/vendor/laravel/framework/src/Illuminate/Foundation/Application.php'],
            'url query' => ['GET https://api.example.uz/v1/customers?phone=%2B998901112233&page=2 timed out', 'GET https://api.example.uz/v1/customers?[query] timed out'],
            'url fragment' => ['Open https://example.uz/reset#code=abc', 'Open https://example.uz/reset?[query]'],
            'telegram' => ['POST https://api.telegram.org/bot123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw/sendMessage failed', 'POST https://api.telegram.org/bot[token]/sendMessage failed'],
            'unique violation' => [
                "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"users_phone_unique\"\nDETAIL:  Key (phone)=(+998901112233) already exists. (Connection: pgsql, SQL: insert into \"users\" (\"phone\") values (+998901112233))",
                'SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint "users_phone_unique"',
            ],
            'invalid input' => [
                'SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type bigint: "aziz@example.uz" (Connection: pgsql, SQL: select * from "orders" where "id" = aziz@example.uz)',
                'SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type bigint: "[value]"',
            ],
            'other messages keep their lines' => ["First line\nSecond line: \"kept\"", "First line\nSecond line: \"kept\""],
        ];
    }

    #[DataProvider('messages')]
    public function test_scrubs_a_message(string $message, string $expected): void
    {
        $this->assertSame($expected, ErrorReportScrubber::message($message));
    }

    public function test_long_messages_are_cut(): void
    {
        $this->assertSame(1000, mb_strlen(ErrorReportScrubber::message(str_repeat('ab ', 1000))));
        $this->assertSame('Ошибка: заказ не найден', ErrorReportScrubber::message('Ошибка: заказ не найден'));
    }
}
