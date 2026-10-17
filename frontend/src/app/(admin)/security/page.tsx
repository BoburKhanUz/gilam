import type { Metadata } from "next";
import { Alert } from "@/components/Alert";
import { ErrorState, PageHeader } from "@/components/Page";
import { apiGet } from "@/lib/api";
import { getDictionary } from "@/lib/i18n/server";
import type { TwoFactorStatus } from "@/lib/types";
import { TwoFactorPanel } from "./TwoFactorPanel";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.security.title };
}

/**
 * The signed-in Super Admin's two-factor authentication (Phase 16b, Q10).
 * Where the server requires it, every other page sends the admin here
 * until it is on (src/lib/api.ts).
 */
export default async function SecurityPage() {
  const { t } = await getDictionary();
  const result = await apiGet<{ two_factor: TwoFactorStatus }>("/auth/two-factor");

  return (
    <div className="stack-lg">
      <PageHeader title={t.security.title} description={t.security.intro} />
      {!result.ok ? (
        <ErrorState failure={result} t={t} />
      ) : (
        <>
          {result.data.two_factor.required && !result.data.two_factor.enabled && (
            <div data-testid="two-factor-required">
              <Alert kind="warning">{t.security.requiredNotice}</Alert>
            </div>
          )}
          <TwoFactorPanel status={result.data.two_factor} />
        </>
      )}
    </div>
  );
}
