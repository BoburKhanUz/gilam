import { describe, expect, it } from "vitest";
import { factoryProfileBody, idempotencyKeyFrom, paymentBody, planBody, planErrorKeys, planFeatures, positiveId } from "@/lib/body";

function fd(entries: [string, string][]): FormData {
  const f = new FormData();
  for (const [k, v] of entries) f.append(k, v);
  return f;
}

describe("form → API bodies", () => {
  it("plan features come from the catalogue fields (unchecked flag = false, blank limit = unlimited)", () => {
    const form = fd([
      ["feature_flags", "analytics"],
      ["feature_flags", "exports"],
      ["feature_flag.analytics", "1"],
      ["feature_limit.max_employees", ""],
    ]);
    expect(planFeatures(form)).toEqual({ analytics: true, exports: false, max_employees: null });
    expect(planFeatures(fd([["feature_limit.max_employees", "10"]]))).toEqual({ max_employees: 10 });
    expect(planFeatures(fd([["feature_flags", "Bad-Key"]]))).toEqual({});
  });

  it("maps features.* errors back to the form field names", () => {
    const form = fd([["feature_flags", "analytics"]]);
    expect(planErrorKeys({ "features.analytics": ["a"], "features.max_employees": ["b"], name: ["c"] }, form)).toEqual({
      "feature_flag.analytics": ["a"],
      "feature_limit.max_employees": ["b"],
      name: ["c"],
    });
  });

  it("plan body: code only on create, integers parsed", () => {
    const v = { code: " PRO ", name: "Pro", price: "399 000", billing_interval: "month", trial_days: "0", sort_order: "", description: "" };
    expect(planBody(v, fd([]), true)).toEqual({ code: "PRO", name: "Pro", description: null, price: 399000, billing_interval: "month", trial_days: 0, features: {} });
    expect(planBody(v, fd([]), false)).not.toHaveProperty("code");
  });

  it("payment body: optional fields omitted, paid_at in +05:00", () => {
    expect(paymentBody({ amount: "99 000", method: "cash", reference: "", notes: "", paid_at: "" })).toEqual({ amount: 99000, method: "cash" });
    expect(paymentBody({ "p.amount": "1", "p.method": "card", "p.reference": "R1", "p.paid_at": "2026-09-01T09:00", "p.notes": "n" }, "p.")).toEqual({
      amount: 1,
      method: "card",
      reference: "R1",
      paid_at: "2026-09-01T09:00:00+05:00",
      notes: "n",
    });
  });

  it("factory body: blanks become null, checkboxes booleans, coordinates numbers", () => {
    const b = factoryProfileBody({ legal_name: "L", display_name: "D", phone: "+998", email: "", latitude: "41.3", longitude: "69.2", accepts_orders: "1", minimum_order_amount: "" });
    expect(b).toMatchObject({ email: null, latitude: 41.3, longitude: 69.2, accepts_orders: true, accepts_pickup: false, accepts_delivery: false, minimum_order_amount: 0 });
  });

  it("ids must be positive integers", () => {
    expect(positiveId("12")).toBe(12);
    expect(positiveId("0")).toBeNull();
    expect(positiveId("1; drop")).toBeNull();
    expect(positiveId("../1")).toBeNull();
    expect(positiveId(undefined)).toBeNull();
  });

  it("the form's Idempotency-Key is passed on only when the API would accept it (Phase 15)", () => {
    const uuid = "3f2b8c1e-5a4d-4e8b-9c2f-7d1a6b0e4f93";
    expect(idempotencyKeyFrom({ idempotency_key: uuid })).toBe(uuid);
    expect(idempotencyKeyFrom({})).toBeUndefined();
    for (const bad of ["short", "x".repeat(101), "has space 1234567890", "a\nb0123456789abcdef", "ключ-ключ-ключ-ключ"]) {
      expect(idempotencyKeyFrom({ idempotency_key: bad })).toBeUndefined();
    }
  });

  it("an identical resubmission produces an identical body (same fingerprint on the API)", () => {
    const values = { amount: "199000", method: "bank_transfer", reference: "BANK-7", paid_at: "", notes: "", idempotency_key: "3f2b8c1e-5a4d-4e8b-9c2f-7d1a6b0e4f93" };
    expect(JSON.stringify(paymentBody(values))).toBe(JSON.stringify(paymentBody({ ...values })));
    expect(paymentBody(values)).not.toHaveProperty("idempotency_key");
  });
});
