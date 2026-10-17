import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { NextRequest } from "next/server";
import { unseal } from "@/lib/seal";

const SECRET = "k".repeat(48);
const jar = new Map<string, string>();
vi.mock("next/headers", () => ({ cookies: async () => ({ get: (name: string) => (jar.has(name) ? { name, value: jar.get(name) } : undefined) }) }));

type Call = { url: string; method: string; auth?: string; body?: unknown };
let calls: Call[] = [];

function api(routes: Record<string, (c: Call) => [number, unknown, Record<string, string>?]>) {
  vi.stubGlobal(
    "fetch",
    vi.fn(async (url: string, init: RequestInit) => {
      const headers = init.headers as Record<string, string>;
      const call: Call = { url, method: init.method ?? "GET", auth: headers.Authorization, body: init.body ? JSON.parse(String(init.body)) : undefined };
      calls.push(call);
      const key = `${call.method} ${url.replace("http://api.test/api/v1", "")}`;
      const [status, body, extra] = routes[key]?.(call) ?? [404, { success: false, message: "Resource not found." }];
      return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json", ...extra } });
    }),
  );
}

const loginOk = (role: string): Record<string, (c: Call) => [number, unknown]> => ({
  "POST /auth/login": () => [200, { success: true, data: { user: { id: 7, name: "U", email: "u@x", role }, token: { access_token: "9|cp_tok", expires_at: "2099-01-01T08:00:00+00:00" } } }],
  "GET /auth/me": () => [200, { success: true, data: { user: { id: 7, name: "U", email: "u@x", role } } }],
  "POST /auth/logout": () => [200, { success: true, data: {} }],
});

function post(path: string, fields: Record<string, string>, headers: Record<string, string> = { origin: "http://localhost:3000", "x-cp-fetch": "1" }) {
  const body = new URLSearchParams(fields);
  return new NextRequest(`http://localhost:3000${path}`, { method: "POST", body, headers: { host: "localhost:3000", "content-type": "application/x-www-form-urlencoded", ...headers } });
}

beforeEach(() => {
  process.env.ADMIN_API_BASE_URL = "http://api.test/api/v1";
  process.env.ADMIN_WEB_SESSION_SECRET = SECRET;
  calls = [];
  jar.clear();
});
afterEach(() => vi.unstubAllGlobals());

