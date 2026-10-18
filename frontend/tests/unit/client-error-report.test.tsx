// @vitest-environment jsdom
import { render, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { I18nProvider } from "@/components/I18nProvider";
import { dictionary } from "@/lib/i18n";

// Phase 16c: a rendering error in the browser reaches GlitchTip through a
// Server Action — only for a signed-in Super Admin; server errors (with a
// digest) were reported on the server.

const session = vi.hoisted(() => ({ current: null as null | { token: string } }));
const sendErrorReport = vi.hoisted(() => vi.fn(async () => {}));
vi.mock("@/lib/session", () => ({ getSession: async () => session.current }));
vi.mock("@/lib/error-report", () => ({ sendErrorReport }));
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn() }) }));

beforeEach(() => {
  session.current = null;
  sendErrorReport.mockClear();
});

describe("reportClientError", async () => {
  const { reportClientError } = await import("@/app/actions/errors");

  it("sends nothing without a session", async () => {
    await reportClientError({ name: "TypeError", message: "Boom", stack: "", path: "/plans" });
    expect(sendErrorReport).not.toHaveBeenCalled();
  });

  it("reports the browser's error, bounded, with a path only", async () => {
    session.current = { token: "t" };
    await reportClientError({ name: "TypeError", message: "x".repeat(5000), stack: "    at render (https://admin.example.uz/_next/static/chunks/app.js:3:4)", path: "/factories/7" });

    expect(sendErrorReport).toHaveBeenCalledTimes(1);
    const [report] = sendErrorReport.mock.calls[0] as unknown as [{ error: Error; kind: string; method: string; path?: string }];
    expect(report).toMatchObject({ kind: "client", method: "GET", path: "/factories/7" });
    expect(report.error.name).toBe("TypeError");
    expect(report.error.message).toHaveLength(1000);
    expect(report.error.stack).toContain("app.js:3:4");
  });

  it("ignores values that are not strings and paths that are not paths", async () => {
    session.current = { token: "t" };
    await reportClientError({ name: { evil: true }, message: 42, stack: ["x"], path: "https://elsewhere.example/x" });

    const [report] = sendErrorReport.mock.calls[0] as unknown as [{ error: Error; path?: string }];
    expect(report.error.name).toBe("Error");
    expect(report.error.message).toBe("");
    expect(report.path).toBeUndefined();
  });
});

describe("the (admin) error boundary", async () => {
  const reportClientError = vi.fn(async () => {});
  vi.doMock("@/app/actions/errors", () => ({ reportClientError }));
  const { default: AdminError } = await import("@/app/(admin)/error");
  const t = dictionary("uz");
  const show = (error: Error & { digest?: string }) => render(<I18nProvider locale="uz" t={t}><AdminError error={error} /></I18nProvider>);

  it("reports an error from the browser", async () => {
    reportClientError.mockClear();
    const error = new TypeError("Cannot read properties of undefined");
    const view = show(error);

    await waitFor(() => expect(reportClientError).toHaveBeenCalledTimes(1));
    expect(reportClientError).toHaveBeenCalledWith({ name: "TypeError", message: "Cannot read properties of undefined", stack: error.stack, path: window.location.pathname });
    expect(view.getByTestId("render-error").textContent).toContain(t.errors.server);
  });

  it("leaves a server error (digest) to the server's report", async () => {
    reportClientError.mockClear();
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {});
    show(Object.assign(new Error("An error occurred in the Server Components render."), { digest: "2914721" }));

    await waitFor(() => expect(warn).toHaveBeenCalledWith("render error", "2914721"));
    expect(reportClientError).not.toHaveBeenCalled();
  });
});
