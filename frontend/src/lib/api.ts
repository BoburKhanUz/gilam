import "server-only";
import { redirect } from "next/navigation";
import { clientAddress } from "./client-address";
import { apiBaseUrl } from "./config";
import { request, type ApiResult, type Query } from "./http";
import { getSession } from "./session";

export const TWO_FACTOR_SETUP_REQUIRED = "two_factor_setup_required";

/**
 * Calls the admin API as the signed-in Super Admin. No session → login;
 * a 401 from the API (expired / revoked token) → /auth/expired, which
 * clears the cookie; Phase 16b: a 403 `two_factor_setup_required` (the
 * server requires two-factor authentication) → the security page. Every
 * other outcome is returned for the page to show (the API is the
 * authority: 403 / 404 / 422 … are never guessed here).
 */
export async function api<T>(method: "GET" | "POST" | "PATCH", path: string, options: { body?: unknown; query?: Query; idempotencyKey?: string } = {}): Promise<ApiResult<T>> {
  const session = await getSession();
  if (!session) redirect("/login");
  const result = await request<T>(apiBaseUrl(), method, path, { ...options, token: session.token, forwardedFor: await clientAddress() });
  if (!result.ok && result.status === 401) redirect("/auth/expired");
  if (!result.ok && result.status === 403 && result.code === TWO_FACTOR_SETUP_REQUIRED) redirect("/security");
  return result;
}

export const apiGet = <T>(path: string, query?: Query) => api<T>("GET", path, { query });