describe("POST /auth/login", async () => {
  const { POST } = await import("@/app/auth/login/route");

  it("creates a sealed HttpOnly SameSite=Strict session for a super admin", async () => {
    api(loginOk("super_admin"));
    const res = await POST(post("/auth/login", { login: "admin@x", password: "pw", next: "/plans" }));
    expect(res.status).toBe(200);
    expect(await res.json()).toEqual({ ok: true, next: "/plans" });
    const cookie = res.headers.get("set-cookie")!;
    expect(cookie).toMatch(/cp_admin_session=/);
    expect(cookie).toMatch(/HttpOnly/i);
    expect(cookie).toMatch(/SameSite=strict/i);
    expect(cookie).not.toContain("cp_tok");
    const value = /cp_admin_session=([^;]+)/.exec(cookie)![1];
    expect(unseal(value, SECRET)?.token).toBe("9|cp_tok");
    expect(calls[0].body).toMatchObject({ device_name: "super-admin-web" });
    expect(calls[1]).toMatchObject({ url: "http://api.test/api/v1/auth/me", auth: "Bearer 9|cp_tok" });
  });

  it.each(["factory_owner", "employee", "customer"])("refuses %s and revokes the token it was just issued", async (role) => {
    api(loginOk(role));
    const res = await POST(post("/auth/login", { login: "x", password: "pw" }));
    expect(res.status).toBe(403);
    expect(await res.json()).toMatchObject({ error: "notAdmin" });
    expect(res.headers.get("set-cookie")).toBeNull();
    expect(calls.at(-1)).toMatchObject({ method: "POST", url: "http://api.test/api/v1/auth/logout", auth: "Bearer 9|cp_tok" });
  });

  it("maps API failures: 401 invalid, 403 suspended, 429 with seconds, unreachable", async () => {
    api({ "POST /auth/login": () => [401, { success: false, message: "Invalid credentials." }] });
    expect(await (await POST(post("/auth/login", { login: "x", password: "y" }))).json()).toMatchObject({ error: "invalid" });
    api({ "POST /auth/login": () => [403, { success: false, message: "Your account is suspended." }] });
    expect(await (await POST(post("/auth/login", { login: "x", password: "y" }))).json()).toMatchObject({ error: "suspended" });
    api({ "POST /auth/login": () => [429, { success: false, message: "Too many" }, { "Retry-After": "55" }] });
    expect(await (await POST(post("/auth/login", { login: "x", password: "y" }))).json()).toMatchObject({ error: "tooMany", seconds: 55 });
    vi.stubGlobal("fetch", vi.fn(async () => Promise.reject(new TypeError("down"))));
    expect(await (await POST(post("/auth/login", { login: "x", password: "y" }))).json()).toMatchObject({ error: "network" });
  });

  it("refuses a cross-site post and empty fields without calling the API", async () => {
    api(loginOk("super_admin"));
    const cross = await POST(post("/auth/login", { login: "x", password: "y" }, { origin: "http://evil.example", "x-cp-fetch": "1" }));
    expect(cross.status).toBe(403);
    const empty = await POST(post("/auth/login", { login: " ", password: "" }));
    expect(await empty.json()).toMatchObject({ error: "required" });
    expect(calls).toHaveLength(0);
  });

  it("without JavaScript: 303 redirects, never to another site", async () => {
    api(loginOk("super_admin"));
    const ok = await POST(post("/auth/login", { login: "x", password: "y", next: "//evil.example" }, { origin: "http://localhost:3000" }));
    expect(ok.status).toBe(303);
    expect(ok.headers.get("location")).toBe("/");
    api({ "POST /auth/login": () => [401, { success: false }] });
    const bad = await POST(post("/auth/login", { login: "x", password: "y", next: "/plans" }, { origin: "http://localhost:3000" }));
    expect(bad.headers.get("location")).toBe("/login?error=invalid&next=%2Fplans");
  });
});

describe("POST /auth/logout and GET /auth/expired", async () => {
  const { POST } = await import("@/app/auth/logout/route");
  const { GET } = await import("@/app/auth/expired/route");
  const { seal } = await import("@/lib/seal");

  it("revokes the API token and clears the cookie", async () => {
    api(loginOk("super_admin"));
    jar.set("cp_admin_session", seal({ token: "9|cp_tok", expiresAt: "2099-01-01T00:00:00Z", user: { id: 1, name: "A", email: null } }, SECRET));
    const res = await POST(post("/auth/logout", {}, { origin: "http://localhost:3000" }));
    expect(res.status).toBe(303);
    expect(res.headers.get("location")).toBe("/login?loggedOut=1");
    expect(res.headers.get("set-cookie")).toMatch(/cp_admin_session=;.*Max-Age=0/i);
    expect(calls).toEqual([expect.objectContaining({ url: "http://api.test/api/v1/auth/logout", auth: "Bearer 9|cp_tok" })]);
  });

  it("refuses a cross-site logout", async () => {
    api({});
    const res = await POST(post("/auth/logout", {}, { origin: "http://evil.example" }));
    expect(res.status).toBe(403);
  });

  it("expired: clears the cookie unless the request is cross-site", async () => {
    const same = await GET(new NextRequest("http://localhost:3000/auth/expired", { headers: { "sec-fetch-site": "same-origin" } }));
    expect(same.headers.get("location")).toBe("/login?expired=1");
    expect(same.headers.get("set-cookie")).toMatch(/Max-Age=0/i);
    const cross = await GET(new NextRequest("http://localhost:3000/auth/expired", { headers: { "sec-fetch-site": "cross-site" } }));
    expect(cross.headers.get("set-cookie")).toBeNull();
  });
});

