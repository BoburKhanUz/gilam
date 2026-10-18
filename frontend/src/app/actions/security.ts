"use server";

import { api } from "@/lib/api";
import type { FormState } from "@/lib/errors";
import { getDictionary } from "@/lib/i18n/server";
import { qrMatrix } from "@/lib/qr";
import { disableTwoFactorSchema, recoveryCodesSchema, twoFactorCodeSchema, twoFactorPasswordSchema } from "@/lib/schemas";
import { formValues, type Values } from "@/lib/validation";
import { failed, invalid, ok } from "./common";

/**
 * The signed-in Super Admin's two-factor authentication (Phase 16b, Q10;
 * docs/api/v1/auth.md). The API checks every password and code; its
 * refusals are shown in the dialog's words (wrong password, wrong code).
 */
const digits = (code: string | undefined) => (code ?? "").replace(/[\s-]/g, "");

async function refused(result: Parameters<typeof failed>[0], values: Values): Promise<FormState> {
  const { t } = await getDictionary();
  const words: Record<string, string> = { password: t.security.wrongPassword, code: t.security.wrongCode, recovery_code: t.security.wrongRecoveryCode };
  return failed(result, values, t.security.codes, (errors) => Object.fromEntries(Object.keys(errors).map((field) => [field, [words[field] ?? errors[field][0]]])));
}

/** Step 1: a new key, as a QR code drawn here and as text to type in. */
export async function startTwoFactorSetup(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const bad = await invalid(values, twoFactorPasswordSchema);
  if (bad) return bad;
  const result = await api<{ setup: { secret: string; otpauth_url: string } }>("POST", "/auth/two-factor", { body: { password: values.password } });
  if (!result.ok) return refused(result, values);
  const { secret, otpauth_url } = result.data.setup;
  return { status: "success", message: "", result: { secret, qr: qrMatrix(otpauth_url) }, at: Date.now() };
}

/** Step 2: the first code turns it on; the recovery codes come back once. */
export async function confirmTwoFactor(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const bad = await invalid(values, twoFactorCodeSchema);
  if (bad) return bad;
  const result = await api<{ recovery_codes: string[] }>("POST", "/auth/two-factor/confirm", { body: { code: digits(values.code) } });
  if (!result.ok) return refused(result, values);
  const { t } = await getDictionary();
  return { status: "success", message: t.security.enabled, result: { recoveryCodes: result.data.recovery_codes }, at: Date.now() };
}

export async function regenerateRecoveryCodes(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const bad = await invalid(values, recoveryCodesSchema);
  if (bad) return bad;
  const result = await api<{ recovery_codes: string[] }>("POST", "/auth/two-factor/recovery-codes", { body: { password: values.password, code: digits(values.code) } });
  if (!result.ok) return refused(result, values);
  const { t } = await getDictionary();
  return { status: "success", message: t.security.regenerated, result: { recoveryCodes: result.data.recovery_codes }, at: Date.now() };
}

export async function disableTwoFactor(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const bad = await invalid(values, disableTwoFactorSchema);
  if (bad) return bad;
  const code = digits(values.code);
  const proof = code ? { code } : { recovery_code: (values.recovery_code ?? "").trim() };
  const result = await api("POST", "/auth/two-factor/disable", { body: { password: values.password, ...proof } });
  if (!result.ok) return refused(result, values);
  const { t } = await getDictionary();
  return ok(t.security.disabled);
}
