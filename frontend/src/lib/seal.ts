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

const IV_BYTES = 12;
const TAG_BYTES = 16;

function key(secret: string): Buffer {
  return createHash("sha256").update(`carpet-platform/super-admin-session/v1:${secret}`).digest();
}

export function seal(payload: SessionPayload, secret: string): string {
  const iv = randomBytes(IV_BYTES);
  const cipher = createCipheriv("aes-256-gcm", key(secret), iv);
  const body = Buffer.concat([cipher.update(JSON.stringify(payload), "utf8"), cipher.final()]);
  return Buffer.concat([iv, body, cipher.getAuthTag()]).toString("base64url");
}

export function unseal(value: string | undefined, secret: string, now: Date = new Date()): SessionPayload | null {
  if (!value) return null;
  try {
    const raw = Buffer.from(value, "base64url");
    if (raw.length <= IV_BYTES + TAG_BYTES) return null;
    const decipher = createDecipheriv("aes-256-gcm", key(secret), raw.subarray(0, IV_BYTES));
    decipher.setAuthTag(raw.subarray(raw.length - TAG_BYTES));
    const json = Buffer.concat([decipher.update(raw.subarray(IV_BYTES, raw.length - TAG_BYTES)), decipher.final()]).toString("utf8");
    const payload = JSON.parse(json) as SessionPayload;
    if (typeof payload?.token !== "string" || !payload.token) return null;
    if (Number.isNaN(Date.parse(payload.expiresAt)) || Date.parse(payload.expiresAt) <= now.getTime()) return null;
    return payload;
  } catch {
    return null;
  }
}
