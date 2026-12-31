<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Telegram\TelegramBotApi;
use App\Support\Telegram\TelegramLoginBot;
use Illuminate\Console\Command;
use RuntimeException;

/** The sign-in bot on a developer's computer, which Telegram cannot call: asks for updates instead. */
class PollTelegramLogin extends Command
{
    protected $signature = 'telegram-login:poll {--once : Answer the waiting messages and stop}';

    protected $description = 'Run the customer sign-in bot without a public address (development only)';

    public function handle(TelegramBotApi $telegram, TelegramLoginBot $bot): int
    {
        // Polling removes the webhook, which would silence a real server.
        if ($this->laravel->environment('production')) {
            $this->components->error('Production uses the webhook: php artisan telegram-login:webhook.');

            return self::FAILURE;
        }
        if (! TelegramBotApi::configured()) {
            $this->components->error('Set TELEGRAM_LOGIN_BOT_TOKEN and TELEGRAM_LOGIN_BOT_USERNAME first.');

            return self::FAILURE;
        }

        $offset = 0;
        $wait = $this->option('once') ? 0 : 25;

        try {
            $telegram->call('deleteWebhook');
            $this->components->info('@'.TelegramBotApi::username().' is answering. Ctrl+C stops it.');

            do {
                foreach ($telegram->call('getUpdates', ['offset' => $offset, 'timeout' => $wait, 'allowed_updates' => ['message']], $wait + 10) as $update) {
                    $offset = $update['update_id'] + 1;
                    $reply = $bot->handle($update);
                    if ($reply !== null) {
                        $telegram->call('sendMessage', $reply);
                    }
                }
            } while (! $this->option('once'));

            // Asking past the last update marks them all as answered.
            if ($offset > 0) {
                $telegram->call('getUpdates', ['offset' => $offset, 'timeout' => 0]);
            }
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
