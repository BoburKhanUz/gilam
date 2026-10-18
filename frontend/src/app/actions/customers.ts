"use server";

import { api } from "@/lib/api";
import { positiveId } from "@/lib/body";
import type { FormState } from "@/lib/errors";
import { getDictionary } from "@/lib/i18n/server";
import { customerLookupSchema, passwordSchema } from "@/lib/schemas";
import type { AdminCustomer } from "@/lib/types";
import { formValues } from "@/lib/validation";
import { echo, failed, invalid, ok } from "./common";

/**
 * Customer support (Phase 16b, Q13): one customer by the exact phone or
 * e-mail they sign in with — sent in the request body of a Server Action,
 * so it never appears in a URL, the browser history or a log.
 */
export async function lookupCustomer(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const bad = await invalid(values, customerLookupSchema);
  if (bad) return bad;
  const { t } = await getDictionary();
  const result = await api<{ customer: AdminCustomer }>("GET", "/admin/customers/lookup", { query: { login: values.login.trim() } });
  if (!result.ok && result.status === 404) return { status: "error", message: t.customers.notFound, values: echo(values), at: Date.now() };
  if (!result.ok) return failed(result, values);
  return { status: "success", message: "", result: { customer: result.data.customer }, at: Date.now() };
}

export async function resetCustomerPassword(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.customer_id);
  const { t } = await getDictionary();
  if (!id) return { status: "error", message: t.errors.notFound, at: Date.now() };
  const bad = await invalid(values, passwordSchema);
  if (bad) return bad;
  const result = await api("POST", `/admin/customers/${id}/reset-password`, { body: { password: values.password, password_confirmation: values.password_confirmation } });
  if (!result.ok) return failed(result, values);
  return ok(t.customers.reset);
}
