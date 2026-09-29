import Link from "next/link";
import { getDictionary } from "@/lib/i18n/server";

export default async function NotFound() {
  const { t } = await getDictionary();
  return (
    <main className="stack card" data-testid="not-found">
      <h1>{t.errors.notFoundTitle}</h1>
      <p className="muted">{t.errors.notFoundBody}</p>
      <p>
        <Link href="/">{t.errors.toDashboard}</Link>
      </p>
    </main>
  );
}
