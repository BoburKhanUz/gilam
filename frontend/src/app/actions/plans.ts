"use server";

import { refresh } from "next/cache";
import { redirect } from "next/navigation";
import { api } from "@/lib/api";
import { planBody, planErrorKeys, positiveId } from "@/lib/body";
import type { FormState } from "@/lib/errors";
import { getDictionary } from "@/lib/i18n/server";
import { planSchema } from "@/lib/schemas";
import type { SubscriptionPlan } from "@/lib/types";
import { formValues, type Values } from "@/lib/validation";
import { failed, invalid, ok } from "./common";

/** The plan rules plus one integer rule per catalogue limit submitted. */
function schemaFor(values: Values, creating: boolean) {
  const schema = planSchema(creating);
  for (const key of Object.keys(values)) if (key.startsWith("feature_limit.")) schema[key] = schema["features.max_employees"];
  return schema;
}

export async function createPlan(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const bad = await invalid(values, schemaFor(values, true));
  if (bad) return bad;
  const result = await api<{ plan: SubscriptionPlan }>("POST", "/admin/subscription-plans", { body: planBody(values, formData, true) });
  if (!result.ok) return failed(result, values, {}, (e) => planErrorKeys(e, formData));
  redirect(`/plans/${result.data.plan.id}?flash=planCreated`);
}

export async function updatePlan(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.plan_id);
  const { t } = await getDictionary();
  if (!id) return { status: "error", message: t.errors.notFound, at: Date.now() };
  const bad = await invalid(values, schemaFor(values, false));
  if (bad) return bad;
  const result = await api<{ plan: SubscriptionPlan }>("PATCH", `/admin/subscription-plans/${id}`, { body: planBody(values, formData, false) });
  if (!result.ok) return failed(result, values, {}, (e) => planErrorKeys(e, formData));
  refresh();
  return ok(t.plans.updated);
}

export async function setPlanActive(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.plan_id);
  const { t } = await getDictionary();
  if (!id) return { status: "error", message: t.errors.notFound, at: Date.now() };
  const activate = values.active === "1";
  const result = await api("POST", `/admin/subscription-plans/${id}/${activate ? "activate" : "deactivate"}`);
  if (!result.ok) return failed(result, values);
  refresh();
  return ok(activate ? t.plans.activated : t.plans.deactivated);
}
