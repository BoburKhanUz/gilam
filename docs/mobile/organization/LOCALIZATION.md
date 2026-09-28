# Localization

- **Languages:** Uzbek (Latin) is the template and default, Russian second;
  English can be added with `app_en.arb`. Resolution: the saved choice →
  the device language → Uzbek. Changed in Koʻproq → Til.
- **Source:** `mobile-app-organization/tool/gen_arb.py` holds every string
  as `(uz, ru)` and writes `lib/l10n/app_uz.arb` / `app_ru.arb`
  (`flutter gen-l10n` runs on `pub get`). It refuses an ASCII or typographic
  apostrophe in Uzbek: **ʻ** (U+02BB) in oʻ / gʻ, **ʼ** (U+02BC) for the
  tutuq belgisi (Toʻlovlar, Koʻproq, Maʼlumot, Qatʼiy).
- **Vocabulary:** Qabul qilish, Rad etish, Oʻlchash, Yakuniy narx, Mijoz
  tasdigʻi kutilmoqda, Yuvishda, Quritishda, Tayyor, Yetkazilmoqda,
  Hisob-kitob, Qoldiq, Ortiqcha toʻlov, Naqd / Karta / Bank oʻtkazmasi /
  Onlayn; Russian: Принять, Отклонить, Замер, Итоговая цена, Ожидает
  подтверждения клиента, Стирка, Сушка, Готов, Остаток, Переплата.
  Phase 10: Qaytarish / Возврат, Xarajatlar / Расходы, Tahlil / Аналитика,
  Bugun · Hafta · Oy · Chorak · Yil · Boshqa / Сегодня · Неделя · Месяц ·
  Квартал · Год · Другой, Qaytarilishi kerak / К возврату клиентам,
  Elektr energiyasi, Suv, Gaz, Ijara, Ish haqi, Yuvish vositalari,
  Transport, Uskuna taʼmiri, Reklama, Boshqa.
- **Permissions** are shown by localized names (the server's English label
  is a fallback for unknown future keys).
- **Money:** whole soʻm, groups of three with a non-breaking space:
  `189 980 soʻm` / `189 980 сум`; never `$`, `USD` or `UZS`. Signed
  differences `+6 840 soʻm` / `−6 840 soʻm`. Money input groups as typed and
  accepts whole numbers only. Very large amounts scale down slightly on
  narrow screens instead of wrapping mid-number.
- **Phones:** typed as `XX XXX XX XX` after a fixed `+998`, shown as
  `+998 90 123 45 67`, sent as E.164.
- **Time:** Asia/Tashkent (UTC+5) whatever the device zone; `27 sentabr,
  14:05`, `27.09.2026`; journal and report periods are Tashkent days,
  resolved by the server (`Sentabr 2026`, `3-chorak, 2026` / `3 квартал
  2026`, `2026`).
- **Shares:** the server's basis points shown as `68,89 %`.
- **Checked by:** `test/unit/localization_test.dart` (key and placeholder
  parity, apostrophes, currency words) and the screen tour in both
  languages.
