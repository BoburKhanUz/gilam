"use server";

import { cookies } from "next/headers";
import { refresh } from "next/cache";
import { secureCookies } from "@/lib/config";
import { isLocale, LOCALE_COOKIE } from "@/lib/i18n";

/** Interface language (uz / ru) — a preference cookie, no account data. */
export async function setLocale(formData: FormData): Promise<void> {
  const locale = formData.get("locale");
  if (!isLocale(locale)) return;
  (await cookies()).set(LOCALE_COOKIE, locale, {
    path: "/",
    maxAge: 60 * 60 * 24 * 365,
    httpOnly: true,
    sameSite: "lax",
    secure: secureCookies(),
  });
  refresh();
}
