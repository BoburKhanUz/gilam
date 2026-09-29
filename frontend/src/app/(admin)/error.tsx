"use client";

import { useEffect } from "react";
import { Alert } from "@/components/Alert";
import { useT } from "@/components/I18nProvider";
import { RetryButton } from "@/components/RetryButton";

/** Unexpected rendering failure (API failures are shown by the pages themselves). */
export default function AdminError({ error }: { error: Error & { digest?: string } }) {
  const { t } = useT();
  useEffect(() => {
    // The digest links to the server log; no message or stack is shown.
    if (error.digest) console.warn("render error", error.digest);
  }, [error.digest]);
  return (
    <div className="stack" data-testid="render-error">
      <Alert kind="error" title={t.errors.title}>
        {t.errors.server}
      </Alert>
      <div>
        <RetryButton label={t.common.retry} pendingLabel={t.common.loading} />
      </div>
    </div>
  );
}
