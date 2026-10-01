import "server-only";
import { redirect } from "next/navigation";
import { clientAddress } from "./client-address";
import { apiBaseUrl } from "./config";
import { request, type ApiResult, type Query } from "./http";
import { getSession } from "./session";

/**
 * Calls the admin API as the signed-in Super Admin. No session → login;
 * a 401 from the API (expired / revoked token) → /auth/expired, which
 * clears the cookie. Every other outcome is returned for the page to show
 * (the API is the authority: 403 / 404 / 422 … are never guessed here).
 */
export async function api<T>(method: "GET" | "POST" | "PATCH", path: string, options: { body?: unknown; query?: Query; idempotencyKey?: string } = {}): Promise<ApiResult<T>> {
  const session = await getSession();
  if (!session) redirect("/login");
  const result = await request<T>(apiBaseUrl(), method, path, { ...options, token: session.token, forwardedFor: await clientAddress() });
  if (!result.ok && result.status === 401) redirect("/auth/expired");
  return result;
}

export const apiGet = <T>(path: string, query?: Query) => api<T>("GET", path, { query });
