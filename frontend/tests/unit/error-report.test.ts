import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

// Phase 16c: server errors and browser errors to GlitchTip, in Sentry's
// envelope format, without personal data (src/lib/error-report.ts).

const DSN = "http://public-key@glitchtip:8000/12";

type Sent = { url: string; init: RequestInit };
let sent: Sent[] = [];

beforeEach(() => {
  vi.resetModules();
  sent = [];
  vi.stubGlobal(
    "fetch",
    vi.fn(async (url: string, init: RequestInit) => {
      sent.push({ url, init });
      return new Response("{}", { status: 200 });
    }),
  );
  process.env.ADMIN_WEB_ERROR_DSN = DSN;
  process.env.ADMIN_WEB_ENVIRONMENT = "staging";
  process.env.APP_VERSION = "v1.2.3";
});

afterEach(() => {
  vi.unstubAllGlobals();
  vi.useRealTimers();
  delete process.env.ADMIN_WEB_ERROR_DSN;
  delete process.env.ADMIN_WEB_ENVIRONMENT;
  delete process.env.APP_VERSION;
});

const load = () => import("@/lib/error-report");

function envelope(index = 0) {
  const lines = String(sent[index].init.body).trimEnd().split("\n");
  expect(lines).toHaveLength(3);
  return { header: JSON.parse(lines[0]), item: JSON.parse(lines[1]), event: JSON.parse(lines[2]), raw: String(sent[index].init.body) };
}

describe("parseDsn", () => {
  it("reads the envelope endpoint and the public key", async () => {
    const { parseDsn } = await load();
    expect(parseDsn("https://abc123@errors.example.uz/7")).toEqual({ dsn: "https://abc123@errors.example.uz/7", endpoint: "https://errors.example.uz/api/7/envelope/", publicKey: "abc123" });
    expect(parseDsn(DSN)?.endpoint).toBe("http://glitchtip:8000/api/12/envelope/");
    expect(parseDsn("https://k@example.uz/errors/3")?.endpoint).toBe("https://example.uz/errors/api/3/envelope/");
  });

  it.each([undefined, "", "not a url", "https://errors.example.uz/7", "ftp://k@errors.example.uz/7", "https://k@errors.example.uz/x", "https://k@errors.example.uz/"])("refuses %s", async (value) => {
    const { parseDsn } = await load();
    expect(parseDsn(value)).toBeNull();
  });
});

describe("scrubMessage", () => {
  it.each([
    ["No account for aziz.karimov@mail.example.uz.", "No account for [email]."],
    ["Push to +998 (90) 111-22-33 failed", "Push to [number] failed"],
    ["Order 123456 failed with 500", "Order 123456 failed with 500"],
    ["Header was Bearer 12|AbCdEfGhIjKlMnOpQrStUvWxYz0123456789abcd, refused", "Header was Bearer [token], refused"],
    ["Challenge 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08 unknown", "Challenge [token] unknown"],
    ["Key AbCdEfGhIjKlMnOpQrStUvWxYzAbCdEfGh rejected", "Key [token] rejected"],
    ["Column two_factor_recovery_codes_generated_at missing", "Column two_factor_recovery_codes_generated_at missing"],
    ["GET http://nginx/api/v1/admin/customers/lookup?login=%2B998901112233 failed", "GET http://nginx/api/v1/admin/customers/lookup?[query] failed"],
    ["POST https://api.telegram.org/bot123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw/sendMessage", "POST https://api.telegram.org/bot[token]/sendMessage"],
  ])("%s", async (message, expected) => {
    const { scrubMessage } = await load();
    expect(scrubMessage(message)).toBe(expected);
  });

  it("cuts long messages", async () => {
    const { scrubMessage } = await load();
    expect(scrubMessage("ab ".repeat(1000))).toHaveLength(1000);
  });
});

