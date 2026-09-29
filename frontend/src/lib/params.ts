export type SearchParams = Promise<Record<string, string | string[] | undefined>>;

/** First value of a query parameter, trimmed; "" when absent. */
export function param(params: Record<string, string | string[] | undefined>, key: string): string {
  const v = params[key];
  return (Array.isArray(v) ? (v[0] ?? "") : (v ?? "")).trim();
}

const PERIODS = ["today", "week", "month", "quarter", "year", "custom"] as const;
const YMD = /^\d{4}-\d{2}-\d{2}$/;

/** The report-period query the API understands (it resolves and validates it). */
export function periodQuery(params: Record<string, string | string[] | undefined>) {
  const period = param(params, "period");
  if (!(PERIODS as readonly string[]).includes(period)) return {};
  if (period === "custom") {
    return { period, from: YMD.test(param(params, "from")) ? param(params, "from") : undefined, to: YMD.test(param(params, "to")) ? param(params, "to") : undefined };
  }
  return { period, date: YMD.test(param(params, "date")) ? param(params, "date") : undefined };
}

export function pageParam(params: Record<string, string | string[] | undefined>): number | undefined {
  const p = Number(param(params, "page"));
  return Number.isInteger(p) && p > 1 ? p : undefined;
}
