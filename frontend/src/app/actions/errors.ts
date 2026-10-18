"use server";

import { sendErrorReport } from "@/lib/error-report";
import { getSession } from "@/lib/session";

const text = (value: unknown, max: number) => (typeof value === "string" ? value.slice(0, max) : "");

/**
 * A rendering error in the browser, from the (admin) error boundary
 * (Phase 16c). Sent on from the server, so the browser talks to no other
 * host (CSP connect-src 'self'); only for a signed-in Super Admin, and
 * bounded like every report (src/lib/error-report.ts). Errors with a digest
 * happened on the server and were reported there.
 */
export async function reportClientError(report: { name?: unknown; message?: unknown; stack?: unknown; path?: unknown }): Promise<void> {
  if ((await getSession()) === null) return;
  const error = new Error(text(report.message, 1000));
  error.name = text(report.name, 100) || "Error";
  error.stack = text(report.stack, 10_000);
  const path = text(report.path, 500);
  await sendErrorReport({ error, kind: "client", method: "GET", path: path.startsWith("/") ? path : undefined });
}
