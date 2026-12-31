# Customer sign-in with Telegram

Approved design: the customer app's sign-in window offers **Telegram orqali
kirish** beside the SMS code ([SMS_LOGIN.md](SMS_LOGIN.md)). It proves the
phone number for free, without an SMS provider. Endpoints: [`docs/api/v1/auth.md`](../api/v1/auth.md).

## 1. Flow

| Step | App | Server | Telegram |
|---|---|---|---|
| 1 | `POST start` | a sign-in: `request` (the app's secret) and a start token | |
| 2 | opens `t.me/<bot>?start=<token>` | the chat now belongs to that sign-in | the customer presses **Start** |
| 3 | | the contact is checked, a 6-digit code is made | the customer presses **Raqamni yuborish** |
| 4 | | | the bot sends the code with a copy button |
| 5 | `POST verify` with `request` + code | account and token | |

## 2. Account rules

`App\Actions\Auth\CompleteCodeLogin`, for both kinds of code.

- **New phone** → a customer account: the name from Telegram (editable in
  the profile), phone verified, no password (`users.password` is null).
- **Customer with a verified phone** → signed in; password and other
  sessions stay.
- **Customer with an unverified phone** → signed in, the phone becomes
  verified, and the old password and every session end. Registration with a
  password never proved the number, so somebody else could have registered
  it and waited for its owner's orders.
- **Owner, employee, Super Admin** → 403. They keep the password sign-in; a
  Super Admin's two-factor authentication cannot be walked around here.
- **Suspended** → 403, nothing changes.

A verified phone also links the factory's walk-in record with the same
number at the first order (`ManageFactoryCustomer::forPlatformCustomer`).

## 3. The bot

`App\Support\Telegram\TelegramLoginBot` turns one update into at most one
message and makes no HTTP call:

- **Server:** Telegram calls `POST /api/v1/auth/telegram/webhook`; the
  answer is the response body.
- **Developer's computer:** `php artisan telegram-login:poll` asks Telegram
  for the messages (it refuses to run in production, where it would remove
  the webhook).

It reads private chats only, answers in the app's language (`uz`, `ru`) and
stores nothing about the Telegram account.

## 4. Threats

| Threat | Answer |
|---|---|
| Someone sends another person's contact | accepted only when the contact's `user_id` is the sender's |
| A code read over the shoulder or from a chat | works only with the `request` secret of the app that started the sign-in |
| A stranger starts a sign-in, sends the victim the bot link and asks for the code | the bot's message says to tell nobody; the code lives 5 minutes. As with any code, a victim who hands it over lets the stranger in |
| Guessing codes | 5 attempts per sign-in, counted before the comparison; 30 requests a minute per IP |
| Flooding a phone with codes | 5 codes per phone in 15 minutes, and only its owner can ask |
| Using a code twice, also in parallel | an atomic one-time mark (`Cache::add`) |
| Forged webhook calls | `X-Telegram-Bot-Api-Secret-Token`, an HMAC of the bot token with `APP_KEY`, compared in constant time |
| Reading Redis | keys are SHA-256 hashes of the secrets and the code is an HMAC; the phone and name of an unfinished sign-in stay there for at most 10 minutes |
| The bot token in logs | only the two commands use it; their errors never contain the URL |

## 5. Setting up

1. [@BotFather](https://t.me/BotFather) → `/newbot`. A bot of its own, not
   the operations alert bot.
2. `.env.production` (or `.env` in development):
   `TELEGRAM_LOGIN_BOT_TOKEN`, `TELEGRAM_LOGIN_BOT_USERNAME` (without `@`).
3. Server: `./dc.sh up -d`, then
   `./dc.sh run --rm app php artisan telegram-login:webhook`.
   Development: `docker compose up -d`, then
   `docker compose exec app php artisan telegram-login:poll`.

Run `telegram-login:webhook` again after a new bot token or a new
`APP_KEY`: both change the webhook secret.
