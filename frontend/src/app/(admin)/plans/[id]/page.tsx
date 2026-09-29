import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { ActiveBadge } from "@/components/Badges";
import { Flash } from "@/components/Flash";
import { ErrorState, PageHeader } from "@/components/Page";
import { PlanActiveAction } from "@/components/PlanActiveAction";
import { PlanForm } from "@/components/PlanForm";
import { apiGet } from "@/lib/api";
import { fmt } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import { param, type SearchParams } from "@/lib/params";
import type { FeatureCatalogueEntry, SubscriptionPlan } from "@/lib/types";

type Params = Promise<{ id: string }>;

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.plans.editTitle };
}

export default async function PlanPage({ params, searchParams }: { params: Params; searchParams: SearchParams }) {
  const { id } = await params;
  if (!/^[1-9]\d{0,18}$/.test(id)) notFound();
  const { t } = await getDictionary();
  const [plan, list] = await Promise.all([
    apiGet<{ plan: SubscriptionPlan }>(`/admin/subscription-plans/${id}`),
    apiGet<{ plans: SubscriptionPlan[]; features_catalogue: FeatureCatalogueEntry[] }>("/admin/subscription-plans"),
  ]);
  if (!plan.ok && plan.status === 404) notFound();
  const back = { href: "/plans", label: t.plans.title };
  if (!plan.ok || !list.ok) {
    return (
      <div className="stack-lg">
        <PageHeader title={t.plans.editTitle} back={back} />
        <ErrorState failure={!plan.ok ? plan : (list as Extract<typeof list, { ok: false }>)} t={t} />
      </div>
    );
  }
  const p = plan.data.plan;
  return (
    <div className="stack-lg">
      <PageHeader
        title={`${p.name} (${p.code})`}
        back={back}
        description={
          <span className="row">
            <ActiveBadge active={p.is_active} on={t.plans.active} off={t.plans.inactive} />
            <Link href={`/factories?plan_id=${p.id}`}>{fmt(t.plans.subscriptions, { count: p.subscriptions_count })}</Link>
          </span>
        }
        actions={<PlanActiveAction planId={p.id} active={p.is_active} />}
      />
      <Flash value={param(await searchParams, "flash")} t={t} />
      <PlanForm plan={p} catalogue={list.data.features_catalogue} />
    </div>
  );
}