describe("Phase 16b: two-factor sign-in", async () => {
  const login = (await import("@/app/auth/login/route")).POST;
  const twoFactor = (await import("@/app/auth/two-factor/route")).POST;
  const { sealChallenge, unsealChallenge } = await import("@/lib/seal");
  const CHALLENGE = "c".repeat(64);
  const pendingCookie = (expiresAt = "2099-01-01T00:05:00+00:00") => `cp_admin_two_factor=${sealChallenge({ challenge: CHALLENGE, expiresAt }, SECRET)}`;
  const challenged: Record<string, (c: Call) => [number, unknown]> = {
    "POST /auth/login": () => [202, { success: true, message: "Enter the code from your authenticator app.", data: { two_factor: { challenge: CHALLENGE, expires_at: new Date(Date.now() + 300_000).toISOString() } } }],
  };
  const signedIn = (role = "super_admin"): Record<string, (c: Call) => [number, unknown, Record<string, string>?]> => ({
    "POST /auth/two-factor/challenge": () => [200, { success: true, data: { user: { id: 7, name: "U", email: "u@x", role }, token: { access_token: "9|cp_tok", expires_at: "2099-01-01T08:00:00+00:00" } } }],
    "GET /auth/me": () => [200, { success: true, data: { user: { id: 7, name: "U", email: "u@x", role } } }],
    "POST /auth/logout": () => [200, { success: true, data: {} }],
  });
  const withCookie = (fields: Record<string, string>, cookie = pendingCookie(), extra: Record<string, string> = { "x-cp-fetch": "1" }) =>
    post("/auth/two-factor", fields, { origin: "http://localhost:3000", cookie, ...extra });
  const cookieValue = (res: Response, name: string) => new RegExp(`${name}=([^;]*)`).exec(res.headers.get("set-cookie") ?? "")?.[1];

  it("the password alone gives no session: the challenge waits in a sealed HttpOnly cookie", async () => {
    api(challenged);
    const res = await login(post("/auth/login", { login: "admin@x", password: "pw", next: "/plans" }));
    expect(res.status).toBe(200);
    expect(await res.json()).toEqual({ twoFactor: true, next: "/plans" });
    const cookie = res.headers.get("set-cookie")!;
    expect(cookie).not.toMatch(/cp_admin_session=/);
    expect(cookie).toMatch(/cp_admin_two_factor=/);
    expect(cookie).toMatch(/HttpOnly/i);
    expect(cookie).toMatch(/SameSite=strict/i);
    expect(Number(/Max-Age=(\d+)/i.exec(cookie)![1])).toBeLessThanOrEqual(300);
    expect(cookie).not.toContain(CHALLENGE);
    expect(unsealChallenge(cookieValue(res, "cp_admin_two_factor"), SECRET)?.challenge).toBe(CHALLENGE);
    expect(calls.map((c) => c.url)).toEqual(["http://api.test/api/v1/auth/login"]);
  });

  it("without JavaScript the login page is shown again, now asking for the code", async () => {
    api(challenged);
    const res = await login(post("/auth/login", { login: "admin@x", password: "pw", next: "/plans" }, { origin: "http://localhost:3000" }));
    expect(res.status).toBe(303);
    expect(res.headers.get("location")).toBe("/login?next=%2Fplans");
  });

  it("the code completes the sign-in: session for a Super Admin, challenge cookie cleared", async () => {
    api(signedIn());
    const res = await twoFactor(withCookie({ code: "123 456", next: "/plans" }));
    expect(res.status).toBe(200);
    expect(await res.json()).toEqual({ ok: true, next: "/plans" });
    expect(calls[0]).toMatchObject({ url: "http://api.test/api/v1/auth/two-factor/challenge", body: { challenge: CHALLENGE, code: "123456" } });
    expect(calls[0].auth).toBeUndefined();
    expect(calls[1]).toMatchObject({ url: "http://api.test/api/v1/auth/me", auth: "Bearer 9|cp_tok" });
    expect(unseal(cookieValue(res, "cp_admin_session"), SECRET)?.token).toBe("9|cp_tok");
    expect(res.headers.get("set-cookie")).toMatch(/cp_admin_two_factor=;.*Max-Age=0/i);
  });

  it("a recovery code is sent instead of the code", async () => {
    api(signedIn());
    await twoFactor(withCookie({ recovery_code: " 7kq2m-xh4pd " }));
    expect(calls[0].body).toEqual({ challenge: CHALLENGE, recovery_code: "7kq2m-xh4pd" });
  });

  it("a non-admin account is refused and its new token revoked", async () => {
    api(signedIn("factory_owner"));
    const res = await twoFactor(withCookie({ code: "123456" }));
    expect(res.status).toBe(403);
    expect(await res.json()).toMatchObject({ error: "notAdmin" });
    expect(cookieValue(res, "cp_admin_session")).toBeUndefined();
    expect(calls.at(-1)).toMatchObject({ url: "http://api.test/api/v1/auth/logout", auth: "Bearer 9|cp_tok" });
  });

  it("a wrong code keeps the challenge for another try", async () => {
    api({ "POST /auth/two-factor/challenge": () => [422, { success: false, message: "The code is not valid.", errors: { code: ["The code is not valid."] } }] });
    const wrong = await twoFactor(withCookie({ code: "000000" }));
    expect(wrong.status).toBe(422);
    expect(await wrong.json()).toMatchObject({ error: "invalidCode" });
    expect(wrong.headers.get("set-cookie")).toBeNull();
    const recovery = await twoFactor(withCookie({ recovery_code: "AAAAA-AAAAA" }));
    expect(await recovery.json()).toMatchObject({ error: "invalidRecoveryCode" });
  });

  it("an expired or used-up challenge sends back to the password and clears the cookie", async () => {
    api({ "POST /auth/two-factor/challenge": () => [401, { success: false, message: "The sign-in has expired; sign in again.", code: "two_factor_challenge_invalid" }] });
    const res = await twoFactor(withCookie({ code: "123456" }));
    expect(res.status).toBe(401);
    expect(await res.json()).toMatchObject({ error: "expired" });
    expect(res.headers.get("set-cookie")).toMatch(/cp_admin_two_factor=;.*Max-Age=0/i);

    calls = [];
    const gone = await twoFactor(withCookie({ code: "123456" }, pendingCookie("2020-01-01T00:00:00Z")));
    expect(await gone.json()).toMatchObject({ error: "expired" });
    const none = await twoFactor(withCookie({ code: "123456" }, ""));
    expect(none.status).toBe(401);
    expect(calls).toHaveLength(0);
  });

  it("the lock: 429 with the wait time", async () => {
    api({ "POST /auth/two-factor/challenge": () => [429, { success: false, message: "Too many requests." }, { "Retry-After": "840" }] });
    expect(await (await twoFactor(withCookie({ code: "123456" }))).json()).toMatchObject({ error: "tooMany", seconds: 840 });
  });

  it("refuses a cross-site post and an empty code without calling the API; start over drops the challenge", async () => {
    api(signedIn());
    const cross = await twoFactor(withCookie({ code: "123456" }, pendingCookie(), { origin: "http://evil.example", "x-cp-fetch": "1" }));
    expect(cross.status).toBe(403);
    const empty = await twoFactor(withCookie({ code: " ", recovery_code: "" }));
    expect(await empty.json()).toMatchObject({ error: "codeRequired" });
    const cancel = await twoFactor(withCookie({ cancel: "1" }));
    expect(await cancel.json()).toMatchObject({ restart: true });
    expect(cancel.headers.get("set-cookie")).toMatch(/cp_admin_two_factor=;.*Max-Age=0/i);
    expect(calls).toHaveLength(0);
  });

  it("without JavaScript: errors go back to the login page, success to next", async () => {
    api({ "POST /auth/two-factor/challenge": () => [422, { success: false, errors: { code: ["x"] } }] });
    const bad = await twoFactor(withCookie({ code: "000000", next: "/plans" }, pendingCookie(), {}));
    expect(bad.status).toBe(303);
    expect(bad.headers.get("location")).toBe("/login?error=invalidCode&next=%2Fplans");
    api(signedIn());
    const ok = await twoFactor(withCookie({ code: "123456", next: "/plans" }, pendingCookie(), {}));
    expect(ok.headers.get("location")).toBe("/plans");
  });
});
