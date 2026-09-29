import "server-only";
import { cookies } from "next/headers";
import { secureCookies, sessionSecret } from "./config";
import { seal, unseal, type SessionPayload } from "./seal";

export const SESSION_COOKIE = "cp_admin_session";

/** The signed-in Super Admin's session, or null (no, expired or tampered cookie). */
export async function getSession(): Promise<SessionPayload | null> {
  return unseal((await cookies()).get(SESSION_COOKIE)?.value, sessionSecret());
}

/** Cookie attributes: HttpOnly, SameSite=Strict, Secure outside local HTTP (D1). */
export function sessionCookie(payload: SessionPayload) {
  const maxAge = Math.max(0, Math.floor((Date.parse(payload.expiresAt) - Date.now()) / 1000));
  return {
    name: SESSION_COOKIE,
    value: seal(payload, sessionSecret()),
    httpOnly: true,
    secure: secureCookies(),
    sameSite: "strict" as const,
    path: "/",
    maxAge,
  };
}

export function clearedSessionCookie() {
  return { name: SESSION_COOKIE, value: "", httpOnly: true, secure: secureCookies(), sameSite: "strict" as const, path: "/", maxAge: 0 };
}
