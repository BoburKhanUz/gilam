import "server-only";

/**
 * Server-only configuration. Read lazily so `next build` never needs the
 * secrets; a missing value fails the first request loudly instead.
 */
export function apiBaseUrl(): string {
  const url = process.env.ADMIN_API_BASE_URL;
  if (!url) throw new Error("ADMIN_API_BASE_URL is not set");
  return url.replace(/\/+$/, "");
}

export function sessionSecret(): string {
  const secret = process.env.ADMIN_WEB_SESSION_SECRET ?? "";
  if (secret.length < 32) throw new Error("ADMIN_WEB_SESSION_SECRET must be at least 32 characters");
  return secret;
}

export function secureCookies(): boolean {
  const flag = process.env.ADMIN_WEB_SECURE_COOKIES;
  if (flag === "false") return false;
  if (flag === "true") return true;
  return process.env.NODE_ENV === "production";
}
