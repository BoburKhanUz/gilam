import "server-only";

/**
 * Error reports to GlitchTip (Phase 16c, decision Q7;
 * docs/architecture/PHASE_16C_COMPLETION.md §1.3): a Sentry-format event
 * posted to the project's envelope endpoint, without an SDK. Off without
 * ADMIN_WEB_ERROR_DSN (read at runtime).
 *
 * A report carries the error's type, scrubbed message and stack frames, the
 * request's method and path, the route and Next.js's digest — never
 * headers, cookies, the query, form values or who is signed in. Sending
 * never throws, gives up after two seconds and stops at 30 reports a
 * minute per server process. Next.js hands one rendering error over twice
 * (Server Components, then server rendering): the same digest within two
 * seconds is sent once.
 */

const TIMEOUT_MS = 2000;
const MAX_MESSAGE_LENGTH = 1000;
const MAX_FRAMES = 50;
const MAX_CAUSES = 3;
const REPORTS_PER_MINUTE = 30;
const SAME_DIGEST_MS = 2000;

export type ReportKind = "render" | "route" | "action" | "proxy" | "client";

export type ErrorReport = {
  error: unknown;
  kind: ReportKind;
  method?: string;
  /** The request's path; a query is removed. */
  path?: string;
  /** The route's file path, e.g. /(admin)/factories/[id]. */
  route?: string;
};

type Dsn = { dsn: string; endpoint: string; publicKey: string };

/** http(s)://<public key>@<host>[:port][/prefix]/<project id>, or null. */
export function parseDsn(value: string | undefined): Dsn | null {
  if (!value) return null;
  let url: URL;
  try {
    url = new URL(value);
  } catch {
    return null;
  }
  if ((url.protocol !== "http:" && url.protocol !== "https:") || !url.username) return null;
  const segments = url.pathname.split("/").filter(Boolean);
  const project = segments.pop();
  if (!project || !/^\d+$/.test(project)) return null;
  const prefix = segments.map((s) => `/${s}`).join("");
  return { dsn: value, endpoint: `${url.protocol}//${url.host}${prefix}/api/${project}/envelope/`, publicKey: decodeURIComponent(url.username) };
}

