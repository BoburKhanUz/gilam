import { beforeEach, describe, expect, it, vi } from "vitest";
import { seal } from "@/lib/seal";

const SECRET = "k".repeat(48);
const jar = new Map<string, string>();
vi.mock("next/headers", () => ({
  cookies: async () => ({ get: (name: string) => (jar.has(name) ? { name, value: jar.get(name) } : undefined) }),
  headers: async () => new Headers(),
}));
vi.mock("next/navigation", () => ({
  redirect: (url: string) => {
    throw new Error(`NEXT_REDIRECT ${url}`);
  },
}));

function answer(status: number, body: unknown) {
  vi.stubGlobal("fetch", vi.fn(async () => new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } })));
}

beforeEach(() => {
  process.env.ADMIN_API_BASE_URL = "http://api.test/api/v1";
  process.env.ADMIN_WEB_SESSION_SECRET = SECRET;
  jar.set("cp_admin_session", seal({ token: "9|cp_tok", expiresAt: "2099-01-01T00:00:00Z", user: { id: 1, name: "A", email: null } }, SECRET));
});

describe("api(): the session's calls to the admin API", async () => {
  const { api } = await import("@/lib/api");

  it("Phase 16b: two-factor required but not set up → the security page", async () => {
    answer(403, { success: false, message: "Set up two-factor authentication to continue.", errors: {}, code: "two_factor_setup_required" });
    await expect(api("GET", "/admin/platform/overview")).rejects.toThrow("NEXT_REDIRECT /security");
  });

  it("any other 403 is the page's to show; 401 ends the session", async () => {
    answer(403, { success: false, message: "This action is unauthorized.", errors: {} });
    await expect(api("GET", "/admin/factories")).resolves.toMatchObject({ ok: false, status: 403, code: null });
    answer(401, { success: false, message: "Unauthenticated.", errors: {} });
    await expect(api("GET", "/admin/factories")).rejects.toThrow("NEXT_REDIRECT /auth/expired");
  });
});
