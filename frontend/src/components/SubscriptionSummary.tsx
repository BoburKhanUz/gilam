import { Check, Minus } from "lucide-react";
import { date } from "@/lib/format";
import { fmt, type Dictionary } from "@/lib/i18n";
import type { SubscriptionSummary as Summary } from "@/lib/types";
import { ReadOnlyBadge, StateBadge } from "./Badges";

/** State, plan, dates and features exactly as the API resolved them. */
export function SubscriptionSummary({ s, t, employees }: { s: Summary; t: Dictionary; employees?: { used: number; allowed: number | null } }) {
  return (
    <div className="stack">
      <div className="row">
        <StateBadge state={s.state} t={t} />
        {s.read_only && <ReadOnlyBadge t={t} />}
      </div>
      <p className="muted">{t.stateHints[s.state]}</p>
      <dl className="dl">
        <dt>{t.subscription.plan}</dt>
        <dd>{s.plan ? `${s.plan.name} (${s.plan.code})` : t.subscription.noPlan}</dd>
        {s.trial_ends_at && (
          <>
            <dt>{t.subscription.trialEnds}</dt>
            <dd>{date(s.trial_ends_at)}</dd>
          </>
        )}
        {s.current_period_ends_at && (
          <>
            <dt>{t.subscription.periodEnd}</dt>
            <dd>{date(s.current_period_ends_at)}</dd>
          </>
        )}
        {s.grace_ends_at && (
          <>
            <dt>{t.subscription.graceEnds}</dt>
            <dd>{date(s.grace_ends_at)}</dd>
          </>
        )}
        {s.cancel_at_period_end && (
          <>
            <dt>{t.subscription.cancelAtPeriodEnd}</dt>
            <dd>{t.common.yes}</dd>
          </>
        )}
        {employees && (
          <>
            <dt>{t.subscription.usage}</dt>
            <dd data-testid="employee-usage">
              {employees.allowed === null ? fmt(t.subscription.employeesUsageUnlimited, { used: employees.used }) : fmt(t.subscription.employeesUsage, { used: employees.used, allowed: employees.allowed })}
            </dd>
          </>
        )}
      </dl>
      {s.plan && <FeatureList features={s.features} limits={s.limits} t={t} />}
    </div>
  );
}

/** Feature flags and limits — keys come from the API (the catalogue), labels from the dictionary. */
export function FeatureList({ features, limits = {}, t }: { features: Record<string, boolean | number | null>; limits?: Record<string, number | null>; t: Dictionary }) {
  const label = (key: string) => (t.features as Record<string, string>)[key] ?? key;
  return (
    <ul className="feature-list" aria-label={t.subscription.features}>
      {Object.entries(features)
        .filter(([, v]) => typeof v === "boolean")
        .map(([key, on]) => (
          <li key={key} data-feature={key} data-on={on ? "1" : "0"}>
            {on ? <Check size={16} aria-hidden="true" className="ok" /> : <Minus size={16} aria-hidden="true" className="off" />}
            <span>{label(key)}</span>
            <span className="visually-hidden">: {on ? t.featureValue.on : t.featureValue.off}</span>
          </li>
        ))}
      {Object.entries({ ...limits, ...Object.fromEntries(Object.entries(features).filter(([, v]) => typeof v !== "boolean")) }).map(([key, value]) => (
        <li key={key} data-feature={key}>
          <Check size={16} aria-hidden="true" className="ok" />
          <span>
            {label(key)}: <strong>{value === null ? t.common.unlimited : String(value)}</strong>
          </span>
        </li>
      ))}
    </ul>
  );
}