describe("parseStack", () => {
  it("reads V8 and Firefox/Safari frames, oldest call first, without queries", async () => {
    const { parseStack } = await load();
    const v8 = [
      "TypeError: Cannot read properties of undefined (reading 'name')",
      "    at FactoryPage (/app/.next/server/chunks/ssr/page.js:12:34)",
      "    at async Promise.all (index 0)",
      "    at renderToString (/app/node_modules/react-dom/server.js:1:2)",
      "    at node:internal/process/task_queues:95:5",
    ].join("\n");
    expect(parseStack(v8)).toEqual([
      { filename: "node:internal/process/task_queues", lineno: 95, colno: 5, in_app: false },
      { function: "renderToString", filename: "/app/node_modules/react-dom/server.js", lineno: 1, colno: 2, in_app: false },
      { function: "FactoryPage", filename: "/app/.next/server/chunks/ssr/page.js", lineno: 12, colno: 34, in_app: true },
    ]);
    expect(parseStack("render@https://admin.example.uz/_next/static/chunks/app.js?dpl=abc:3:4")).toEqual([
      { function: "render", filename: "https://admin.example.uz/_next/static/chunks/app.js", lineno: 3, colno: 4, in_app: true },
    ]);
    expect(parseStack(undefined)).toEqual([]);
  });

  it("keeps at most 50 frames", async () => {
    const { parseStack } = await load();
    const stack = Array.from({ length: 80 }, (_, i) => `    at f${i} (/app/x.js:${i + 1}:1)`).join("\n");
    expect(parseStack(stack)).toHaveLength(50);
  });
});

