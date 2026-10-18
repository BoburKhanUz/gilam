import type { Metadata } from "next";
import { PageHeader } from "@/components/Page";
import { getDictionary } from "@/lib/i18n/server";
import { CustomerSupport } from "./CustomerSupport";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.customers.title };
}

/** Customer support (Phase 16b): look up one customer, reset a forgotten password. */
export default async function CustomersPage() {
  const { t } = await getDictionary();
  return (
    <div className="stack-lg">
      <PageHeader title={t.customers.title} description={t.customers.intro} />
      <CustomerSupport />
    </div>
  );
}
