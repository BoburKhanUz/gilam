import type { Dictionary } from "./i18n";

/**
 * Display formatting. Deterministic (no locale-dependent Intl output), so
 * server and client render identical text. Business timezone:
 * Asia/Tashkent (UTC+5, no DST) — the API's report timezone.
 */
export const BUSINESS_TZ = "Asia/Tashkent";
const NBSP = " ";

export function groupDigits(value: number): string {
  const sign = value < 0 ? "−" : "";
  return sign + Math.abs(Math.trunc(value)).toString().replace(/\B(?=(\d{3})+(?!\d))/g, NBSP);
}

/** Whole soʻm (the API never sends fractions — no floats for money). */
export function money(amount: number, t: Dictionary): string {
  return `${groupDigits(amount)}${NBSP}${t.money.currency}`;
}

function parts(iso: string): Record<string, string> | null {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return null;
  const out: Record<string, string> = {};
  for (const p of new Intl.DateTimeFormat("en-GB", {
    timeZone: BUSINESS_TZ,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    hourCycle: "h23",
  }).formatToParts(date)) {
    out[p.type] = p.value;
  }
  return out;
}

/** `29.09.2026 10:31` in Tashkent time. */
export function dateTime(iso: string | null | undefined): string {
  if (!iso) return "—";
  const p = parts(iso);
  return p ? `${p.day}.${p.month}.${p.year} ${p.hour}:${p.minute}` : "—";
}

/** `29.09.2026` in Tashkent time. */
export function date(iso: string | null | undefined): string {
  if (!iso) return "—";
  const p = parts(iso);
  return p ? `${p.day}.${p.month}.${p.year}` : "—";
}

/** A calendar day from the API (`2026-09-01`) → `01.09.2026`. */
export function day(ymd: string | null | undefined): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd ?? "");
  return m ? `${m[3]}.${m[2]}.${m[1]}` : "—";
}

/** `2026-09` → `Sentabr 2026`. */
export function monthLabel(ym: string, t: Dictionary): string {
  const m = /^(\d{4})-(\d{2})$/.exec(ym);
  if (!m) return ym;
  return `${t.months[Number(m[2]) - 1] ?? m[2]} ${m[1]}`;
}

/**
 * `<input type="datetime-local">` value (wall-clock Tashkent time) → ISO 8601
 * with the +05:00 offset, or null when empty / invalid.
 */
export function tashkentLocalToIso(value: string | null | undefined): string | null {
  const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/.exec(value ?? "");
  if (!m) return null;
  const iso = `${m[1]}-${m[2]}-${m[3]}T${m[4]}:${m[5]}:00+05:00`;
  return Number.isNaN(Date.parse(iso)) ? null : iso;
}

/** Now as a datetime-local value in Tashkent (form `max`). */
export function tashkentNowLocal(now: Date = new Date()): string {
  const p = parts(now.toISOString())!;
  return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
}