// The same rules as the API's ErrorReportScrubber (backend).
const RULES: [RegExp, string][] = [
  [/\bBearer\s+[^\s,;"']+/gi, "Bearer [token]"],
  [/(https?:\/\/[^\s?#"'<>]+)[?#][^\s"'<>]*/gi, "$1?[query]"],
  [/(api\.telegram\.org\/bot)[^/\s]+/gi, "$1[token]"],
  [/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi, "[email]"],
  // Tokens, keys and hashes: long runs with a digit or both cases.
  [/(?<![\w-])(?=[\w-]*\d)[\w-]{32,}(?![\w-])/g, "[token]"],
  [/(?<![\w-])(?=[\w-]*[A-Z])(?=[\w-]*[a-z])[\w-]{32,}(?![\w-])/g, "[token]"],
  // Phone numbers and any other run of seven or more digits.
  [/\+?\d(?:[\s().-]*\d){6,}/g, "[number]"],
];

/** A message without personal data or secrets. */
export function scrubMessage(message: string): string {
  return RULES.reduce((text, [pattern, replacement]) => text.replace(pattern, replacement), message).slice(0, MAX_MESSAGE_LENGTH);
}

const withoutQuery = (path: string) => path.replace(/[?#][\s\S]*$/, "");

type Frame = { function?: string; filename: string; lineno: number; colno: number; in_app: boolean };
type ExceptionValue = { type: string; value: string; stacktrace?: { frames: Frame[] } };

/** Stack lines (V8 "at fn (file:1:2)", Firefox/Safari "fn@file:1:2") as frames, oldest call first. */
export function parseStack(stack: string | undefined): Frame[] {
  const frames: Frame[] = [];
  for (const line of (stack ?? "").split("\n")) {
    const match = /^\s*at (?:(.+?) \()?(.+?):(\d+):(\d+)\)?\s*$/.exec(line) ?? /^\s*([^@\s]*)@(.+?):(\d+):(\d+)\s*$/.exec(line);
    if (!match) continue;
    const [, fn, file, lineno, colno] = match;
    const filename = withoutQuery(file);
    frames.push({
      ...(fn ? { function: fn } : {}),
      filename,
      lineno: Number(lineno),
      colno: Number(colno),
      in_app: !filename.includes("node_modules") && !filename.startsWith("node:"),
    });
    if (frames.length === MAX_FRAMES) break;
  }
  return frames.reverse();
}

/** The error and its causes, innermost first (Sentry's order); values are scrubbed. */
function exceptionValues(error: unknown): ExceptionValue[] {
  const chain: unknown[] = [];
  for (let current = error; current !== undefined && current !== null && chain.length <= MAX_CAUSES; ) {
    chain.push(current);
    current = current instanceof Error ? current.cause : undefined;
  }
  return chain.reverse().map((item) => {
    if (!(item instanceof Error)) {
      // Never serialized: an object could carry anything.
      return { type: "Error", value: typeof item === "string" ? scrubMessage(item) : "A non-error value was thrown." };
    }
    const frames = parseStack(item.stack);
    return { type: item.name || "Error", value: scrubMessage(item.message), ...(frames.length ? { stacktrace: { frames } } : {}) };
  });
}

export function buildEvent(report: ErrorReport, now: Date = new Date()) {
  const digest = digestOf(report.error);
  const release = process.env.APP_VERSION;
  return {
    event_id: crypto.randomUUID().replaceAll("-", ""),
    timestamp: now.getTime() / 1000,
    platform: report.kind === "client" ? "javascript" : "node",
    level: "error",
    environment: process.env.ADMIN_WEB_ENVIRONMENT || "production",
    ...(release ? { release } : {}),
    ...(report.route ? { transaction: report.route } : {}),
    tags: { kind: report.kind, ...(digest ? { digest } : {}) },
    ...(report.path ? { request: { method: report.method ?? "GET", url: withoutQuery(report.path) } } : {}),
    exception: { values: exceptionValues(report.error) },
    ...(report.kind === "client" ? {} : { contexts: { runtime: { name: "node", version: process.version } } }),
    sdk: { name: "carpet-platform.admin-web", version: "1.0.0" },
  };
}

let budget = { start: 0, count: 0 };
const recentDigests = new Map<string, number>();

function digestOf(error: unknown): string | undefined {
  return error instanceof Error && "digest" in error ? String(error.digest) : undefined;
}

function withinLimit(report: ErrorReport, now: number): boolean {
  const digest = digestOf(report.error);
  if (digest !== undefined) {
    for (const [seen, at] of recentDigests) if (now - at >= SAME_DIGEST_MS) recentDigests.delete(seen);
    if (recentDigests.has(digest)) return false;
    recentDigests.set(digest, now);
  }
  if (now - budget.start >= 60_000) budget = { start: now, count: 0 };
  budget.count += 1;
  return budget.count <= REPORTS_PER_MINUTE;
}

/** Sends the report if a DSN is set; never throws. */
export async function sendErrorReport(report: ErrorReport): Promise<void> {
  const dsn = parseDsn(process.env.ADMIN_WEB_ERROR_DSN);
  if (!dsn || !withinLimit(report, Date.now())) return;
  try {
    const event = buildEvent(report);
    const envelope = [
      JSON.stringify({ event_id: event.event_id, sent_at: new Date().toISOString(), dsn: dsn.dsn }),
      JSON.stringify({ type: "event", content_type: "application/json" }),
      JSON.stringify(event),
    ].join("\n");
    const response = await fetch(dsn.endpoint, {
      method: "POST",
      headers: {
        "Content-Type": "application/x-sentry-envelope",
        "X-Sentry-Auth": `Sentry sentry_version=7, sentry_client=carpet-platform.admin-web/1.0.0, sentry_key=${dsn.publicKey}`,
      },
      body: `${envelope}\n`,
      cache: "no-store",
      signal: AbortSignal.timeout(TIMEOUT_MS),
    });
    await response.body?.cancel();
  } catch {
    // GlitchTip down or slow: the error is in the server log already.
  }
}
