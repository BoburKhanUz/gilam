"use client";

import { Save } from "lucide-react";
import { createPlan, updatePlan } from "@/app/actions/plans";
import { planSchema } from "@/lib/schemas";
import type { FeatureCatalogueEntry, SubscriptionPlan } from "@/lib/types";
import { ActionForm, CheckField, SelectField, SubmitButton, TextArea, TextField } from "./Form";
import { useT } from "./I18nProvider";

/**
 * Plan form. Feature inputs come from the API's `features_catalogue`
 * (flag → checkbox, limit → number, blank = unlimited) — never from plan codes.
 */
export function PlanForm({ plan, catalogue }: { plan?: SubscriptionPlan; catalogue: FeatureCatalogueEntry[] }) {
  const { t } = useT();
  const creating = !plan;
  const label = (key: string) => (t.features as Record<string, string>)[key] ?? key;
  const schema = planSchema(creating);
  // Validate every catalogue limit the same way (only max_employees exists today).
  for (const f of catalogue) if (f.type === "limit") schema[`feature_limit.${f.key}`] = schema["features.max_employees"];

  return (
    <ActionForm action={creating ? createPlan : updatePlan} schema={schema} successMessage={creating ? undefined : t.plans.updated}>
      {plan && <input type="hidden" name="plan_id" value={plan.id} />}
      <fieldset className="fieldset">
        <legend>{creating ? t.plans.createTitle : t.plans.editTitle}</legend>
        {creating ? (
          <TextField name="code" label={t.plans.code} required hint={t.plans.codeHint} maxLength={32} autoComplete="off" />
        ) : (
          <TextField name="code_display" label={t.plans.code} readOnly defaultValue={plan.code} hint={t.plans.codeFixed} />
        )}
        <TextField name="name" label={t.plans.name} required defaultValue={plan?.name} maxLength={120} />
        <TextField name="price" label={t.plans.price} required defaultValue={plan?.price} inputMode="numeric" hint={plan ? t.plans.priceNote : undefined} />
        <SelectField
          name="billing_interval"
          label={t.plans.billingInterval}
          required
          defaultValue={plan?.billing_interval ?? "month"}
          options={[
            { value: "month", label: t.intervals.month },
            { value: "year", label: t.intervals.year },
          ]}
        />
        <TextField name="trial_days" label={t.plans.trial} required defaultValue={plan?.trial_days ?? 14} inputMode="numeric" hint={t.plans.trialHint} />
        <TextField name="sort_order" label={t.plans.sortOrder} defaultValue={plan?.sort_order ?? 0} inputMode="numeric" />
        <TextArea name="description" label={t.plans.description} defaultValue={plan?.description} maxLength={2000} />
      </fieldset>

      <fieldset className="fieldset" data-testid="plan-features">
        <legend>{t.plans.features}</legend>
        <p className="field-wide muted">{t.plans.featuresHint}</p>
        {catalogue.map((f) =>
          f.type === "flag" ? (
            <div key={f.key}>
              <input type="hidden" name="feature_flags" value={f.key} />
              <CheckField name={`feature_flag.${f.key}`} label={label(f.key)} defaultChecked={plan ? plan.features[f.key] === true : false} />
            </div>
          ) : (
            <TextField
              key={f.key}
              name={`feature_limit.${f.key}`}
              label={label(f.key)}
              hint={t.plans.limitHint}
              inputMode="numeric"
              defaultValue={plan ? (plan.features[f.key] as number | null) : null}
            />
          ),
        )}
      </fieldset>

      <div className="form-actions">
        <SubmitButton pendingLabel={t.common.saving} icon={<Save size={16} aria-hidden="true" />}>
          {t.common.save}
        </SubmitButton>
      </div>
    </ActionForm>
  );
}
