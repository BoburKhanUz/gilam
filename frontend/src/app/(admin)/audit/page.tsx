import type { Metadata } from "next";
import Link from "next/link";
import { EyeOff, X } from "lucide-react";
import { FilterBar } from "@/components/FilterBar";
import { EmptyState, ErrorState, PageHeader, Pagination, TableRegion } from "@/components/Page";
import { PeriodFields } from "@/components/PeriodFilter";
import { apiGet } from "@/lib/api";
import { dateTime } from "@/lib/format";
import type { Dictionary } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import { pageParam, param, periodQuery, type SearchParams } from "@/lib/params";
import type { PlatformAuditLog } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.audit.title };
}

type AuditList = { items: PlatformAuditLog[]; actions: { action: string; scope: "platform" | "factory" }[] };

/** Where an entry's subject lives in this app, if anywhere. */
function subjectHref(e: PlatformAuditLog): string | null {
  if (!e.subject_id) return null;
  switch (e.subject_type) {
    case "factory":
      return `/factories/${e.subject_id}`;
    case "subscription_plan":
      return `/plans/${e.subject_id}`;
    case "subscription":
    case "subscription_payment":
      return e.factory ? `/factories/${e.factory.id}/subscription` : null;
    case "user":
      return e.factory && e.scope === "platform" ? `/factories/${e.factory.id}` : null;
    default:
      return null;
  }
}

function actorLabel(e: PlatformAuditLog, t: Dictionary): string {
  if (!e.actor) return t.audit.system;
  const role = e.actor.role ? ((t.roles as Record<string, string>)[e.actor.role] ?? e.actor.role) : "";
  return e.actor.name ? `${e.actor.name} (${role})` : `${role} #${e.actor.id}`;
}

export default async function AuditPage({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const { t } = await getDictionary();
  const period = periodQuery(params);
  const scope = ["platform", "factory"].includes(param(params, "scope")) ? param(params, "scope") : "";
  const action = /^[a-z_]+\.[a-z_]+$/.test(param(params, "action")) ? param(params, "action") : "";
  const factoryId = /^\d+$/.test(param(params, "factory_id")) ? param(params, "factory_id") : "";
  const page = pageParam(params);
  const query = { ...period, scope, action, factory_id: factoryId };

  const list = await apiGet<AuditList>("/admin/audit-logs", { ...query, page, per_page: 30 });
  const filtered = Boolean(period.period || scope || action || factoryId);
  const factoryName = list.ok ? list.data.items.find((e) => String(e.factory?.id) === factoryId)?.factory?.display_name : undefined;
  const withoutFactory = new URLSearchParams(Object.entries({ ...query, factory_id: "" }).filter(([, v]) => v) as [string, string][]).toString();

  return (
    <div className="stack-lg">
      <PageHeader title={t.audit.title} description={t.audit.intro} />

      <FilterBar action="/audit" label={t.audit.title} clearHref="/audit" applyLabel={t.common.apply} clearLabel={t.common.clearFilters} active={filtered}>
        {factoryId && <input type="hidden" name="factory_id" value={factoryId} />}
        <div className="field">
          <label htmlFor="scope">{t.audit.scopeFilter}</label>
          <select id="scope" name="scope" className="select" defaultValue={scope}>
            <option value="">{t.common.all}</option>
            <option value="platform">{t.audit.scopePlatform}</option>
            <option value="factory">{t.audit.scopeFactory}</option>
          </select>
        </div>
        <div className="field field-grow">
          <label htmlFor="action">{t.audit.actionFilter}</label>
          <select id="action" name="action" className="select" defaultValue={action}>
            <option value="">{t.common.all}</option>
            {list.ok &&
              (["platform", "factory"] as const).map((s) => (
                <optgroup key={s} label={s === "platform" ? t.audit.scopePlatform : t.audit.scopeFactory}>
                  {list.data.actions
                    .filter((a) => a.scope === s)
                    .map((a) => (
                      <option key={a.action} value={a.action}>
                        {a.action}
                      </option>
                    ))}
                </optgroup>
              ))}
          </select>
        </div>
        <PeriodFields period={period.period ?? ""} date={period.date} from={period.from} to={period.to} allowAll />
      </FilterBar>

      {factoryId && (
        <p className="row">
          <span className="badge badge-info">
            {t.payments.factoryFilter}: {factoryName ?? `#${factoryId}`}
          </span>
          <Link href={withoutFactory ? `/audit?${withoutFactory}` : "/audit"} className="btn btn-sm btn-ghost">
            <X size={16} aria-hidden="true" />
            {t.payments.clearFactory}
          </Link>
        </p>
      )}

      {!list.ok ? (
        <ErrorState failure={list} t={t} />
      ) : list.data.items.length === 0 ? (
        <EmptyState>{filtered ? t.common.emptyFiltered : t.audit.empty}</EmptyState>
      ) : (
        <>
          <TableRegion label={t.audit.tableCaption}>
            <table className="table" data-testid="audit-table">
              <caption className="visually-hidden">{t.audit.tableCaption}</caption>
              <thead>
                <tr>
                  <th scope="col">{t.audit.colTime}</th>
                  <th scope="col">{t.audit.colAction}</th>
                  <th scope="col">{t.audit.colFactory}</th>
                  <th scope="col">{t.audit.colActor}</th>
                  <th scope="col">{t.audit.colSubject}</th>
                  <th scope="col">{t.audit.colDetails}</th>
                </tr>
              </thead>
              <tbody>
                {list.data.items.map((e) => {
                  const href = subjectHref(e);
                  const subject = e.subject_type ? `${e.subject_type} #${e.subject_id ?? "—"}` : t.common.none;
                  return (
                    <tr key={e.id} data-audit-id={e.id} data-scope={e.scope}>
                      <th scope="row" className="nowrap">
                        {dateTime(e.created_at)}
                      </th>
                      <td>
                        <code>{e.action}</code>
                        <div>
                          <span className={`badge ${e.scope === "platform" ? "badge-info" : "badge-neutral"}`}>{e.scope === "platform" ? t.audit.platformScope : t.audit.factoryScope}</span>
                        </div>
                      </td>
                      <td>{e.factory ? <Link href={`/factories/${e.factory.id}`}>{e.factory.display_name}</Link> : t.common.none}</td>
                      <td>{actorLabel(e, t)}</td>
                      <td>{href ? <Link href={href}>{subject}</Link> : subject}</td>
                      <td className="audit-details">
                        {e.details_withheld ? (
                          <span className="badge badge-neutral" title={t.audit.withheldHint}>
                            <EyeOff size={14} aria-hidden="true" />
                            {t.audit.withheld}
                          </span>
                        ) : e.metadata && Object.keys(e.metadata).length > 0 ? (
                          <details>
                            <summary>{t.audit.showDetails}</summary>
                            <pre>{JSON.stringify(e.metadata, null, 2)}</pre>
                            {e.request_id && (
                              <p className="muted">
                                {t.audit.requestId}: <code>{e.request_id}</code>
                              </p>
                            )}
                          </details>
                        ) : (
                          t.audit.noDetails
                        )}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </TableRegion>
          <Pagination meta={list.pagination} path="/audit" query={query} t={t} />
        </>
      )}
    </div>
  );
}
