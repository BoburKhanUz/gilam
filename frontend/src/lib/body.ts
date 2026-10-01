import { blankToNull, toInt, type Values } from "./validation";
import { tashkentLocalToIso } from "./format";

/**
 * Form values → API request bodies. Pure (unit tested). Field names equal
 * the API's (dotted for nested objects) so its 422 errors map 1:1.
 */
export function positiveId(value: string | undefined): number | null {
  return /^[1-9]\d{0,18}$/.test(value ?? "") ? Number(value) : null;
}

export function paymentBody(v: Values, prefix = "") {
  const at = tashkentLocalToIso(v[`${prefix}paid_at`]);
  return {
    amount: toInt(v[`${prefix}amount`]),
    method: v[`${prefix}method`],
    ...(blankToNull(v[`${prefix}reference`]) ? { reference: blankToNull(v[`${prefix}reference`]) } : {}),
    ...(at ? { paid_at: at } : {}),
    ...(blankToNull(v[`${prefix}notes`]) ? { notes: blankToNull(v[`${prefix}notes`]) } : {}),
  };
}

const PROFILE_TEXT = ["legal_name", "display_name", "phone", "secondary_phone", "email", "description", "address_line", "city", "district"] as const;

export function factoryProfileBody(v: Values) {
  const body: Record<string, unknown> = {};
  for (const key of PROFILE_TEXT) body[key] = blankToNull(v[key]);
  body.latitude = blankToNull(v.latitude) === null ? null : Number(v.latitude);
  body.longitude = blankToNull(v.longitude) === null ? null : Number(v.longitude);
  body.accepts_orders = v.accepts_orders === "1";
  body.accepts_pickup = v.accepts_pickup === "1";
  body.accepts_delivery = v.accepts_delivery === "1";
  body.minimum_order_amount = toInt(v.minimum_order_amount) ?? 0;
  return body;
}

export function ownerBody(v: Values, prefix = "") {
  return {
    first_name: blankToNull(v[`${prefix}first_name`]),
    last_name: blankToNull(v[`${prefix}last_name`]),
    phone: blankToNull(v[`${prefix}phone`]),
    email: blankToNull(v[`${prefix}email`]),
  };
}

/**
 * Plan features from the catalogue-driven form: `feature_flags` lists the
 * flag keys shown (an unchecked box sends nothing), `feature_flag.<key>`
 * = "1" when on, `feature_limit.<key>` = integer or blank (unlimited).
 */
export function planFeatures(formData: FormData): Record<string, boolean | number | null> {
  const features: Record<string, boolean | number | null> = {};
  for (const key of formData.getAll("feature_flags")) {
    if (typeof key === "string" && /^[a-z_]+$/.test(key)) features[key] = formData.get(`feature_flag.${key}`) === "1";
  }
  formData.forEach((value, name) => {
    const m = /^feature_limit\.([a-z_]+)$/.exec(name);
    if (m && typeof value === "string") features[m[1]] = value.trim() === "" ? null : toInt(value);
  });
  return features;
}

/** API error keys `features.<key>` → the form's field names. */
export function planErrorKeys(errors: Record<string, string[]>, formData: FormData): Record<string, string[]> {
  const flags = new Set(formData.getAll("feature_flags").map(String));
  const out: Record<string, string[]> = {};
  for (const [key, messages] of Object.entries(errors)) {
    const m = /^features\.([a-z_]+)$/.exec(key);
    out[m ? (flags.has(m[1]) ? `feature_flag.${m[1]}` : `feature_limit.${m[1]}`) : key] = messages;
  }
  return out;
}

export function planBody(v: Values, formData: FormData, creating: boolean) {
  return {
    ...(creating ? { code: v.code?.trim() } : {}),
    name: v.name?.trim(),
    description: blankToNull(v.description),
    price: toInt(v.price),
    billing_interval: v.billing_interval,
    trial_days: toInt(v.trial_days),
    ...(toInt(v.sort_order) !== null ? { sort_order: toInt(v.sort_order) } : {}),
    features: planFeatures(formData),
  };
}

/**
 * The form's Idempotency-Key (Phase 15, QF2): created when the dialog
 * opens and resent unchanged on every retry from it. Anything that is not
 * a key the API accepts is ignored (the write then simply is not deduplicated).
 */
export function idempotencyKeyFrom(v: Values): string | undefined {
  const key = v.idempotency_key;
  return typeof key === "string" && /^[A-Za-z0-9_-]{16,100}$/.test(key) ? key : undefined;
}