describe("buildEvent", () => {
  it("keeps the error, the method and path, the route and the digest — nothing else of the request", async () => {
    const { buildEvent } = await load();
    const cause = new Error("connect ECONNREFUSED 172.30.0.3:80");
    const error = Object.assign(new TypeError("fetch failed for aziz@example.uz", { cause }), { digest: "2914721" });

    const event = buildEvent({ error, kind: "render", method: "GET", path: "/customers?login=%2B998901112233#top", route: "/(admin)/customers" });

    expect(event.event_id).toMatch(/^[0-9a-f]{32}$/);
    expect(event).toMatchObject({
      platform: "node",
      level: "error",
      environment: "staging",
      release: "v1.2.3",
      transaction: "/(admin)/customers",
      tags: { kind: "render", digest: "2914721" },
      request: { method: "GET", url: "/customers" },
      contexts: { runtime: { name: "node" } },
    });
    expect(Object.keys(event.request ?? {})).toEqual(["method", "url"]);
    expect(event.exception.values.map((v) => [v.type, v.value])).toEqual([
      ["Error", "connect ECONNREFUSED [number]:80"],
      ["TypeError", "fetch failed for [email]"],
    ]);
    expect(event.exception.values[1].stacktrace?.frames.length).toBeGreaterThan(0);
    expect(JSON.stringify(event)).not.toMatch(/998901112233|aziz@example\.uz|login=|#top/);
    expect(event).not.toHaveProperty("user");
  });

  it("never serializes a thrown object and scrubs a thrown string", async () => {
    const { buildEvent } = await load();
    expect(buildEvent({ error: { phone: "+998901112233" }, kind: "action" }).exception.values).toEqual([{ type: "Error", value: "A non-error value was thrown." }]);
    expect(buildEvent({ error: "No customer +998901112233", kind: "action" }).exception.values).toEqual([{ type: "Error", value: "No customer [number]" }]);
  });

  it("marks browser errors and leaves the server runtime out", async () => {
    const { buildEvent } = await load();
    delete process.env.APP_VERSION;
    delete process.env.ADMIN_WEB_ENVIRONMENT;
    const event = buildEvent({ error: new Error("Boom"), kind: "client", path: "/plans" });
    expect(event).toMatchObject({ platform: "javascript", environment: "production", tags: { kind: "client" } });
    expect(event).not.toHaveProperty("contexts");
    expect(event).not.toHaveProperty("release");
  });
});

describe("sendErrorReport", () => {
  it("sends nothing without a DSN", async () => {
    delete process.env.ADMIN_WEB_ERROR_DSN;
    const { sendErrorReport } = await load();
    await sendErrorReport({ error: new Error("Boom"), kind: "render" });
    expect(sent).toEqual([]);
  });

  it("posts one envelope with the key, bounded by a timeout", async () => {
    const { sendErrorReport } = await load();
    await sendErrorReport({ error: new Error("Boom"), kind: "route", method: "POST", path: "/auth/login", route: "/auth/login/route" });

    expect(sent).toHaveLength(1);
    expect(sent[0].url).toBe("http://glitchtip:8000/api/12/envelope/");
    expect(sent[0].init.method).toBe("POST");
    const headers = sent[0].init.headers as Record<string, string>;
    expect(headers["Content-Type"]).toBe("application/x-sentry-envelope");
    expect(headers["X-Sentry-Auth"]).toMatch(/^Sentry sentry_version=7, .*sentry_key=public-key$/);
    expect(sent[0].init.signal).toBeInstanceOf(AbortSignal);
    const { header, item, event } = envelope();
    expect(header).toMatchObject({ event_id: event.event_id, dsn: DSN });
    expect(item).toEqual({ type: "event", content_type: "application/json" });
    expect(event).toMatchObject({ tags: { kind: "route" }, request: { method: "POST", url: "/auth/login" }, exception: { values: [{ type: "Error", value: "Boom" }] } });
  });

  it("never throws when GlitchTip is down or slow", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => Promise.reject(new DOMException("The operation timed out.", "TimeoutError"))));
    const { sendErrorReport } = await load();
    await expect(sendErrorReport({ error: new Error("Boom"), kind: "render" })).resolves.toBeUndefined();
  });

  it("sends one rendering error handed over twice once", async () => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date("2026-10-17T10:00:00Z"));
    const { sendErrorReport } = await load();
    const error = Object.assign(new Error("Boom"), { digest: "2914721" });
    await sendErrorReport({ error, kind: "render" });
    await sendErrorReport({ error, kind: "render" });
    await sendErrorReport({ error: Object.assign(new Error("Other"), { digest: "77" }), kind: "render" });
    expect(sent).toHaveLength(2);

    vi.setSystemTime(new Date("2026-10-17T10:00:02Z"));
    await sendErrorReport({ error, kind: "render" });
    expect(sent).toHaveLength(3);
  });

  it("sends at most 30 reports a minute", async () => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date("2026-10-17T10:00:00Z"));
    const { sendErrorReport } = await load();
    for (let i = 0; i < 35; i++) await sendErrorReport({ error: new Error(`Boom ${i}`), kind: "render" });
    expect(sent).toHaveLength(30);

    vi.setSystemTime(new Date("2026-10-17T10:01:00Z"));
    await sendErrorReport({ error: new Error("Later"), kind: "render" });
    expect(sent).toHaveLength(31);
  });
});

describe("onRequestError (src/instrumentation.ts)", () => {
  it("reports server errors with the method, path and route, never the headers", async () => {
    const sendErrorReport = vi.fn(async () => {});
    vi.doMock("@/lib/error-report", () => ({ sendErrorReport }));
    vi.stubEnv("NEXT_RUNTIME", "nodejs");
    const { onRequestError } = await import("@/instrumentation");
    const error = new Error("Boom");

    await onRequestError(error, { path: "/factories/7?tab=x", method: "GET", headers: { cookie: "cp_admin_session=secret" } }, {
      routerKind: "App Router",
      routePath: "/(admin)/factories/[id]",
      routeType: "render",
      renderSource: "react-server-components",
      revalidateReason: undefined,
    });

    expect(sendErrorReport).toHaveBeenCalledWith({ error, kind: "render", method: "GET", path: "/factories/7?tab=x", route: "/(admin)/factories/[id]" });
    expect(JSON.stringify(sendErrorReport.mock.calls)).not.toContain("cp_admin_session");
    vi.unstubAllEnvs();
  });
});
