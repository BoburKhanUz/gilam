import { Skeleton } from "@/components/Page";
import { getDictionary } from "@/lib/i18n/server";

export default async function Loading() {
  const { t } = await getDictionary();
  return <Skeleton label={t.common.loading} lines={8} />;
}
