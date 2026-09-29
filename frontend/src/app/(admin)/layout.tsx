import { redirect } from "next/navigation";
import { Shell } from "@/components/Shell";
import { getDictionary } from "@/lib/i18n/server";
import { getSession } from "@/lib/session";

/** Every admin page: a valid sealed session or the login page. */
export default async function AdminLayout({ children }: { children: React.ReactNode }) {
  const session = await getSession();
  if (!session) redirect("/login");
  const { t } = await getDictionary();
  return (
    <Shell t={t} userName={session.user.name}>
      {children}
    </Shell>
  );
}
