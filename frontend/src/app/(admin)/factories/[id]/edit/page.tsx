import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { FactoryForm } from "@/components/FactoryForm";
import { ErrorState, PageHeader } from "@/components/Page";
import { apiGet } from "@/lib/api";
import { getDictionary } from "@/lib/i18n/server";
import type { AdminFactory } from "@/lib/types";

type Params = Promise<{ id: string }>;

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.factory.editTitle };
}

export default async function EditFactoryPage({ params }: { params: Params }) {
  const { id } = await params;
  if (!/^[1-9]\d{0,18}$/.test(id)) notFound();
  const { t } = await getDictionary();
  const result = await apiGet<{ factory: AdminFactory }>(`/admin/factories/${id}`);
  if (!result.ok && result.status === 404) notFound();
  return (
    <div className="stack-lg">
      <PageHeader title={t.factory.editTitle} description={result.ok ? result.data.factory.display_name : undefined} back={{ href: `/factories/${id}`, label: t.factory.profile }} />
      {result.ok ? <FactoryForm factory={result.data.factory} /> : <ErrorState failure={result} t={t} />}
    </div>
  );
}
