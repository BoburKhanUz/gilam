import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { ErrorState, PageHeader } from "@/components/Page";
import { apiGet } from "@/lib/api";
import { getDictionary } from "@/lib/i18n/server";
import type { AdminFactory } from "@/lib/types";
import { OwnerForm } from "./OwnerForm";

type Params = Promise<{ id: string }>;

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.owner.editTitle };
}

export default async function EditOwnerPage({ params }: { params: Params }) {
  const { id } = await params;
  if (!/^[1-9]\d{0,18}$/.test(id)) notFound();
  const { t } = await getDictionary();
  const result = await apiGet<{ factory: AdminFactory }>(`/admin/factories/${id}`);
  if (!result.ok && result.status === 404) notFound();
  if (result.ok && !result.data.factory.owner) notFound();
  return (
    <div className="stack-lg">
      <PageHeader title={t.owner.editTitle} description={result.ok ? result.data.factory.display_name : undefined} back={{ href: `/factories/${id}`, label: t.factory.profile }} />
      {result.ok ? <OwnerForm owner={result.data.factory.owner!} factoryId={result.data.factory.id} /> : <ErrorState failure={result} t={t} />}
    </div>
  );
}
