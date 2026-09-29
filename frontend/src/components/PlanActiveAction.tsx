"use client";

import { Pause, Play } from "lucide-react";
import { setPlanActive } from "@/app/actions/plans";
import { ConfirmAction } from "./ConfirmAction";
import { useT } from "./I18nProvider";

export function PlanActiveAction({ planId, active, small }: { planId: number; active: boolean; small?: boolean }) {
  const { t } = useT();
  return (
    <ConfirmAction
      testId={active ? `plan-deactivate-${planId}` : `plan-activate-${planId}`}
      label={active ? t.plans.deactivate : t.plans.activate}
      icon={active ? <Pause size={16} aria-hidden="true" /> : <Play size={16} aria-hidden="true" />}
      tone={active ? "danger" : "primary"}
      small={small}
      title={active ? t.plans.deactivateTitle : t.plans.activateTitle}
      body={active ? t.plans.deactivateBody : t.plans.activateBody}
      confirmLabel={active ? t.plans.deactivate : t.plans.activate}
      action={setPlanActive}
      hidden={{ plan_id: String(planId), active: active ? "0" : "1" }}
    />
  );
}
