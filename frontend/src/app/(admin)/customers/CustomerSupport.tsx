"use client";

import { useCallback, useState } from "react";
import { KeyRound, Search } from "lucide-react";
import { lookupCustomer, resetCustomerPassword } from "@/app/actions/customers";
import { StatusBadge } from "@/components/Badges";
import { ConfirmAction } from "@/components/ConfirmAction";
import { ActionForm, SubmitButton, TextField } from "@/components/Form";
import { useT } from "@/components/I18nProvider";
import type { FormState } from "@/lib/errors";
import { dateTime } from "@/lib/format";
import { customerLookupSchema, passwordSchema } from "@/lib/schemas";
import type { AdminCustomer } from "@/lib/types";

/**
 * Finds one customer by the exact phone or e-mail they sign in with and
 * resets a forgotten password (Phase 16b, Q13). There is no customer list.
 */
export function CustomerSupport() {
  const { t } = useT();
  const [customer, setCustomer] = useState<AdminCustomer | null>(null);
  const onFound = useCallback((state: FormState) => setCustomer((state.result?.customer as AdminCustomer | undefined) ?? null), []);

  return (
    <div className="stack-lg">
      {/* A new lookup hides the previous customer at once: a reset never goes to the wrong account. */}
      <section className="card" aria-labelledby="lookup-title" onSubmitCapture={() => setCustomer(null)}>
        <h2 id="lookup-title">{t.customers.lookupTitle}</h2>
        <ActionForm action={lookupCustomer} schema={customerLookupSchema} onSuccess={onFound}>
          <TextField name="login" label={t.customers.login} hint={t.customers.loginHint} required maxLength={255} autoComplete="off" />
          <div className="form-actions">
            <SubmitButton pendingLabel={t.customers.finding} icon={<Search size={16} aria-hidden="true" />}>
              {t.customers.find}
            </SubmitButton>
          </div>
        </ActionForm>
      </section>

      {customer && (
        <section key={customer.id} className="card" aria-labelledby="customer-title" data-testid="customer-card">
          <div className="spread">
            <h2 id="customer-title">{customer.name}</h2>
            <StatusBadge status={customer.status} labels={t.userStatus} />
          </div>
          <dl className="dl">
            <dt>{t.customers.phone}</dt>
            <dd>{customer.phone ?? t.common.none}</dd>
            <dt>{t.customers.email}</dt>
            <dd>{customer.email ?? t.common.none}</dd>
            <dt>{t.customers.registered}</dt>
            <dd>{customer.created_at ? dateTime(customer.created_at) : t.common.none}</dd>
            <dt>{t.customers.lastLogin}</dt>
            <dd>{customer.last_login_at ? dateTime(customer.last_login_at) : t.customers.never}</dd>
          </dl>
          <div className="row">
            <ConfirmAction
              testId="customer-reset-password"
              label={t.customers.resetPassword}
              icon={<KeyRound size={16} aria-hidden="true" />}
              title={t.customers.resetTitle}
              body={t.customers.resetBody}
              confirmLabel={t.customers.resetPassword}
              small
              action={resetCustomerPassword}
              hidden={{ customer_id: String(customer.id) }}
              schema={passwordSchema}
            >
              <TextField name="password" type="password" label={t.customers.password} hint={t.validation.password} required autoComplete="new-password" maxLength={72} />
              <TextField name="password_confirmation" type="password" label={t.customers.passwordConfirm} required autoComplete="new-password" maxLength={72} />
            </ConfirmAction>
          </div>
        </section>
      )}
    </div>
  );
}
