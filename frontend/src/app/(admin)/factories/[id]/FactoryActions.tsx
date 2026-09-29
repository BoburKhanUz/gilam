"use client";

import { KeyRound, Pause, Play, UserRoundX, UserRoundCheck } from "lucide-react";
import { resetOwnerPassword, setFactoryStatus, setOwnerStatus } from "@/app/actions/factories";
import { ConfirmAction } from "@/components/ConfirmAction";
import { TextArea, TextField } from "@/components/Form";
import { useT } from "@/components/I18nProvider";
import { passwordSchema, reasonSchema } from "@/lib/schemas";

export function FactoryStatusAction({ factoryId, status }: { factoryId: number; status: string }) {
  const { t } = useT();
  const suspend = status === "active";
  return (
    <ConfirmAction
      testId={suspend ? "factory-suspend" : "factory-activate"}
      label={suspend ? t.factory.suspend : t.factory.activate}
      icon={suspend ? <Pause size={16} aria-hidden="true" /> : <Play size={16} aria-hidden="true" />}
      tone={suspend ? "danger" : "primary"}
      title={suspend ? t.factory.suspendTitle : t.factory.activateTitle}
      body={suspend ? t.factory.suspendBody : t.factory.activateBody}
      confirmLabel={suspend ? t.factory.suspend : t.factory.activate}
      action={setFactoryStatus}
      hidden={{ factory_id: String(factoryId), suspend: suspend ? "1" : "0" }}
      schema={reasonSchema}
    >
      <TextArea name="reason" label={t.common.reason} hint={t.common.reasonHint} required maxLength={500} />
    </ConfirmAction>
  );
}

export function OwnerStatusAction({ ownerId, status }: { ownerId: number; status: string }) {
  const { t } = useT();
  const suspend = status === "active";
  return (
    <ConfirmAction
      testId={suspend ? "owner-suspend" : "owner-activate"}
      label={suspend ? t.owner.suspend : t.owner.activate}
      icon={suspend ? <UserRoundX size={16} aria-hidden="true" /> : <UserRoundCheck size={16} aria-hidden="true" />}
      tone={suspend ? "danger" : "primary"}
      title={suspend ? t.owner.suspendTitle : t.owner.activateTitle}
      body={suspend ? t.owner.suspendBody : t.owner.activateBody}
      confirmLabel={suspend ? t.owner.suspend : t.owner.activate}
      small
      action={setOwnerStatus}
      hidden={{ owner_id: String(ownerId), suspend: suspend ? "1" : "0" }}
      schema={suspend ? reasonSchema : undefined}
    >
      {suspend ? <TextArea name="reason" label={t.common.reason} hint={t.common.reasonHint} required maxLength={500} /> : null}
    </ConfirmAction>
  );
}

export function ResetPasswordAction({ ownerId }: { ownerId: number }) {
  const { t } = useT();
  return (
    <ConfirmAction
      testId="owner-reset-password"
      label={t.owner.resetPassword}
      icon={<KeyRound size={16} aria-hidden="true" />}
      title={t.owner.resetTitle}
      body={t.owner.resetBody}
      confirmLabel={t.owner.resetPassword}
      small
      action={resetOwnerPassword}
      hidden={{ owner_id: String(ownerId) }}
      schema={passwordSchema}
    >
      <TextField name="password" type="password" label={t.owner.password} hint={t.validation.password} required autoComplete="new-password" maxLength={72} />
      <TextField name="password_confirmation" type="password" label={t.owner.passwordConfirm} required autoComplete="new-password" maxLength={72} />
    </ConfirmAction>
  );
}
