import { Ban, CircleCheck, Clock, CircleMinus, CirclePause, TriangleAlert, CircleX, Lock } from "lucide-react";
import type { Dictionary } from "@/lib/i18n";
import type { SubscriptionStateValue } from "@/lib/types";

const STATE: Record<SubscriptionStateValue, { tone: string; Icon: typeof Clock }> = {
  trialing: { tone: "info", Icon: Clock },
  active: { tone: "success", Icon: CircleCheck },
  past_due: { tone: "warning", Icon: TriangleAlert },
  expired: { tone: "danger", Icon: CircleX },
  cancelled: { tone: "neutral", Icon: Ban },
  none: { tone: "neutral", Icon: CircleMinus },
};

/**
 * The state the API resolved (never computed here) — icon + text, so the
 * meaning never depends on colour alone.
 */
export function StateBadge({ state, t }: { state: SubscriptionStateValue; t: Dictionary }) {
  const s = STATE[state] ?? STATE.none;
  return (
    <span className={`badge badge-${s.tone}`} title={t.stateHints[state]} data-state={state}>
      <s.Icon size={14} aria-hidden="true" />
      {t.states[state] ?? state}
    </span>
  );
}

export function ReadOnlyBadge({ t }: { t: Dictionary }) {
  return (
    <span className="badge badge-neutral">
      <Lock size={14} aria-hidden="true" />
      {t.readOnly}
    </span>
  );
}

/** Factory / account status: active or suspended (other values shown as-is). */
export function StatusBadge({ status, labels }: { status: string; labels: Record<string, string> }) {
  const active = status === "active";
  const Icon = active ? CircleCheck : CirclePause;
  return (
    <span className={`badge ${active ? "badge-success" : "badge-danger"}`} data-status={status}>
      <Icon size={14} aria-hidden="true" />
      {labels[status] ?? status}
    </span>
  );
}

export function ActiveBadge({ active, on, off }: { active: boolean; on: string; off: string }) {
  const Icon = active ? CircleCheck : CirclePause;
  return (
    <span className={`badge ${active ? "badge-success" : "badge-neutral"}`}>
      <Icon size={14} aria-hidden="true" />
      {active ? on : off}
    </span>
  );
}
