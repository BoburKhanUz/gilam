import { describe, expect, it, vi } from "vitest";
import { request, withQuery } from "@/lib/http";

const reply = (status: number, body: unknown, headers: Record<string, string> = {}) =>
  vi.fn(async () => new Response(typeof body === "string" ? body : JSON.stringify(body), { status, headers: { "Content-Type": "application/json", ...headers } }));

describe("API transport", () => {
  it("drops empty query values", () => {
    expect(withQuery("/a", { x: "1", y: "", z: null, w: undefined, n: 0 })).toBe("/a?x=1&n=0");
    expect(withQuery("/a?p=1", { q: "b c" })).toBe("/a?p=1&q=b+c");
  });

  it("sends the bearer token and JSON body, reads data and pagination", async () => {
    const fetchImpl = reply(200, { success: true, message: "OK", data: { items: [1] }, meta: { pagination: { current_page: 2, per_page: 20, total: 21, last_page: 2 } } });
    const r = await request<{ items: number[] }>("http://api", "POST", "/x", { token: "t", body: { a: 1 }, fetchImpl });
    expect(r).toMatchObject({ ok: true, status: 200, data: { items: [1] }, pagination: { total: 21 } });
    const [url, init] = fetchImpl.mock.calls[0] as unknown as [string, RequestInit];
    expect(url).toBe("http://api/x");
    expect((init.headers as Record<string, string>).Authorization).toBe("Bearer t");
    expect(init.body).toBe('{"a":1}');
    expect(init.cache).toBe("no-store");
  });

  it("maps validation errors, business codes and Retry-After", async () => {
    const v = await request("http://api", "POST", "/x", { fetchImpl: reply(422, { success: false, message: "The given data was invalid.", errors: { name: ["required"] } }) });
    expect(v).toMatchObject({ ok: false, status: 422, errors: { name: ["required"] }, code: null });
    const c = await request("http://api", "POST", "/x", { fetchImpl: reply(422, { success: false, message: "Needs payment", errors: {}, code: "subscription_payment_required" }) });
    expect(c).toMatchObject({ ok: false, code: "subscription_payment_required", message: "Needs payment" });
    const l = await request("http://api", "GET", "/x", { fetchImpl: reply(429, { success: false, message: "Too many" }, { "Retry-After": "42" }) });
    expect(l).toMatchObject({ ok: false, status: 429, retryAfter: 42 });
  });

  it("reports an unreachable API as status 0 and survives non-JSON bodies", async () => {
    const down = await request("http://api", "GET", "/x", { fetchImpl: vi.fn(async () => Promise.reject(new TypeError("fetch failed"))) });
    expect(down).toMatchObject({ ok: false, status: 0 });
    const html = await request("http://api", "GET", "/x", { fetchImpl: reply(502, "<html>bad gateway</html>") });
    expect(html).toMatchObject({ ok: false, status: 502, message: "" });
  });
});
