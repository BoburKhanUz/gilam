import { describe, expect, it } from "vitest";
import { dictionary } from "@/lib/i18n";
import { createFactorySchema, disableTwoFactorSchema, passwordSchema, paymentSchema, planSchema, reasonSchema, recoveryCodesSchema, twoFactorCodeSchema } from "@/lib/schemas";
import { toInt, validate } from "@/lib/validation";

const t = dictionary("ru");

describe("form rules mirror the API", () => {
  it("plan: code format, ranges, required", () => {
    const ok = { code: "BUSINESS_2", name: "Business", price: "199 000", billing_interval: "month", trial_days: "14", sort_order: "1" };
    expect(validate(ok, planSchema(true), t)).toEqual({});
    const bad = validate({ code: "business", name: "B", price: "-1", billing_interval: "week", trial_days: "366", sort_order: "x", "features.max_employees": "1.5" }, planSchema(true), t);
    expect(Object.keys(bad).sort()).toEqual(["billing_interval", "code", "features.max_employees", "name", "price", "sort_order", "trial_days"]);
    expect(bad.code[0]).toBe(t.validation.code);
    expect(validate({ name: "Pro", price: "0", billing_interval: "year", trial_days: "0" }, planSchema(false), t)).toEqual({});
  });

  it("payment: amount 1…1e9, method enum, paid_at not in the future", () => {
    expect(validate({ amount: "199000", method: "cash" }, paymentSchema, t)).toEqual({});
    const e = validate({ amount: "0", method: "cheque", paid_at: "2999-01-01T10:00" }, paymentSchema, t);
    expect(e.amount[0]).toContain("1");
    expect(e.method[0]).toBe(t.validation.choose);
    expect(e.paid_at[0]).toBe(t.validation.futureDate);
    expect(validate({ amount: "1000000001", method: "card" }, paymentSchema, t).amount).toBeDefined();
  });

  it("factory + owner: phones, email, passwords, coordinates both-or-neither", () => {
    const base = {
      legal_name: "Toza LLC",
      display_name: "Toza",
      phone: "+998 90 123-45-67",
      "owner.first_name": "A",
      "owner.last_name": "B",
      "owner.phone": "998901234567",
      "owner.password": "secret12",
      "owner.password_confirmation": "secret12",
      subscription_plan_id: "1",
    };
    expect(validate(base, createFactorySchema, t)).toEqual({});
    const e = validate({ ...base, phone: "12", email: "x@", latitude: "41.3", "owner.password": "onlyletters", "owner.password_confirmation": "other" }, createFactorySchema, t);
    expect(Object.keys(e).sort()).toEqual(["email", "latitude", "longitude", "owner.password", "owner.password_confirmation", "phone"]);
    expect(e.latitude[0]).toBe(t.validation.coordinates);
    expect(validate({ ...base, latitude: "91", longitude: "69.2" }, createFactorySchema, t).latitude[0]).toBe(t.validation.latitude);
    expect(validate({ ...base, latitude: "41.1234567", longitude: "69.2" }, createFactorySchema, t).latitude).toBeDefined();
  });

  it("reason 3–500 and password rules", () => {
    expect(validate({ reason: "ab" }, reasonSchema, t).reason).toBeDefined();
    expect(validate({ reason: "Unpaid" }, reasonSchema, t)).toEqual({});
    expect(validate({ password: "abc12345", password_confirmation: "abc12345" }, passwordSchema, t)).toEqual({});
    expect(validate({ password: "12345678", password_confirmation: "12345678" }, passwordSchema, t).password).toBeDefined();
    expect(validate({ password: "пароль123", password_confirmation: "пароль123" }, passwordSchema, t)).toEqual({});
  });

  it("Phase 16b: a code is six digits (spaces allowed); turning off needs a code or a recovery code", () => {
    for (const code of ["123456", "123 456", " 123456 "]) expect(validate({ code }, twoFactorCodeSchema, t)).toEqual({});
    for (const code of ["12345", "1234567", "12345a", "", "abcdef"]) expect(validate({ code }, twoFactorCodeSchema, t).code, code).toBeDefined();
    expect(validate({ password: "x", code: "123456" }, recoveryCodesSchema, t)).toEqual({});
    expect(Object.keys(validate({ password: "", code: "" }, recoveryCodesSchema, t)).sort()).toEqual(["code", "password"]);
    expect(validate({ password: "x", code: "", recovery_code: "" }, disableTwoFactorSchema, t).code[0]).toBe(t.security.codeOrRecoveryRequired);
    expect(validate({ password: "x", code: "", recovery_code: "7KQ2M-XH4PD" }, disableTwoFactorSchema, t)).toEqual({});
    expect(validate({ password: "x", code: "123 456", recovery_code: "" }, disableTwoFactorSchema, t)).toEqual({});
    expect(validate({ password: "x", code: "12", recovery_code: "" }, disableTwoFactorSchema, t).code[0]).toBe(t.validation.totp);
  });

  it("toInt accepts grouped digits only", () => {
    expect(toInt("1 200 000")).toBe(1_200_000);
    expect(toInt("1 000")).toBe(1000);
    expect(toInt("1.5")).toBeNull();
    expect(toInt("")).toBeNull();
  });
});
