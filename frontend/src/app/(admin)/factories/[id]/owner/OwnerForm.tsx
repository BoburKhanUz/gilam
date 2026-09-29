"use client";

import { Save } from "lucide-react";
import { updateOwner } from "@/app/actions/factories";
import { ActionForm, SubmitButton, TextField } from "@/components/Form";
import { useT } from "@/components/I18nProvider";
import { ownerSchema } from "@/lib/schemas";
import type { Staff } from "@/lib/types";

export function OwnerForm({ owner, factoryId }: { owner: Staff; factoryId: number }) {
  const { t } = useT();
  return (
    <ActionForm action={updateOwner} schema={ownerSchema}>
      <input type="hidden" name="owner_id" value={owner.id} />
      <input type="hidden" name="factory_id" value={factoryId} />
      <fieldset className="fieldset">
        <legend>{t.owner.title}</legend>
        <TextField name="first_name" label={t.owner.firstName} required defaultValue={owner.first_name ?? owner.name.split(" ")[0]} maxLength={60} autoComplete="off" />
        <TextField name="last_name" label={t.owner.lastName} required defaultValue={owner.last_name ?? owner.name.split(" ").slice(1).join(" ")} maxLength={60} autoComplete="off" />
        <TextField name="phone" type="tel" label={t.owner.phone} required defaultValue={owner.phone} autoComplete="off" />
        <TextField name="email" type="email" label={t.owner.email} defaultValue={owner.email} autoComplete="off" maxLength={255} />
      </fieldset>
      <div className="form-actions">
        <SubmitButton pendingLabel={t.common.saving} icon={<Save size={16} aria-hidden="true" />}>
          {t.common.save}
        </SubmitButton>
      </div>
    </ActionForm>
  );
}
