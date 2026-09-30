import { afterEach, describe, expect, it, vi } from "vitest";
import { NextRequest } from "next/server";
import { request } from "@/lib/http";
import { forwardableAddress, trustIncomingForwardedFor } from "@/lib/forwarded";
import { proxy } from "@/proxy";

/** Phase 14, D5: the browser's address reaches the API, a forged one never does. */
describe("forwarded client address", () => {
  afterEach(() => vi.unstubAllEnvs());

  it("accepts IPv4 / IPv6 addresses and short proxy chains only", () => {
    expect(forwardableAddress("203.0.113.7")).toBe("203.0.113.7");
    expect(forwardableAddress(" ::ffff:203.0.113.7 ")).toBe("::ffff:203.0.113.7");
    expect(forwardableAddress("198.51.100.1, 203.0.113.7")).toBe("198.51.100.1, 203.0.113.7");
    for (const bad of [null, undefined, "", "evil.example", "1.2.3.4\r\nX-Injected: 1", "1.2.3.4; drop", "1.1.1.1, ".repeat(20) + "1.1.1.1"]) {
      expect(forwardableAddress(bad as string | null | undefined)).toBeNull();
    }
  });

  it("trusts an incoming X-Forwarded-For only when explicitly configured", () => {
    expect(trustIncomingForwardedFor({})).toBe(false);
    expect(trustIncomingForwardedFor({ ADMIN_WEB_TRUST_FORWARDED_FOR: "1" })).toBe(false);
    expect(trustIncomingForwardedFor({ ADMIN_WEB_TRUST_FORWARDED_FOR: "true" })).toBe(true);
  });

  it("the proxy drops a browser-supplied X-Forwarded-For by default", () => {
    const res = proxy(new NextRequest("http://localhost:3000/", { headers: { cookie: "cp_admin_session=x", "x-forwarded-for": "6.6.6.6" } }));
    const overridden = (res.headers.get("x-middleware-override-headers") ?? "").split(",");
    expect(overridden).not.toContain("x-forwarded-for");
    expect(res.headers.get("x-middleware-request-x-forwarded-for")).toBeNull();
  });

  it("keeps the chain behind a trusted proxy", () => {
    vi.stubEnv("ADMIN_WEB_TRUST_FORWARDED_FOR", "true");
    const res = proxy(new NextRequest("http://localhost:3000/", { headers: { cookie: "cp_admin_session=x", "x-forwarded-for": "203.0.113.7" } }));
    expect(res.headers.get("x-middleware-request-x-forwarded-for")).toBe("203.0.113.7");
  });

  it("the transport sends X-Forwarded-For only when given", async () => {
    const fetchImpl = vi.fn(async () => new Response(JSON.stringify({ success: true, message: "OK", data: {} }), { status: 200 }));
    await request("http://api", "POST", "/auth/login", { body: {}, fetchImpl, forwardedFor: "203.0.113.7" });
    await request("http://api", "GET", "/auth/me", { token: "t", fetchImpl });
    const headers = (i: number) => (fetchImpl.mock.calls[i] as unknown as [string, RequestInit])[1].headers as Record<string, string>;
    expect(headers(0)["X-Forwarded-For"]).toBe("203.0.113.7");
    expect(headers(1)["X-Forwarded-For"]).toBeUndefined();
  });
});
