import type { Dictionary } from "./uz";
import uz from "./uz";
import ru from "./ru";

export type { Dictionary };
export type Locale = "uz" | "ru";
export const LOCALES: Locale[] = ["uz", "ru"];
export const DEFAULT_LOCALE: Locale = "uz";
export const LOCALE_COOKIE = "cp_admin_locale";

const dictionaries: Record<Locale, Dictionary> = { uz, ru };

export function isLocale(value: unknown): value is Locale {
  return value === "uz" || value === "ru";
}

export function dictionary(locale: Locale): Dictionary {
  return dictionaries[locale];
}

/** Replaces `{name}` placeholders. */
export function fmt(template: string, vars: Record<string, string | number> = {}): string {
  return template.replace(/\{(\w+)\}/g, (match, key: string) => (key in vars ? String(vars[key]) : match));
}
