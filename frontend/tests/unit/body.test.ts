import { describe, expect, it } from "vitest";
import { factoryProfileBody, paymentBody, planBody, planErrorKeys, planFeatures, positiveId } from "@/lib/body";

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
});
