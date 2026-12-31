# Customer sign-in with an SMS code

The customer app's sign-in window asks for one thing, the phone number, and
sends a 6-digit code to it. There is no password and no separate
registration. This is the owner's decision; it replaces D4's "no SMS" for
the customer app. Beside it stands the free way,
[TELEGRAM_LOGIN.md](TELEGRAM_LOGIN.md). Endpoints:
[`docs/api/v1/auth.md`](../api/v1/auth.md).

## 1. Flow

| Step | App | Server |
|---|---|---|
| 1 | phone number, *Davom etish* → `POST start` | a sign-in: `request` (the app's secret); the code goes out by SMS |
| 2 | the code, typed or pasted; the sixth digit sends it → `POST verify` with `request` + code | account and token |
| 3 | only for a new account: "Tanishib olaylik", the name → `PATCH customer/profile` | |

*Kodni qayta yuborish* appears when `resend_in` has passed and starts a new
sign-in; the earlier code no longer fits.

## 2. Account rules

The same as with Telegram ([TELEGRAM_LOGIN.md](TELEGRAM_LOGIN.md) §2), in
one class for both, `CompleteCodeLogin`. One difference: an SMS brings no
name, so a new account is called *Mijoz* / *Клиент* until step 3, and
`new_account: true` tells the app to ask.

Password sign-in (`auth/login`) and `auth/register` stay in the API: the
organization app and the admin panel use the first. The customer app calls
neither.

## 3. Limits and threats

| Threat | Answer |
|---|---|
| Running up the SMS bill | Uzbek numbers only (`+998` and 9 digits); one message a minute and 5 an hour per phone; 10 starts a minute and 60 an hour per IP |
| Flooding somebody's phone | the same limits per phone |
| Finding out who has an account | `start` answers the same for every number |
| Guessing codes | 5 attempts per sign-in, counted before the comparison; 30 requests a minute per IP |
| A code read over the shoulder | works only with the `request` secret of the app that asked for it |
| A stranger asks for a code and talks its owner into reading it out | the message says to tell nobody; the code lives 5 minutes. A victim who hands it over lets the stranger in, as with any code |
| Using a code twice, also in parallel | an atomic one-time mark (`Cache::add`) |
| A phone number with a new owner | the new owner can sign in to the old account: the number is the identity, as in every sign-in of this kind |
| Reading Redis | keys are SHA-256 hashes, the code is an HMAC, the provider's token is encrypted; the phone of an unfinished sign-in stays there for at most 10 minutes |
| Codes or credentials in logs | errors carry only the HTTP status. The `log` driver writes the code on purpose and is refused in production |

A message the provider did not take does not count: the customer can try
again at once.

## 4. The provider

`App\Support\Sms\SmsGateway` is the only place that knows the provider.

| `SMS_DRIVER` | What happens |
|---|---|
| `eskiz` | sent through [Eskiz.uz](https://eskiz.uz); needs `SMS_ESKIZ_EMAIL`, `SMS_ESKIZ_PASSWORD`, `SMS_ESKIZ_FROM` |
| `log` | nothing is sent; the message is in the application log. Development only |
| empty | off: `start` answers 503 `sms_login_unavailable`, the app offers Telegram |

To switch it on:

1. A contract with Eskiz and a sender name (`SMS_ESKIZ_FROM`).
2. Have the two texts approved exactly as they are in
   `backend/lang/{uz,ru}/sms_login.php`; a changed text needs a new
   approval. Each fits one message (160 Latin or 70 Cyrillic characters).
3. The four values in `.env.production`, then `./dc.sh up -d`.
4. Sign in once from a real phone, in both languages.

Not tried against the real provider yet: the tests answer in its place.

In development the code is in the log:
`docker compose exec app tail -f storage/logs/laravel.log`.
