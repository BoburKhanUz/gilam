import type { ApiFailure } from "./http";
import { fmt, type Dictionary } from "./i18n";

export type Described = { message: string; detail: string | null };

/**
 * Maps an API failure to a localized message (401, 403, 404, 409, 422,
 * 429, 5xx, network). A business-rule `code` the caller knows wins; the
 * server's own text is kept as detail (the API is English-only).
 */
export function describeFailure(f: ApiFailure, t: Dictionary, codes: Record<string, string> = {}): Described {
  const detail = f.message || null;
  if (f.code && codes[f.code]) return { message: codes[f.code], detail: null };
  switch (true) {
    case f.status === 0:
      return { message: t.errors.network, detail: null };
    case f.status === 401:
      return { message: t.errors.unauthorized, detail: null };
    case f.status === 403:
      return { message: t.errors.forbidden, detail };
    case f.status === 404:
      return { message: t.errors.notFound, detail: null };
    case f.status === 409:
      return { message: t.errors.conflict, detail };
    case f.status === 422:
      return Object.keys(f.errors).length > 0 ? { message: t.errors.validation, detail: null } : { message: t.errors.rule, detail };
    case f.status === 429:
      return { message: f.retryAfter ? fmt(t.errors.rateLimitedSeconds, { seconds: f.retryAfter }) : t.errors.rateLimited, detail: null };
    // Phase 15 (QF6): a dependency (Redis) is down; the API says when to retry.
    case f.status === 503:
      return { message: f.retryAfter ? fmt(t.errors.unavailableSeconds, { seconds: f.retryAfter }) : t.errors.unavailable, detail: null };
    case f.status >= 500:
      return { message: t.errors.server, detail: null };
    default:
      return { message: t.errors.unknown, detail };
  }
}

/** State returned by every mutation Server Action (useActionState). */
export type FormState = {
  status: "idle" | "error" | "success";
  message?: string;
  detail?: string | null;
  fieldErrors?: Record<string, string[]>;
  /** Submitted values echoed back so a failed form keeps its input. */
  values?: Record<string, string>;
  /** Changes on every result so dialogs can react to a new outcome. */
  at?: number;
  /** What a successful lookup found (Phase 16b: the customer). */
  result?: Record<string, unknown>;
};

export const IDLE: FormState = { status: "idle" };

export function failureState(f: ApiFailure, t: Dictionary, codes: Record<string, string> = {}, values?: Record<string, string>): FormState {
  const d = describeFailure(f, t, codes);
  return { status: "error", message: d.message, detail: d.detail, fieldErrors: f.status === 422 ? f.errors : undefined, values, at: Date.now() };
}
