import { rules as r, type Rule } from "./validation";

/**
 * Form schemas mirroring the admin API rules (docs/api/v1/admin-*.md,
 * subscriptions.md). Shared by the forms (before submit) and the Server
 * Actions (before the API call).
 */
export type Schema = Record<string, Rule[]>;

export const PLAN_CODE = /^[A-Z][A-Z0-9_]{1,31}$/;
export const MAX_PLAN_PRICE = 1_000_000_000;
export const MAX_PAYMENT = 1_000_000_000;
export const MAX_MONEY = 1_000_000_000_000;

export const reasonSchema: Schema = { reason: [r.required(), r.length(3, 500)] };

export function planSchema(creating: boolean): Schema {
  return {
    ...(creating ? { code: [r.required(), r.pattern(PLAN_CODE, "code")] } : {}),
    name: [r.required(), r.length(2, 120)],
    description: [r.length(0, 2000)],
    price: [r.required(), r.integer(0, MAX_PLAN_PRICE)],
    billing_interval: [r.required(), r.oneOf(["month", "year"])],
    trial_days: [r.required(), r.integer(0, 365)],
    sort_order: [r.integer(0, 10_000)],
    "features.max_employees": [r.integer(0, 1_000_000)],
  };
}

/** How many companies a district should have before it opens. */
export const districtNormSchema: Schema = { required_factories: [r.required(), r.integer(1, 100)] };

export const paymentSchema: Schema = {
  amount: [r.required(), r.integer(1, MAX_PAYMENT)],
  method: [r.required(), r.oneOf(["cash", "card", "bank_transfer", "online"])],
  reference: [r.length(0, 100)],
  paid_at: [r.pastLocal()],
  notes: [r.length(0, 500)],
};

export const factoryProfileSchema: Schema = {
  legal_name: [r.required(), r.length(2, 255)],
  display_name: [r.required(), r.length(2, 120)],
  phone: [r.required(), r.phone()],
  secondary_phone: [r.phone()],
  email: [r.email(), r.length(0, 255)],
  description: [r.length(0, 2000)],
  address_line: [r.length(0, 255)],
  city: [r.length(0, 80)],
  district: [r.length(0, 80)],
  latitude: [r.pairedWith("longitude"), r.decimal(-90, 90, "latitude")],
  longitude: [r.pairedWith("latitude"), r.decimal(-180, 180, "longitude")],
  minimum_order_amount: [r.integer(0, MAX_MONEY)],
};

export const ownerSchema: Schema = {
  first_name: [r.required(), r.length(1, 60)],
  last_name: [r.required(), r.length(1, 60)],
  phone: [r.required(), r.phone()],
  email: [r.email(), r.length(0, 255)],
};

/** The exact phone or e-mail a customer signs in with (Phase 16b). */
export const customerLookupSchema: Schema = { login: [r.required(), r.length(3, 255)] };

/** Two-factor authentication of the signed-in Super Admin (Phase 16b; docs/api/v1/auth.md). */
export const twoFactorPasswordSchema: Schema = { password: [r.required()] };
export const twoFactorCodeSchema: Schema = { code: [r.required(), r.totp()] };
export const recoveryCodesSchema: Schema = { password: [r.required()], code: [r.required(), r.totp()] };
export const disableTwoFactorSchema: Schema = {
  password: [r.required()],
  code: [r.orElse("recovery_code"), r.totp()],
  recovery_code: [r.length(0, 32)],
};

export const passwordSchema: Schema = {
  password: [r.required(), r.password()],
  password_confirmation: [r.required(), r.sameAs("password")],
};

export const createFactorySchema: Schema = {
  ...factoryProfileSchema,
  "owner.first_name": ownerSchema.first_name,
  "owner.last_name": ownerSchema.last_name,
  "owner.phone": ownerSchema.phone,
  "owner.email": ownerSchema.email,
  "owner.password": passwordSchema.password,
  "owner.password_confirmation": [r.required(), r.sameAs("owner.password")],
  subscription_plan_id: [r.required()],
};
