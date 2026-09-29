import type { Metadata } from "next";
import { FactoryForm } from "@/components/FactoryForm";
import { ErrorState, PageHeader } from "@/components/Page";
import { apiGet } from "@/lib/api";
import { getDictionary } from "@/lib/i18n/server";
import type { SubscriptionPlan } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.factory.createTitle };
}

export default async function NewFactoryPage() {
  const { t } = await getDictionary();
  const plans = await apiGet<{ plans: SubscriptionPlan[] }>("/admin/subscription-plans");
  return (
    <div className="stack-lg">
      <PageHeader title={t.factory.createTitle} description={t.factory.createIntro} back={{ href: "/factories", label: t.factories.title }} />
      {plans.ok ? <FactoryForm plans={plans.data.plans} /> : <ErrorState failure={plans} t={t} />}
    </div>
  );
}
