"use client";

import { useState } from "react";
import { Ban, CalendarX, Receipt, Repeat } from "lucide-react";
import { assignPlan, cancelSubscription, recordPayment } from "@/app/actions/subscriptions";
import { ConfirmAction } from "@/components/ConfirmAction";
import { SelectField } from "@/components/Form";
import { IdempotencyKeyField } from "@/components/IdempotencyKeyField";
import { useT } from "@/components/I18nProvider";
import { PaymentFields } from "@/components/PaymentFields";
import { money } from "@/lib/format";
import { fmt } from "@/lib/i18n";
import { paymentSchema, type Schema } from "@/lib/schemas";
import type { SubscriptionPlan } from "@/lib/types";
import { rules } from "@/lib/validation";

const withPrefix = (schema: Schema, prefix: string): Schema => Object.fromEntries(Object.entries(schema).map(([k, v]) => [prefix + k, v]));

/**
 * `running` = the API reports a running term (trialing / active /
 * past_due); it only decides which buttons are offered — the API enforces
 * every rule and its refusals (codes) are shown.
 */
export function SubscriptionActions({ factoryId, plans, currentPlanId, running, hasHistory, cancelAtPeriodEnd }: { factoryId: number; plans: SubscriptionPlan[]; currentPlanId: number | null; running: boolean; hasHistory: boolean; cancelAtPeriodEnd: boolean }) {
  const { t } = useT();
  const [planId, setPlanId] = useState("");
  const [withPayment, setWithPayment] = useState(false);
  const chosen = plans.find((p) => String(p.id) === planId);
  const needsPayment = !running && chosen?.trial_days === 0;
  const includePayment = needsPayment || withPayment;
  const hidden = { factory_id: String(factoryId) };
  const plan = (p: SubscriptionPlan) => `${p.name} (${p.code}) — ${fmt(t.perInterval[p.billing_interval], { price: money(p.price, t) })}`;

  return (
    <div className="row" data-testid="subscription-actions">
      <ConfirmAction
        testId="assign-plan"
        wide
        label={running ? t.subscription.change : t.subscription.assign}
        icon={<Repeat size={16} aria-hidden="true" />}
        tone="primary"
        title={running ? t.subscription.changeTitle : t.subscription.assignTitle}
        body={running ? t.subscription.changeBody : t.subscription.assignBody}
        confirmLabel={running ? t.subscription.change : t.subscription.assign}
        action={assignPlan}
        hidden={{ ...hidden, ...(includePayment ? { include_payment: "1" } : {}) }}
        schema={{ plan_id: [rules.required()], ...(includePayment ? withPrefix(paymentSchema, "payment.") : {}) }}
      >
        <SelectField
          name="plan_id"
          label={t.subscription.newPlan}
          required
          wide
          placeholder={t.common.choose}
          onChange={setPlanId}
          options={plans.filter((p) => p.is_active).map((p) => ({ value: String(p.id), label: plan(p) + (p.id === currentPlanId ? " ✓" : ""), disabled: running && p.id === currentPlanId }))}
          hint={chosen && !running ? (chosen.trial_days > 0 ? fmt(t.factory.trialHint, { days: chosen.trial_days }) : t.factory.firstPaymentHint) : undefined}
        />
        {!running && !needsPayment && (
          <div className="field field-wide">
            <label className="check">
              <input type="checkbox" checked={withPayment} onChange={(e) => setWithPayment(e.currentTarget.checked)} />
              {t.subscription.addPayment}
            </label>
          </div>
        )}
        {includePayment && <PaymentFields prefix="payment." />}
      </ConfirmAction>

      {hasHistory && (
        <ConfirmAction
          testId="record-payment"
          wide
          label={t.subscription.recordPayment}
          icon={<Receipt size={16} aria-hidden="true" />}
          title={t.subscription.recordTitle}
          body={t.subscription.recordBody}
          confirmLabel={t.subscription.recordPayment}
          action={recordPayment}
          hidden={hidden}
          schema={paymentSchema}
        >
          <IdempotencyKeyField />
          <PaymentFields />
        </ConfirmAction>
      )}

      {running && !cancelAtPeriodEnd && (
        <ConfirmAction
          testId="cancel-at-end"
          label={t.subscription.cancelAtEnd}
          icon={<CalendarX size={16} aria-hidden="true" />}
          tone="danger"
          title={t.subscription.cancelAtEndTitle}
          body={t.subscription.cancelAtEndBody}
          confirmLabel={t.subscription.cancelAtEnd}
          action={cancelSubscription}
          hidden={{ ...hidden, immediately: "0" }}
        />
      )}
      {running && (
        <ConfirmAction
          testId="cancel-now"
          label={t.subscription.cancelNow}
          icon={<Ban size={16} aria-hidden="true" />}
          tone="danger"
          title={t.subscription.cancelNowTitle}
          body={t.subscription.cancelNowBody}
          confirmLabel={t.subscription.cancelNow}
          action={cancelSubscription}
          hidden={{ ...hidden, immediately: "1" }}
        />
      )}
    </div>
  );
}
