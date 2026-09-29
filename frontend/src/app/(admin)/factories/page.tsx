import type { Metadata } from "next";
import Link from "next/link";
import { Plus } from "lucide-react";
import { ReadOnlyBadge, StateBadge, StatusBadge } from "@/components/Badges";
import { FilterBar } from "@/components/FilterBar";
import { EmptyState, ErrorState, PageHeader, Pagination, TableRegion } from "@/components/Page";
import { apiGet } from "@/lib/api";
import { fmt } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import { pageParam, param, type SearchParams } from "@/lib/params";
import type { AdminFactory, SubscriptionPlan } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.factories.title };
}

export default async function FactoriesPage({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const { t } = await getDictionary();
  const search = param(params, "search");
  const status = ["active", "suspended"].includes(param(params, "status")) ? param(params, "status") : "";
  const planId = /^\d+$/.test(param(params, "plan_id")) ? param(params, "plan_id") : "";
  const page = pageParam(params);

  const [list, plans] = await Promise.all([
    apiGet<{ items: AdminFactory[] }>("/admin/factories", { search, status, plan_id: planId, page, per_page: 20 }),
    apiGet<{ plans: SubscriptionPlan[] }>("/admin/subscription-plans"),
  ]);
  const filtered = Boolean(search || status || planId);

  return (
    <div className="stack-lg">
      <PageHeader
        title={t.factories.title}
        actions={
          <Link href="/factories/new" className="btn btn-primary">
            <Plus size={16} aria-hidden="true" />
            {t.factories.new}
          </Link>
        }
      />

      <FilterBar action="/factories" label={t.factories.title} clearHref="/factories" applyLabel={t.common.search} clearLabel={t.common.clearFilters} active={filtered}>
        <div className="field field-grow">
          <label htmlFor="search">{t.factories.searchLabel}</label>
          <input id="search" name="search" type="search" className="input" defaultValue={search} placeholder={t.factories.searchPlaceholder} maxLength={100} />
        </div>
        <div className="field">
          <label htmlFor="status">{t.factories.statusFilter}</label>
          <select id="status" name="status" className="select" defaultValue={status}>
            <option value="">{t.common.all}</option>
            <option value="active">{t.factoryStatus.active}</option>
            <option value="suspended">{t.factoryStatus.suspended}</option>
          </select>
        </div>
        <div className="field">
          <label htmlFor="plan_id">{t.factories.planFilter}</label>
          <select id="plan_id" name="plan_id" className="select" defaultValue={planId} aria-describedby="plan-filter-hint">
            <option value="">{t.common.all}</option>
            {plans.ok &&
              plans.data.plans.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name} ({p.code})
                </option>
              ))}
          </select>
          <span className="hint" id="plan-filter-hint">
            {t.factories.planFilterHint}
          </span>
        </div>
      </FilterBar>

      {!list.ok ? (
        <ErrorState failure={list} t={t} />
      ) : list.data.items.length === 0 ? (
        <EmptyState>{filtered ? t.common.emptyFiltered : t.factories.empty}</EmptyState>
      ) : (
        <>
          <TableRegion label={t.factories.tableCaption}>
            <table className="table" data-testid="factories-table">
              <caption className="visually-hidden">{t.factories.tableCaption}</caption>
              <thead>
                <tr>
                  <th scope="col">{t.factories.colName}</th>
                  <th scope="col">{t.factories.colOwner}</th>
                  <th scope="col">{t.factories.colPlan}</th>
                  <th scope="col">{t.factories.colState}</th>
                  <th scope="col" className="num">
                    {t.factories.colEmployees}
                  </th>
                  <th scope="col">{t.factories.colStatus}</th>
                </tr>
              </thead>
              <tbody>
                {list.data.items.map((f) => {
                  const limit = f.subscription.limits.max_employees;
                  return (
                    <tr key={f.id} data-factory-id={f.id}>
                      <th scope="row">
                        <Link href={`/factories/${f.id}`}>{f.display_name}</Link>
                        <div className="muted">{[f.legal_name, f.city].filter(Boolean).join(" · ")}</div>
                      </th>
                      <td>
                        {f.owner ? (
                          <>
                            {f.owner.name}
                            <div className="muted nowrap">{f.owner.phone ?? f.owner.email}</div>
                          </>
                        ) : (
                          <span className="muted">{t.factories.noOwner}</span>
                        )}
                      </td>
                      <td>{f.subscription.plan ? f.subscription.plan.name : <span className="muted">{t.subscription.noPlan}</span>}</td>
                      <td>
                        <div className="row">
                          <StateBadge state={f.subscription.state} t={t} />
                          {f.subscription.read_only && <ReadOnlyBadge t={t} />}
                        </div>
                      </td>
                      <td className="num">{limit === null || limit === undefined ? `${f.employees_count} / ∞` : fmt(t.factories.employeesOf, { used: f.employees_count, allowed: limit })}</td>
                      <td>
                        <StatusBadge status={f.status} labels={t.factoryStatus} />
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </TableRegion>
          <Pagination meta={list.pagination} path="/factories" query={{ search, status, plan_id: planId }} t={t} />
        </>
      )}
    </div>
  );
}
