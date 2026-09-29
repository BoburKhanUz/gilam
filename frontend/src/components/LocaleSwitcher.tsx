"use client";

import { Languages } from "lucide-react";
import { setLocale } from "@/app/actions/locale";
import { LOCALES, dictionary } from "@/lib/i18n";
import { useT } from "./I18nProvider";

/** Language buttons (a real form: works without JavaScript too). */
export function LocaleSwitcher() {
  const { locale, t } = useT();
  return (
    <form action={setLocale} className="row" aria-label={t.nav.language}>
      <Languages size={16} aria-hidden="true" />
      {LOCALES.map((l) => (
        <button
          key={l}
          type="submit"
          name="locale"
          value={l}
          className="btn btn-sm btn-ghost"
          aria-pressed={l === locale}
          lang={dictionary(l).meta.htmlLang}
        >
          {dictionary(l).meta.label}
        </button>
      ))}
    </form>
  );
}
