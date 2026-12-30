<?php

declare(strict_types=1);

namespace App\Support\Telegram;

use App\Actions\Auth\TelegramLoginRefused;
use App\Actions\Auth\TelegramLogins;
use App\Support\PhoneNumber;
use Illuminate\Support\Str;

/**
 * The customer sign-in bot (docs/architecture/TELEGRAM_LOGIN.md §3): one
 * Telegram update in, at most one sendMessage out. It makes no HTTP call
 * itself: the webhook returns the message as its response, the polling
 * command sends it. Private chats only.
 */
final class TelegramLoginBot
{
    private const FALLBACK_NAME = ['uz' => 'Mijoz', 'ru' => 'Клиент'];

    public function __construct(private readonly TelegramLogins $logins) {}

    /**
     * @param  array<string, mixed>  $update
     * @return array<string, mixed>|null sendMessage parameters, or null when there is nothing to say
     */
    public function handle(array $update): ?array
    {
        $message = $update['message'] ?? null;
        // In a private chat its id is the sender's own id.
        $chatId = is_array($message) ? data_get($message, 'chat.id') : null;

        if (! is_int($chatId) || data_get($message, 'chat.type') !== 'private') {
            return null;
        }

        $locale = $this->logins->localeOf($chatId)
            ?? (str_starts_with((string) data_get($message, 'from.language_code'), 'ru') ? 'ru' : 'uz');
        $text = is_string($message['text'] ?? null) ? trim($message['text']) : '';

        if (preg_match('/^\/start\s+([A-Za-z0-9_-]{1,64})$/', $text, $matches) === 1) {
            $opened = $this->logins->openChat($chatId, $matches[1]);

            return $opened === null ? $this->say($chatId, $locale, 'expired') : $this->askForPhone($chatId, $opened, 'welcome');
        }

        if (is_array($message['contact'] ?? null)) {
            return $this->contact($chatId, $locale, $message['contact']);
        }

        return $this->logins->localeOf($chatId) === null
            ? $this->say($chatId, $locale, 'open_the_app')
            : $this->askForPhone($chatId, $locale, 'press_the_button');
    }

    /**
     * @param  array<string, mixed>  $contact
     * @return array<string, mixed>
     */
    private function contact(int $chatId, string $locale, array $contact): array
    {
        if ($this->logins->localeOf($chatId) === null) {
            return $this->say($chatId, $locale, 'expired');
        }

        // Only the sender's own number: somebody else's contact, or one typed
        // in by hand, has another user_id or none.
        $phone = '+'.ltrim(PhoneNumber::normalize((string) ($contact['phone_number'] ?? '')), '+');
        if (($contact['user_id'] ?? null) !== $chatId || ! PhoneNumber::isValid($phone)) {
            return $this->askForPhone($chatId, $locale, 'own_number_only');
        }

        try {
            $code = $this->logins->issueCode($chatId, $phone, $this->name($contact, $locale));
        } catch (TelegramLoginRefused) {
            return $this->say($chatId, $locale, 'expired');
        }

        if ($code === null) {
            return $this->say($chatId, $locale, 'too_many_codes');
        }

        return [
            ...$this->say($chatId, $locale, 'code', ['code' => $code, 'minutes' => (string) intdiv(TelegramLogins::CODE_TTL_SECONDS, 60)]),
            'parse_mode' => 'HTML',
            'reply_markup' => ['inline_keyboard' => [[
                ['text' => __('telegram_login.copy_code', [], $locale), 'copy_text' => ['text' => $code]],
            ]]],
        ];
    }

    /** @return array<string, mixed> */
    private function askForPhone(int $chatId, string $locale, string $text): array
    {
        return [
            ...$this->say($chatId, $locale, $text),
            'reply_markup' => [
                'keyboard' => [[['text' => __('telegram_login.share_phone', [], $locale), 'request_contact' => true]]],
                'resize_keyboard' => true,
                'one_time_keyboard' => true,
            ],
        ];
    }

    /**
     * @param  array<string, string>  $replace
     * @return array<string, mixed>
     */
    private function say(int $chatId, string $locale, string $text, array $replace = []): array
    {
        return ['chat_id' => $chatId, 'text' => __('telegram_login.'.$text, $replace, $locale)];
    }

    /**
     * The name a new account starts with; the customer can change it in the profile.
     *
     * @param  array<string, mixed>  $contact
     */
    private function name(array $contact, string $locale): string
    {
        $name = trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? ''));
        $name = Str::limit(Str::squish(preg_replace('/\p{C}+/u', '', $name) ?? ''), 120, '');

        return mb_strlen($name) < 2 ? self::FALLBACK_NAME[$locale] : $name;
    }
}
