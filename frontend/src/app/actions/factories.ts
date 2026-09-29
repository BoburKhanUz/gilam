"use server";

import { refresh } from "next/cache";
import { redirect } from "next/navigation";
import { api } from "@/lib/api";
import { factoryProfileBody, ownerBody, paymentBody, positiveId } from "@/lib/body";
import type { FormState } from "@/lib/errors";
import { getDictionary } from "@/lib/i18n/server";
import { createFactorySchema, factoryProfileSchema, ownerSchema, passwordSchema, paymentSchema, reasonSchema, type Schema } from "@/lib/schemas";
import type { AdminFactory } from "@/lib/types";
import { formValues, type Values } from "@/lib/validation";
import { failed, invalid, ok } from "./common";

const prefixed = (schema: Schema, prefix: string): Schema => Object.fromEntries(Object.entries(schema).map(([k, v]) => [prefix + k, v]));

async function notFound(): Promise<FormState> {
  const { t } = await getDictionary();
  return { status: "error", message: t.errors.notFound, at: Date.now() };
}

export async function createFactory(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const withPayment = values.include_payment === "1";
  const bad = await invalid(values, { ...createFactorySchema, ...(withPayment ? prefixed(paymentSchema, "subscription_payment.") : {}) });
  if (bad) return bad;
  const body = {
    ...factoryProfileBody(values),
    owner: { ...ownerBody(values, "owner."), password: values["owner.password"], password_confirmation: values["owner.password_confirmation"] },
    subscription_plan_id: positiveId(values.subscription_plan_id),
    ...(withPayment ? { subscription_payment: paymentBody(values, "subscription_payment.") } : {}),
  };
  const { t } = await getDictionary();
  const result = await api<{ factory: AdminFactory }>("POST", "/admin/factories", { body });
  if (!result.ok) return failed(result, values, t.subscription.codes);
  redirect(`/factories/${result.data.factory.id}?flash=factoryCreated`);
}

export async function updateFactory(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.factory_id);
  if (!id) return notFound();
  const bad = await invalid(values, factoryProfileSchema);
  if (bad) return bad;
  const result = await api("PATCH", `/admin/factories/${id}`, { body: factoryProfileBody(values) });
  if (!result.ok) return failed(result, values);
  redirect(`/factories/${id}?flash=factoryUpdated`);
}

async function reasoned(values: Values, path: string, message: string): Promise<FormState> {
  const bad = await invalid(values, reasonSchema);
  if (bad) return bad;
  const result = await api("POST", path, { body: { reason: values.reason.trim() } });
  if (!result.ok) return failed(result, values);
  refresh();
  return ok(message);
}

export async function setFactoryStatus(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.factory_id);
  if (!id) return notFound();
  const { t } = await getDictionary();
  const suspend = values.suspend === "1";
  return reasoned(values, `/admin/factories/${id}/${suspend ? "suspend" : "activate"}`, suspend ? t.factory.suspended : t.factory.activated);
}

export async function updateOwner(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const ownerId = positiveId(values.owner_id);
  const factoryId = positiveId(values.factory_id);
  if (!ownerId || !factoryId) return notFound();
  const bad = await invalid(values, ownerSchema);
  if (bad) return bad;
  const result = await api("PATCH", `/admin/factory-owners/${ownerId}`, { body: ownerBody(values) });
  if (!result.ok) return failed(result, values);
  redirect(`/factories/${factoryId}?flash=ownerUpdated`);
}

export async function setOwnerStatus(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.owner_id);
  if (!id) return notFound();
  const { t } = await getDictionary();
  if (values.suspend === "1") return reasoned(values, `/admin/factory-owners/${id}/suspend`, t.owner.suspended);
  // Activation takes no body (docs/api/v1/admin-factories.md).
  const result = await api("POST", `/admin/factory-owners/${id}/activate`);
  if (!result.ok) return failed(result, values);
  refresh();
  return ok(t.owner.activated);
}

export async function resetOwnerPassword(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.owner_id);
  if (!id) return notFound();
  const bad = await invalid(values, passwordSchema);
  if (bad) return bad;
  const { t } = await getDictionary();
  const result = await api("POST", `/admin/factory-owners/${id}/reset-password`, { body: { password: values.password, password_confirmation: values.password_confirmation } });
  if (!result.ok) return failed(result, values);
  refresh();
  return ok(t.owner.reset);
}
