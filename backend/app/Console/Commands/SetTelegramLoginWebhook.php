<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Telegram\TelegramBotApi;
use Illuminate\Console\Command;
use RuntimeException;

/** Points the sign-in bot at this server; run once per server and after a new bot token or APP_KEY. */
class SetTelegramLoginWebhook extends Command
{
    protected $signature = 'telegram-login:webhook {--url= : The API\'s public address, e.g. https://api.example.uz (default: APP_URL)}';

    protected $description = 'Register this server as the webhook of the customer sign-in bot';

    public function handle(TelegramBotApi $telegram): int
    {
        if (! TelegramBotApi::configured()) {
            $this->components->error('Set TELEGRAM_LOGIN_BOT_TOKEN and TELEGRAM_LOGIN_BOT_USERNAME first.');

            return self::FAILURE;
        }

        $url = rtrim((string) ($this->option('url') ?: config('app.url')), '/').route('v1.auth.telegram.webhook', [], false);
        if (! str_starts_with($url, 'https://')) {
            $this->components->error("Telegram only calls https:// addresses, not {$url}. Without a public address use telegram-login:poll.");

            return self::FAILURE;
        }

        try {
            $bot = $telegram->call('getMe');
            if (strcasecmp((string) ($bot['username'] ?? ''), TelegramBotApi::username()) !== 0) {
                $this->components->error('TELEGRAM_LOGIN_BOT_USERNAME is not the name of the bot this token belongs to.');

                return self::FAILURE;
            }
            $telegram->call('setWebhook', ['url' => $url, 'secret_token' => TelegramBotApi::webhookSecret(), 'allowed_updates' => ['message']]);
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("@{$bot['username']} now sends its messages to {$url}.");

        return self::SUCCESS;
    }
}
