"use server";

import { refresh } from "next/cache";
import { api } from "@/lib/api";
import { idempotencyKeyFrom, paymentBody, positiveId } from "@/lib/body";
import type { FormState } from "@/lib/errors";
import { getDictionary } from "@/lib/i18n/server";
import { paymentSchema, type Schema } from "@/lib/schemas";
import { formValues, rules } from "@/lib/validation";
import { failed, invalid, ok } from "./common";

const prefixed = (schema: Schema, prefix: string): Schema => Object.fromEntries(Object.entries(schema).map(([k, v]) => [prefix + k, v]));

export async function assignPlan(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const { t } = await getDictionary();
  const factoryId = positiveId(values.factory_id);
  if (!factoryId) return { status: "error", message: t.errors.notFound, at: Date.now() };
  const withPayment = values.include_payment === "1";
  const bad = await invalid(values, { plan_id: [rules.required()], ...(withPayment ? prefixed(paymentSchema, "payment.") : {}) });
  if (bad) return bad;
  const result = await api("POST", `/admin/factories/${factoryId}/subscription`, {
    body: { plan_id: positiveId(values.plan_id), ...(withPayment ? { payment: paymentBody(values, "payment.") } : {}) },
  });
  if (!result.ok) return failed(result, values, t.subscription.codes);
  refresh();
  return ok(t.subscription.assigned);
}

export async function recordPayment(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const { t } = await getDictionary();
  const factoryId = positiveId(values.factory_id);
  if (!factoryId) return { status: "error", message: t.errors.notFound, at: Date.now() };
  const bad = await invalid(values, paymentSchema);
  if (bad) return bad;
  const result = await api("POST", `/admin/factories/${factoryId}/subscription/payments`, {
    body: paymentBody(values),
    idempotencyKey: idempotencyKeyFrom(values),
  });
  if (!result.ok) {
    const state = await failed(result, values, t.subscription.codes);
    // No answer from the API: the payment may be recorded; resubmitting this form is safe (same key).
    return result.status === 0 ? { ...state, message: t.subscription.retrySafe } : state;
  }
  refresh();
  return ok(t.subscription.recorded);
}

export async function cancelSubscription(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const { t } = await getDictionary();
  const factoryId = positiveId(values.factory_id);
  if (!factoryId) return { status: "error", message: t.errors.notFound, at: Date.now() };
  const result = await api("POST", `/admin/factories/${factoryId}/subscription/cancel`, { body: { immediately: values.immediately === "1" } });
  if (!result.ok) return failed(result, values, t.subscription.codes);
  refresh();
  return ok(t.subscription.cancelled);
}
