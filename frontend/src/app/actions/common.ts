import "server-only";
import { api } from "@/lib/api";
import { failureState, type FormState } from "@/lib/errors";
import type { ApiResult } from "@/lib/http";
import { getDictionary } from "@/lib/i18n/server";
import type { Schema } from "@/lib/schemas";
import { validate, type Values } from "@/lib/validation";

/** Validation failed before any API call (the form's own rules, server side). */
export async function invalid(values: Values, schema: Schema): Promise<FormState | null> {
  const { t } = await getDictionary();
  const errors = validate(values, schema, t);
  if (Object.keys(errors).length === 0) return null;
  return { status: "error", message: t.errors.validation, fieldErrors: errors, values: echo(values), at: Date.now() };
}

/** Values echoed back to a failed form — never passwords. */
export function echo(values: Values): Values {
  return Object.fromEntries(Object.entries(values).filter(([k]) => !k.includes("password")));
}

export async function failed(result: Exclude<ApiResult<unknown>, { ok: true }>, values: Values, codes: Record<string, string> = {}, mapErrors?: (e: Record<string, string[]>) => Record<string, string[]>): Promise<FormState> {
  const { t } = await getDictionary();
  const state = failureState(result, t, codes, echo(values));
  if (state.fieldErrors && mapErrors) state.fieldErrors = mapErrors(state.fieldErrors);
  return state;
}

export async function ok(message: string): Promise<FormState> {
  return { status: "success", message, at: Date.now() };
}

export { api };
