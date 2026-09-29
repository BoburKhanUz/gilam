import type { Metadata } from "next";
import { ErrorState, PageHeader } from "@/components/Page";
import { PlanForm } from "@/components/PlanForm";
import { apiGet } from "@/lib/api";
import { getDictionary } from "@/lib/i18n/server";
import type { FeatureCatalogueEntry, SubscriptionPlan } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.plans.createTitle };
}

export default async function NewPlanPage() {
  const { t } = await getDictionary();
  const result = await apiGet<{ plans: SubscriptionPlan[]; features_catalogue: FeatureCatalogueEntry[] }>("/admin/subscription-plans");
  return (
    <div className="stack-lg">
      <PageHeader title={t.plans.createTitle} back={{ href: "/plans", label: t.plans.title }} />
      {result.ok ? <PlanForm catalogue={result.data.features_catalogue} /> : <ErrorState failure={result} t={t} />}
    </div>
  );
}
