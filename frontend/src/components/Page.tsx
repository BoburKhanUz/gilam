import Link from "next/link";
import { ArrowLeft, ChevronLeft, ChevronRight, Inbox } from "lucide-react";
import { describeFailure } from "@/lib/errors";
import type { ApiFailure, Pagination as PaginationMeta } from "@/lib/http";
import { fmt, type Dictionary } from "@/lib/i18n";
import { Alert } from "./Alert";
import { RetryButton } from "./RetryButton";

export function PageHeader({ title, description, actions, back }: { title: string; description?: React.ReactNode; actions?: React.ReactNode; back?: { href: string; label: string } }) {
  return (
    <header className="page-header">
      {back && (
        <Link href={back.href} className="back-link">
          <ArrowLeft size={16} aria-hidden="true" />
          {back.label}
        </Link>
      )}
      <div className="spread">
        <h1>{title}</h1>
        {actions && <div className="row">{actions}</div>}
      </div>
      {description && <p className="muted">{description}</p>}
    </header>
  );
}

/** Failed load: localized reason, the server's text as detail, and a retry. */
export function ErrorState({ failure, t, codes }: { failure: ApiFailure; t: Dictionary; codes?: Record<string, string> }) {
  const d = describeFailure(failure, t, codes);
  // A load refused with 422 (e.g. an invalid period): the API's field messages say why.
  const detail = d.detail ?? (Object.values(failure.errors).flat().join(" ") || null);
  return (
    <div className="stack" data-testid="error-state">
      <Alert kind="error" title={t.errors.title} detail={detail ? `${t.errors.serverSaid}: ${detail}` : null}>
        {d.message}
      </Alert>
      {failure.status !== 403 && failure.status !== 404 && (
        <div>
          <RetryButton label={t.common.retry} pendingLabel={t.common.loading} />
        </div>
      )}
    </div>
  );
}

export function EmptyState({ children }: { children: React.ReactNode }) {
  return (
    <div className="card empty" role="status" data-testid="empty-state">
      <Inbox size={20} aria-hidden="true" />
      <span>{children}</span>
    </div>
  );
}

/** Server-side pagination links (keeps the current filters). */
export function Pagination({ meta, path, query, t }: { meta: PaginationMeta | null; path: string; query: Record<string, string | undefined>; t: Dictionary }) {
  if (!meta) return null;
  const href = (page: number) => {
    const params = new URLSearchParams();
    for (const [k, v] of Object.entries(query)) if (v && k !== "page") params.set(k, v);
    if (page > 1) params.set("page", String(page));
    const qs = params.toString();
    return qs ? `${path}?${qs}` : path;
  };
  const { current_page: page, last_page: pages, total } = meta;
  return (
    <nav aria-label={t.common.pagination} className="spread">
      <span className="muted">{fmt(t.common.shown, { total })}</span>
      <div className="row">
        {page > 1 ? (
          <Link className="btn btn-sm" href={href(page - 1)} rel="prev">
            <ChevronLeft size={16} aria-hidden="true" />
            {t.common.previous}
          </Link>
        ) : (
          <span className="btn btn-sm" aria-disabled="true">
            <ChevronLeft size={16} aria-hidden="true" />
            {t.common.previous}
          </span>
        )}
        <span aria-current="page">{fmt(t.common.pageOf, { page, pages: Math.max(pages, 1) })}</span>
        {page < pages ? (
          <Link className="btn btn-sm" href={href(page + 1)} rel="next">
            {t.common.next}
            <ChevronRight size={16} aria-hidden="true" />
          </Link>
        ) : (
          <span className="btn btn-sm" aria-disabled="true">
            {t.common.next}
            <ChevronRight size={16} aria-hidden="true" />
          </span>
        )}
      </div>
    </nav>
  );
}

export function Skeleton({ lines = 6, label }: { lines?: number; label: string }) {
  return (
    <div className="stack" aria-busy="true" role="status" data-testid="loading-state">
      <span className="visually-hidden">{label}</span>
      <span className="skeleton skeleton-title" />
      {Array.from({ length: lines }, (_, i) => (
        <span key={i} className="skeleton skeleton-line" />
      ))}
    </div>
  );
}

/** Table container: scrolls horizontally when needed, reachable and scrollable by keyboard. */
export function TableRegion({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="table-wrap" role="region" aria-label={label} tabIndex={0}>
      {children}
    </div>
  );
}
