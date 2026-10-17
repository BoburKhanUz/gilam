import { tashkentLocalToIso } from "./format";
import { fmt, type Dictionary } from "./i18n";

/**
 * Field rules mirroring the admin API's validation (docs/api/v1/*.md).
 * Used by the forms before submit and again by the Server Actions; the
 * API stays the authority and its 422 errors are shown as well.
 */
export type Errors = Record<string, string[]>;
export type Values = Record<string, string>;

export type Rule = (value: string, values: Values, t: Dictionary) => string | null;

export const rules = {
  required: (): Rule => (v, _, t) => (v.trim() === "" ? t.validation.required : null),
  length: (min: number, max: number): Rule => (v, _, t) => {
    if (v.trim() === "") return null;
    if (v.trim().length < min) return fmt(t.validation.minLength, { min });
    if (v.length > max) return fmt(t.validation.maxLength, { max });
    return null;
  },
  integer: (min: number, max: number): Rule => (v, _, t) => {
    if (v.trim() === "") return null;
    const clean = v.replace(/[\s ]/g, "");
    if (!/^-?\d+$/.test(clean)) return t.validation.integer;
    const n = Number(clean);
    return n < min || n > max ? fmt(t.validation.range, { min, max }) : null;
  },
  email: (): Rule => (v, _, t) => (v.trim() === "" || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.trim()) ? null : t.validation.email),
  phone: (): Rule => (v, _, t) => {
    if (v.trim() === "") return null;
    const digits = v.replace(/[\s()\-.]/g, "");
    return /^(\+|00)?[1-9]\d{7,14}$/.test(digits) ? null : t.validation.phone;
  },
  pattern: (re: RegExp, key: keyof Dictionary["validation"]): Rule => (v, _, t) => (v.trim() === "" || re.test(v.trim()) ? null : t.validation[key]),
  password: (): Rule => (v, _, t) => (v === "" || (v.length >= 8 && v.length <= 72 && /\p{L}/u.test(v) && /\d/.test(v)) ? null : t.validation.password),
  sameAs: (other: string): Rule => (v, values, t) => (v === (values[other] ?? "") ? null : t.validation.passwordMismatch),
  decimal: (min: number, max: number, key: "latitude" | "longitude"): Rule => (v, _, t) => {
    if (v.trim() === "") return null;
    if (!/^-?\d+(\.\d{1,6})?$/.test(v.trim())) return t.validation[key];
    const n = Number(v);
    return n < min || n > max ? t.validation[key] : null;
  },
  pairedWith: (other: string): Rule => (v, values, t) => ((v.trim() === "") !== ((values[other] ?? "").trim() === "") ? t.validation.coordinates : null),
  /** datetime-local in Tashkent time, not in the future (blank = now). */
  pastLocal: (): Rule => (v, _, t) => {
    if (v.trim() === "") return null;
    const iso = tashkentLocalToIso(v);
    if (!iso) return t.validation.date;
    return Date.parse(iso) > Date.now() + 60_000 ? t.validation.futureDate : null;
  },
  oneOf: (choices: readonly string[]): Rule => (v, _, t) => (v === "" || choices.includes(v) ? null : t.validation.choose),
  /** A code from an authenticator app (Phase 16b): six digits, spaces allowed ("123 456"). */
  totp: (): Rule => (v, _, t) => (v.trim() === "" || /^\d{6}$/.test(v.replace(/[\s-]/g, "")) ? null : t.validation.totp),
  /** This field or `other` (a code or a recovery code). */
  orElse: (other: string): Rule => (v, values, t) => (v.trim() === "" && (values[other] ?? "").trim() === "" ? t.security.codeOrRecoveryRequired : null),
};

export function validate(values: Values, schema: Record<string, Rule[]>, t: Dictionary): Errors {
  const errors: Errors = {};
  for (const [field, fieldRules] of Object.entries(schema)) {
    for (const rule of fieldRules) {
      const error = rule(values[field] ?? "", values, t);
      if (error) {
        errors[field] = [error];
        break;
      }
    }
  }
  return errors;
}

/** FormData → trimmed string values (files and `$ACTION_` keys dropped). */
export function formValues(formData: FormData): Values {
  const out: Values = {};
  formData.forEach((value, key) => {
    if (typeof value === "string" && !key.startsWith("$ACTION")) out[key] = value;
  });
  return out;
}

/** "1 200 000" → 1200000; empty → null. */
export function toInt(value: string | undefined): number | null {
  const clean = (value ?? "").replace(/[\s ]/g, "");
  return /^-?\d+$/.test(clean) ? Number(clean) : null;
}

export const blankToNull = (value: string | undefined): string | null => {
  const v = (value ?? "").trim();
  return v === "" ? null : v;
};
