import type { Instrumentation } from "next";

/**
 * Server errors — Server Components, Server Actions, route handlers, the
 * proxy — to GlitchTip (Phase 16c; src/lib/error-report.ts). Next.js has
 * logged the error already; redirects and notFound() never arrive here.
 * The request's headers (the session cookie among them) are not passed on.
 */
export const onRequestError: Instrumentation.onRequestError = async (error, request, context) => {
  if (process.env.NEXT_RUNTIME !== "nodejs") return;
  const { sendErrorReport } = await import("./lib/error-report");
  await sendErrorReport({ error, kind: context.routeType, method: request.method, path: request.path, route: context.routePath });
};
