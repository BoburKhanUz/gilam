# Customer app — localization

Languages: **Uzbek (Latin)** — template and default — and **Russian**.
Files: `mobile-app-customer/lib/l10n/app_uz.arb`, `app_ru.arb`; generated
`AppLocalizations` (`flutter gen-l10n`, run automatically by `flutter pub
get` / builds).

## Language choice

Saved choice on the device → the profile's `preferred_locale` (adopted on
first sign-in) → device language (uz / ru) → Uzbek. Switching (Profile →
Til, or UZ/RU on the welcome screen) applies immediately and is saved to the
profile when signed in.

## Rules

- No user-facing string in widgets: every text comes from the ARB files
  (`test/unit/localization_test.dart` scans `lib/` for literals; only
  "UZ", "RU" and the OpenStreetMap attribution are allowed).
- Both files have the same keys and placeholders (tested).
- Uzbek Latin uses the official letters: **oʻ, gʻ** with U+02BB (ʻ) and the
  tutuq belgisi with U+02BC (ʼ) — e.g. `soʻm`, `Maʼlumot` (tested: no ASCII
  quote after o/g).
- Factory and service names are shown as the factory entered them (not
  translated). Server messages are English; the app shows its own text and
  adds the server's only as detail for rule refusals.

## Formats

| What | Uzbek | Russian |
|---|---|---|
| Money | `189 980 soʻm` | `189 980 сум` |
| Difference | `+6 840 soʻm` / `−6 840 soʻm` | same with `сум` |
| Phone | `+998 90 123 45 67` | same |
| Date / time (Asia/Tashkent, UTC+5) | `27 sentabr, 14:05` · `27.09.2026` | `27 сентября, 14:05` · `27.09.2026` |
| Sizes | `3.6 × 2.2 m (7.92 m²)` | `3.6 × 2.2 м (7.92 м²)` |

Thousands are separated by a non-breaking space; amounts are whole soʻm.

## Adding English

Add `lib/l10n/app_en.arb` with every key, add `'en'` to
`supportedLanguageCodes` (`lib/core/localization/locale_controller.dart`)
and a row in the language screen. The backend already accepts
`preferred_locale: en`.
