"use server";

import { refresh } from "next/cache";
import { api } from "@/lib/api";
import { positiveId } from "@/lib/body";
import type { FormState } from "@/lib/errors";
import { getDictionary } from "@/lib/i18n/server";
import { districtNormSchema } from "@/lib/schemas";
import { formValues } from "@/lib/validation";
import { failed, invalid, ok } from "./common";

export async function setRegionOpen(_: FormState, formData: FormData): Promise<FormState> {
  return setOpen(formData, "regions");
}

export async function setDistrictOpen(_: FormState, formData: FormData): Promise<FormState> {
  return setOpen(formData, "districts");
}

async function setOpen(formData: FormData, what: "regions" | "districts"): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.id);
  const { t } = await getDictionary();
  if (!id || !["0", "1"].includes(values.open)) return { status: "error", message: t.errors.notFound, at: Date.now() };
  const open = values.open === "1";
  const result = await api("PATCH", `/admin/${what}/${id}`, { body: { is_open: open } });
  if (!result.ok) return failed(result, values);
  refresh();
  if (what === "regions") return ok(open ? t.regions.regionOpened : t.regions.regionClosed);
  return ok(open ? t.regions.districtOpened : t.regions.districtClosed);
}

export async function setDistrictNorm(_: FormState, formData: FormData): Promise<FormState> {
  const values = formValues(formData);
  const id = positiveId(values.id);
  const { t } = await getDictionary();
  if (!id) return { status: "error", message: t.errors.notFound, at: Date.now() };
  const bad = await invalid(values, districtNormSchema);
  if (bad) return bad;
  const result = await api("PATCH", `/admin/districts/${id}`, { body: { required_factories: Number(values.required_factories.trim()) } });
  if (!result.ok) return failed(result, values);
  refresh();
  return ok(t.regions.normSaved);
}
