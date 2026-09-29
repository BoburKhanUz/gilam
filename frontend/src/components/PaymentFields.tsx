"use client";

import { tashkentNowLocal } from "@/lib/format";
import { PAYMENT_METHODS } from "@/lib/types";
import { SelectField, TextArea, TextField } from "./Form";
import { useT } from "./I18nProvider";

/** Manual subscription payment fields (money already received). */
export function PaymentFields({ prefix = "" }: { prefix?: string }) {
  const { t } = useT();
  return (
    <>
      <TextField name={`${prefix}amount`} label={t.subscription.amount} required inputMode="numeric" autoComplete="off" maxLength={16} />
      <SelectField
        name={`${prefix}method`}
        label={t.subscription.method}
        required
        placeholder={t.common.choose}
        options={PAYMENT_METHODS.map((m) => ({ value: m, label: t.methods[m] }))}
      />
      <TextField name={`${prefix}reference`} label={t.subscription.reference} maxLength={100} autoComplete="off" />
      <TextField name={`${prefix}paid_at`} type="datetime-local" label={t.subscription.paidAt} hint={t.subscription.paidAtHint} max={tashkentNowLocal()} />
      <TextArea name={`${prefix}notes`} label={t.subscription.notes} maxLength={500} />
    </>
  );
}
