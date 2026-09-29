import type { Metadata } from "next";
import Link from "next/link";
import { Plus } from "lucide-react";
import { ActiveBadge } from "@/components/Badges";
import { EmptyState, ErrorState, PageHeader, TableRegion } from "@/components/Page";
import { PlanActiveAction } from "@/components/PlanActiveAction";
import { apiGet } from "@/lib/api";
import { money } from "@/lib/format";
import { fmt } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import type { FeatureCatalogueEntry, SubscriptionPlan } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.plans.title };
}

export default async function PlansPage() {
  const { t } = await getDictionary();
  const result = await apiGet<{ plans: SubscriptionPlan[]; features_catalogue: FeatureCatalogueEntry[] }>("/admin/subscription-plans");
  const label = (key: string) => (t.features as Record<string, string>)[key] ?? key;

  return (
    <div className="stack-lg">
      <PageHeader
        title={t.plans.title}
        actions={
          <Link href="/plans/new" className="btn btn-primary">
            <Plus size={16} aria-hidden="true" />
            {t.plans.new}
          </Link>
        }
      />
      {!result.ok ? (
        <ErrorState failure={result} t={t} />
      ) : result.data.plans.length === 0 ? (
        <EmptyState>{t.plans.empty}</EmptyState>
      ) : (
        <TableRegion label={t.plans.tableCaption}>
          <table className="table" data-testid="plans-table">
            <caption className="visually-hidden">{t.plans.tableCaption}</caption>
            <thead>
              <tr>
                <th scope="col">{t.plans.colName}</th>
                <th scope="col" className="num">
                  {t.plans.colPrice}
                </th>
                <th scope="col">{t.plans.colTrial}</th>
                <th scope="col">{t.plans.colFeatures}</th>
                <th scope="col" className="num">
                  {t.plans.colFactories}
                </th>
                <th scope="col">{t.plans.colStatus}</th>
                <th scope="col">
                  <span className="visually-hidden">{t.common.actions}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {result.data.plans.map((p) => (
                <tr key={p.id} data-plan-code={p.code}>
                  <th scope="row">
                    <Link href={`/plans/${p.id}`}>{p.name}</Link>
                    <div>
                      <code className="muted">{p.code}</code>
                    </div>
                  </th>
                  <td className="num">{fmt(t.perInterval[p.billing_interval], { price: money(p.price, t) })}</td>
                  <td className="nowrap">{p.trial_days > 0 ? fmt(t.plans.trialDays, { days: p.trial_days }) : t.plans.noTrial}</td>
                  <td>
                    <ul className="plain-list">
                      {result.data.features_catalogue.map((f) => {
                        const v = p.features[f.key];
                        return (
                          <li key={f.key}>
                            {label(f.key)}: <strong>{f.type === "flag" ? (v ? t.featureValue.on : t.featureValue.off) : v === null || v === undefined ? t.common.unlimited : String(v)}</strong>
                          </li>
                        );
                      })}
                    </ul>
                  </td>
                  <td className="num">{p.subscriptions_count}</td>
                  <td>
                    <ActiveBadge active={p.is_active} on={t.plans.active} off={t.plans.inactive} />
                  </td>
                  <td>
                    <div className="row">
                      <Link href={`/plans/${p.id}`} className="btn btn-sm">
                        {t.common.edit}
                      </Link>
                      <PlanActiveAction planId={p.id} active={p.is_active} small />
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableRegion>
      )}
    </div>
  );
}
