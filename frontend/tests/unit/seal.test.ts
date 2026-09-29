import { describe, expect, it } from "vitest";
import { seal, unseal, type SessionPayload } from "@/lib/seal";

const secret = "s".repeat(40);
const payload: SessionPayload = { token: "12|cp_secret", expiresAt: "2099-01-01T00:00:00+00:00", user: { id: 1, name: "Admin", email: "a@b.c" } };

describe("session sealing (D1)", () => {
  it("round-trips and never contains the token in clear", () => {
    const sealed = seal(payload, secret);
    expect(sealed).not.toContain("cp_secret");
    expect(unseal(sealed, secret)).toEqual(payload);
  });

  it("uses a fresh IV every time", () => {
    expect(seal(payload, secret)).not.toBe(seal(payload, secret));
  });

  it("rejects a tampered value, another key, garbage and nothing", () => {
    const sealed = seal(payload, secret);
    const bytes = Buffer.from(sealed, "base64url");
    bytes[15] ^= 1;
    expect(unseal(bytes.toString("base64url"), secret)).toBeNull();
    expect(unseal(sealed, "x".repeat(40))).toBeNull();
    expect(unseal("not-a-cookie", secret)).toBeNull();
    expect(unseal(sealed.slice(0, 20), secret)).toBeNull();
    expect(unseal(undefined, secret)).toBeNull();
  });

  it("rejects an expired session", () => {
    const sealed = seal({ ...payload, expiresAt: "2026-01-01T00:00:00Z" }, secret);
    expect(unseal(sealed, secret, new Date("2026-01-01T00:00:01Z"))).toBeNull();
    expect(unseal(sealed, secret, new Date("2025-12-31T23:59:59Z"))).not.toBeNull();
  });
});
