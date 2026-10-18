import { describe, expect, it } from "vitest";
import { NextRequest } from "next/server";
import { contentSecurityPolicy, proxy } from "@/proxy";

describe("proxy: CSP nonce and login redirect", () => {
  it("production CSP: nonce scripts and styles, no unsafe-inline / eval, no framing", () => {
    const csp = contentSecurityPolicy("abc", false);
    expect(csp).toContain("script-src 'self' 'nonce-abc' 'strict-dynamic'");
    expect(csp).toContain("style-src 'self' 'nonce-abc'");
    expect(csp).toContain("frame-ancestors 'none'");
    expect(csp).toContain("form-action 'self'");
    expect(csp).not.toContain("unsafe-inline");
    expect(csp).not.toContain("unsafe-eval");
  });

  it("redirects a page request without a session cookie to /login with next", () => {
    const res = proxy(new NextRequest("http://localhost:3000/factories/3?tab=x"));
    expect(res.status).toBe(303);
    expect(res.headers.get("location")).toBe("http://localhost:3000/login?next=%2Ffactories%2F3%3Ftab%3Dx");
  });

  it("lets public paths and sessions through with a fresh nonce each time", () => {
    const login = proxy(new NextRequest("http://localhost:3000/login"));
    expect(login.status).toBe(200);
    // Phase 16b: the second step of a sign-in has no session yet.
    expect(proxy(new NextRequest("http://localhost:3000/auth/two-factor", { method: "POST" })).status).toBe(200);
    expect(proxy(new NextRequest("http://localhost:3000/security")).status).toBe(303);
    const a = proxy(new NextRequest("http://localhost:3000/", { headers: { cookie: "cp_admin_session=x" } }));
    const b = proxy(new NextRequest("http://localhost:3000/", { headers: { cookie: "cp_admin_session=x" } }));
    expect(a.status).toBe(200);
    expect(a.headers.get("content-security-policy")).toMatch(/nonce-/);
    expect(a.headers.get("content-security-policy")).not.toBe(b.headers.get("content-security-policy"));
    expect(a.headers.get("cache-control")).toBe("no-store");
  });
});
