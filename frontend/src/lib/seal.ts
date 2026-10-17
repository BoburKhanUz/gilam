import { createCipheriv, createDecipheriv, createHash, randomBytes } from "node:crypto";

/**
 * AES-256-GCM sealing of the session payload (decision D1). The cookie
 * value is base64url(iv ‖ ciphertext ‖ tag); any tampering, a different key
 * or a truncated value fails authentication and yields null.
 */
export type SessionPayload = {
  /** Sanctum bearer token — never leaves the Next.js server. */
  token: string;
  /** Token expiry (ISO 8601), as returned by the API. */
  expiresAt: string;
  user: { id: number; name: string; email: string | null };
};

/**
 * Phase 16b: the second step of a sign-in with two-factor authentication,
 * between the password and the code (5 minutes).
 */
export type ChallengePayload = {
  /** The API's two-factor challenge — never leaves the Next.js server. */
  challenge: string;
  /** When it ends (ISO 8601), as returned by the API. */
  expiresAt: string;
};

const IV_BYTES = 12;
const TAG_BYTES = 16;

/** Each kind of cookie has its own key: one can never be passed off as the other. */
const SESSION = "super-admin-session/v1";
const CHALLENGE = "super-admin-two-factor/v1";

function key(secret: string, purpose: string): Buffer {
  return createHash("sha256").update(`carpet-platform/${purpose}:${secret}`).digest();
}

function sealWith(purpose: string, payload: unknown, secret: string): string {
  const iv = randomBytes(IV_BYTES);
  const cipher = createCipheriv("aes-256-gcm", key(secret, purpose), iv);
  const body = Buffer.concat([cipher.update(JSON.stringify(payload), "utf8"), cipher.final()]);
  return Buffer.concat([iv, body, cipher.getAuthTag()]).toString("base64url");
}

/** The payload, or null for a missing, tampered, foreign or expired value. */
function unsealWith<T extends { expiresAt: string }>(purpose: string, value: string | undefined, secret: string, now: Date, valid: (payload: T) => boolean): T | null {
  if (!value) return null;
  try {
    const raw = Buffer.from(value, "base64url");
    if (raw.length <= IV_BYTES + TAG_BYTES) return null;
    const decipher = createDecipheriv("aes-256-gcm", key(secret, purpose), raw.subarray(0, IV_BYTES));
    decipher.setAuthTag(raw.subarray(raw.length - TAG_BYTES));
    const json = Buffer.concat([decipher.update(raw.subarray(IV_BYTES, raw.length - TAG_BYTES)), decipher.final()]).toString("utf8");
    const payload = JSON.parse(json) as T;
    if (!payload || !valid(payload)) return null;
    if (Number.isNaN(Date.parse(payload.expiresAt)) || Date.parse(payload.expiresAt) <= now.getTime()) return null;
    return payload;
  } catch {
    return null;
  }
}

export function seal(payload: SessionPayload, secret: string): string {
  return sealWith(SESSION, payload, secret);
}

export function unseal(value: string | undefined, secret: string, now: Date = new Date()): SessionPayload | null {
  return unsealWith<SessionPayload>(SESSION, value, secret, now, (p) => typeof p.token === "string" && p.token !== "");
}

export function sealChallenge(payload: ChallengePayload, secret: string): string {
  return sealWith(CHALLENGE, payload, secret);
}

export function unsealChallenge(value: string | undefined, secret: string, now: Date = new Date()): ChallengePayload | null {
  return unsealWith<ChallengePayload>(CHALLENGE, value, secret, now, (p) => typeof p.challenge === "string" && p.challenge !== "");
}
