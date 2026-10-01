import { describe, expect, it } from "vitest";
import { describeFailure, failureState } from "@/lib/errors";
import type { ApiFailure } from "@/lib/http";
import { dictionary } from "@/lib/i18n";

const t = dictionary("uz");
const f = (status: number, extra: Partial<ApiFailure> = {}): ApiFailure => ({ ok: false, status, message: "Server text", errors: {}, code: null, retryAfter: null, ...extra });

describe("error mapping (401, 403, 404, 409, 422, 429, 500, 503, network)", () => {
  it.each([
    [0, t.errors.network],
    [401, t.errors.unauthorized],
    [403, t.errors.forbidden],
    [404, t.errors.notFound],
    [409, t.errors.conflict],
    [422, t.errors.rule],
    [429, t.errors.rateLimited],
    [500, t.errors.server],
    [502, t.errors.server],
    [503, t.errors.unavailable],
    [418, t.errors.unknown],
  ])("status %i", (status, message) => {
    expect(describeFailure(f(status), t).message).toBe(message);
  });

  it("validation vs business rule, known codes and Retry-After", () => {
    expect(describeFailure(f(422, { errors: { a: ["x"] } }), t)).toEqual({ message: t.errors.validation, detail: null });
    expect(describeFailure(f(422), t).detail).toBe("Server text");
    expect(describeFailure(f(422, { code: "no_subscription" }), t, t.subscription.codes).message).toBe(t.subscription.codes.no_subscription);
    expect(describeFailure(f(422, { code: "unknown_code" }), t, t.subscription.codes).message).toBe(t.errors.rule);
    expect(describeFailure(f(429, { retryAfter: 30 }), t).message).toContain("30");
    expect(describeFailure(f(503, { retryAfter: 30, code: "service_unavailable" }), t).message).toBe(t.errors.unavailableSeconds.replace("{seconds}", "30"));
  });

  it("form state carries field errors only for 422 and echoes values", () => {
    const s = failureState(f(422, { errors: { name: ["bad"] } }), t, {}, { name: "x" });
    expect(s).toMatchObject({ status: "error", fieldErrors: { name: ["bad"] }, values: { name: "x" } });
    expect(failureState(f(500), t).fieldErrors).toBeUndefined();
  });
});
