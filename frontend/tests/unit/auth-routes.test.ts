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
