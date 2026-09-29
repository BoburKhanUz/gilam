"use client";

import { useState } from "react";
import { Save } from "lucide-react";
import { createFactory, updateFactory } from "@/app/actions/factories";
import { createFactorySchema, factoryProfileSchema, paymentSchema, type Schema } from "@/lib/schemas";
import { fmt } from "@/lib/i18n";
import type { AdminFactory, SubscriptionPlan } from "@/lib/types";
import { ActionForm, CheckField, SelectField, SubmitButton, TextArea, TextField } from "./Form";
import { useT } from "./I18nProvider";
import { PaymentFields } from "./PaymentFields";

const withPrefix = (schema: Schema, prefix: string): Schema => Object.fromEntries(Object.entries(schema).map(([k, v]) => [prefix + k, v]));

/** Create (factory + owner + starting plan) or edit (profile + settings). */
export function FactoryForm({ factory, plans }: { factory?: AdminFactory; plans?: SubscriptionPlan[] }) {
  const { t } = useT();
  const creating = !factory;
  const active = (plans ?? []).filter((p) => p.is_active);
  const [planId, setPlanId] = useState("");
  const [optionalPayment, setOptionalPayment] = useState(false);
  const plan = active.find((p) => String(p.id) === planId);
  const paymentRequired = plan?.trial_days === 0;
  const includePayment = paymentRequired || (Boolean(plan) && optionalPayment);
  const schema: Schema = creating ? { ...createFactorySchema, ...(includePayment ? withPrefix(paymentSchema, "subscription_payment.") : {}) } : factoryProfileSchema;

  return (
    <ActionForm action={creating ? createFactory : updateFactory} schema={schema}>
      {factory && <input type="hidden" name="factory_id" value={factory.id} />}
      <fieldset className="fieldset">
        <legend>{t.factory.profile}</legend>
        <TextField name="display_name" label={t.factory.displayName} required defaultValue={factory?.display_name} maxLength={120} />
        <TextField name="legal_name" label={t.factory.legalName} required defaultValue={factory?.legal_name} maxLength={255} />
        <TextField name="phone" type="tel" label={t.factory.phone} required defaultValue={factory?.phone} autoComplete="off" hint="+998 90 123 45 67" />
        <TextField name="secondary_phone" type="tel" label={t.factory.secondaryPhone} defaultValue={factory?.secondary_phone} autoComplete="off" />
        <TextField name="email" type="email" label={t.factory.email} defaultValue={factory?.email} autoComplete="off" maxLength={255} />
        <TextField name="city" label={t.factory.city} defaultValue={factory?.city} maxLength={80} />
        <TextField name="district" label={t.factory.district} defaultValue={factory?.district} maxLength={80} />
        <TextField name="address_line" label={t.factory.addressLine} defaultValue={factory?.address_line} maxLength={255} />
        <TextField name="latitude" label={t.factory.latitude} defaultValue={factory?.latitude} inputMode="decimal" />
        <TextField name="longitude" label={t.factory.longitude} defaultValue={factory?.longitude} inputMode="decimal" />
        <TextArea name="description" label={t.factory.description} defaultValue={factory?.description} maxLength={2000} />
      </fieldset>

      <fieldset className="fieldset">
        <legend>{t.factory.settings}</legend>
        <CheckField name="accepts_orders" label={t.factory.acceptsOrders} defaultChecked={factory?.settings.accepts_orders ?? true} />
        <CheckField name="accepts_pickup" label={t.factory.acceptsPickup} defaultChecked={factory?.settings.accepts_pickup ?? true} />
        <CheckField name="accepts_delivery" label={t.factory.acceptsDelivery} defaultChecked={factory?.settings.accepts_delivery ?? true} />
        <TextField name="minimum_order_amount" label={t.factory.minimumOrder} defaultValue={factory?.settings.minimum_order_amount ?? 0} inputMode="numeric" />
      </fieldset>

      {creating && (
        <>
          <fieldset className="fieldset">
            <legend>{t.factory.ownerSection}</legend>
            <TextField name="owner.first_name" label={t.owner.firstName} required maxLength={60} autoComplete="off" />
            <TextField name="owner.last_name" label={t.owner.lastName} required maxLength={60} autoComplete="off" />
            <TextField name="owner.phone" type="tel" label={t.owner.phone} required autoComplete="off" hint="+998 90 123 45 67" />
            <TextField name="owner.email" type="email" label={t.owner.email} autoComplete="off" maxLength={255} />
            <TextField name="owner.password" type="password" label={t.owner.password} required autoComplete="new-password" hint={t.validation.password} maxLength={72} />
            <TextField name="owner.password_confirmation" type="password" label={t.owner.passwordConfirm} required autoComplete="new-password" maxLength={72} />
          </fieldset>

          <fieldset className="fieldset">
            <legend>{t.factory.subscriptionSection}</legend>
            {active.length === 0 ? (
              <p className="field-wide muted">{t.factory.noActivePlans}</p>
            ) : (
              <SelectField
                name="subscription_plan_id"
                label={t.subscription.plan}
                required
                placeholder={t.common.choose}
                onChange={setPlanId}
                options={active.map((p) => ({ value: String(p.id), label: `${p.name} (${p.code})` }))}
                hint={plan ? (plan.trial_days > 0 ? fmt(t.factory.trialHint, { days: plan.trial_days }) : t.factory.firstPaymentHint) : undefined}
              />
            )}
            {plan && !paymentRequired && (
              <div className="field">
                <label className="check">
                  <input type="checkbox" checked={optionalPayment} onChange={(e) => setOptionalPayment(e.currentTarget.checked)} />
                  {t.subscription.addPayment}
                </label>
              </div>
            )}
          </fieldset>

          {includePayment && (
            <fieldset className="fieldset">
              <legend>{t.factory.firstPayment}</legend>
              <input type="hidden" name="include_payment" value="1" />
              <PaymentFields prefix="subscription_payment." />
            </fieldset>
          )}
        </>
      )}

      <div className="form-actions">
        <SubmitButton pendingLabel={t.common.saving} icon={<Save size={16} aria-hidden="true" />}>
          {t.common.save}
        </SubmitButton>
      </div>
    </ActionForm>
  );
}
