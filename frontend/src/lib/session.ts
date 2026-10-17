import "server-only";
import { cookies } from "next/headers";
import { secureCookies, sessionSecret } from "./config";
import { seal, sealChallenge, unseal, unsealChallenge, type ChallengePayload, type SessionPayload } from "./seal";

export const SESSION_COOKIE = "cp_admin_session";

/** Phase 16b: the sign-in waiting for its two-factor code. */
export const CHALLENGE_COOKIE = "cp_admin_two_factor";

/** The signed-in Super Admin's session, or null (no, expired or tampered cookie). */
export async function getSession(): Promise<SessionPayload | null> {
  return unseal((await cookies()).get(SESSION_COOKIE)?.value, sessionSecret());
}

/** The sign-in waiting for its two-factor code, or null. */
export async function getPendingChallenge(): Promise<ChallengePayload | null> {
  return unsealChallenge((await cookies()).get(CHALLENGE_COOKIE)?.value, sessionSecret());
}

function secondsUntil(expiresAt: string): number {
  return Math.max(0, Math.floor((Date.parse(expiresAt) - Date.now()) / 1000));
}

/** Cookie attributes: HttpOnly, SameSite=Strict, Secure outside local HTTP (D1). */
export function sessionCookie(payload: SessionPayload) {
  return {
    name: SESSION_COOKIE,
    value: seal(payload, sessionSecret()),
    httpOnly: true,
    secure: secureCookies(),
    sameSite: "strict" as const,
    path: "/",
    maxAge: secondsUntil(payload.expiresAt),
  };
}

export function clearedSessionCookie() {
  return { name: SESSION_COOKIE, value: "", httpOnly: true, secure: secureCookies(), sameSite: "strict" as const, path: "/", maxAge: 0 };
}

/** The same attributes as the session; it lives as long as the challenge (5 minutes). */
export function challengeCookie(payload: ChallengePayload) {
  return {
    name: CHALLENGE_COOKIE,
    value: sealChallenge(payload, sessionSecret()),
    httpOnly: true,
    secure: secureCookies(),
    sameSite: "strict" as const,
    path: "/",
    maxAge: secondsUntil(payload.expiresAt),
  };
}

export function clearedChallengeCookie() {
  return { name: CHALLENGE_COOKIE, value: "", httpOnly: true, secure: secureCookies(), sameSite: "strict" as const, path: "/", maxAge: 0 };
}
