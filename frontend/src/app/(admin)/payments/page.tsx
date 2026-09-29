import type { Metadata } from "next";
import Link from "next/link";
import { X } from "lucide-react";
import { FilterBar } from "@/components/FilterBar";
import { EmptyState, ErrorState, PageHeader, Pagination, TableRegion } from "@/components/Page";
import { PeriodFields } from "@/components/PeriodFilter";
import { apiGet } from "@/lib/api";
import { date, dateTime, day, money } from "@/lib/format";
import { fmt } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import { pageParam, param, periodQuery, type SearchParams } from "@/lib/params";
import { PAYMENT_METHODS, type PaymentTotals, type PlatformSubscriptionPayment, type ReportPeriod, type SubscriptionPlan } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.payments.title };
}

export default async function PaymentsPage({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const { t } = await getDictionary();
  const period = periodQuery(params);
  const planId = /^(none|\d+)$/.test(param(params, "plan_id")) ? param(params, "plan_id") : "";
  const method = (PAYMENT_METHODS as string[]).includes(param(params, "method")) ? param(params, "method") : "";
  const factoryId = /^\d+$/.test(param(params, "factory_id")) ? param(params, "factory_id") : "";
  const page = pageParam(params);

  const [list, plans] = await Promise.all([
    apiGet<{ items: PlatformSubscriptionPayment[]; totals: PaymentTotals; period: ReportPeriod | null }>("/admin/subscription-payments", {
      ...period,
      plan_id: planId,
      method,
      factory_id: factoryId,
      page,
      per_page: 25,
    }),
    apiGet<{ plans: SubscriptionPlan[] }>("/admin/subscription-plans"),
  ]);
  const query = { ...period, plan_id: planId, method, factory_id: factoryId };
  const filtered = Boolean(period.period || planId || method || factoryId);
  const factoryName = list.ok ? list.data.items.find((p) => String(p.factory?.id) === factoryId)?.factory?.display_name : undefined;
  const withoutFactory = new URLSearchParams(Object.entries({ ...query, factory_id: "" }).filter(([, v]) => v) as [string, string][]).toString();

  return (
    <div className="stack-lg">
      <PageHeader title={t.payments.title} description={t.payments.intro} />

      <FilterBar action="/payments" label={t.payments.title} clearHref="/payments" applyLabel={t.common.apply} clearLabel={t.common.clearFilters} active={filtered}>
        {factoryId && <input type="hidden" name="factory_id" value={factoryId} />}
        <PeriodFields period={period.period ?? ""} date={period.date} from={period.from} to={period.to} allowAll />
        <div className="field">
          <label htmlFor="plan_id">{t.payments.planFilter}</label>
          <select id="plan_id" name="plan_id" className="select" defaultValue={planId}>
            <option value="">{t.common.all}</option>
            {plans.ok &&
              plans.data.plans.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name} ({p.code})
                </option>
              ))}
            <option value="none">{t.payments.planNotRecorded}</option>
          </select>
        </div>
        <div className="field">
          <label htmlFor="method">{t.payments.methodFilter}</label>
          <select id="method" name="method" className="select" defaultValue={method}>
            <option value="">{t.common.all}</option>
            {PAYMENT_METHODS.map((m) => (
              <option key={m} value={m}>
                {t.methods[m]}
              </option>
            ))}
          </select>
        </div>
      </FilterBar>

      {factoryId && (
        <p className="row">
          <span className="badge badge-info">
            {t.payments.factoryFilter}: {factoryName ?? `#${factoryId}`}
          </span>
          <Link href={withoutFactory ? `/payments?${withoutFactory}` : "/payments"} className="btn btn-sm btn-ghost">
            <X size={16} aria-hidden="true" />
            {t.payments.clearFactory}
          </Link>
        </p>
      )}

      {!list.ok ? (
        <ErrorState failure={list} t={t} />
      ) : (
        <>
          <section className="grid" aria-label={t.payments.totals}>
            <div className="card" data-testid="payments-total">
              <h2 className="muted">{t.payments.totals}</h2>
              <p className="stat-value">{money(list.data.totals.amount, t)}</p>
              <p className="muted">
                {fmt(t.payments.count, { count: list.data.totals.count })}
                {list.data.period && ` · ${fmt(t.periods.range, { from: day(list.data.period.from), to: day(list.data.period.to) })}`}
              </p>
            </div>
            <div className="card">
              <h2 className="muted">{t.payments.byPlan}</h2>
              <ul className="plain-list totals-list" data-testid="totals-by-plan">
                {list.data.totals.by_plan.map((row) => (
                  <li key={row.plan?.id ?? "none"}>
                    <span>{row.plan ? row.plan.name : <em title={t.payments.planNotRecordedHint}>{t.payments.planNotRecorded}</em>}</span>
                    <strong className="num">{money(row.amount, t)}</strong>
                  </li>
                ))}
              </ul>
            </div>
            <div className="card">
              <h2 className="muted">{t.payments.byMethod}</h2>
              <ul className="plain-list totals-list" data-testid="totals-by-method">
                {list.data.totals.by_method.map((row) => (
                  <li key={row.method}>
                    <span>{t.methods[row.method] ?? row.method}</span>
                    <strong className="num">{money(row.amount, t)}</strong>
                  </li>
                ))}
              </ul>
            </div>
          </section>

          {list.data.items.length === 0 ? (
            <EmptyState>{filtered ? t.common.emptyFiltered : t.payments.empty}</EmptyState>
          ) : (
            <>
              <TableRegion label={t.payments.tableCaption}>
                <table className="table" data-testid="payments-table">
                  <caption className="visually-hidden">{t.payments.tableCaption}</caption>
                  <thead>
                    <tr>
                      <th scope="col">{t.subscription.colPaidAt}</th>
                      <th scope="col">{t.payments.colFactory}</th>
                      <th scope="col">{t.payments.colPlan}</th>
                      <th scope="col" className="num">
                        {t.subscription.colAmount}
                      </th>
                      <th scope="col">{t.subscription.colMethod}</th>
                      <th scope="col">{t.subscription.colPeriod}</th>
                      <th scope="col">{t.subscription.colRecordedBy}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {list.data.items.map((p) => (
                      <tr key={p.id}>
                        <th scope="row" className="nowrap">
                          {dateTime(p.paid_at)}
                        </th>
                        <td>{p.factory ? <Link href={`/factories/${p.factory.id}/subscription`}>{p.factory.display_name}</Link> : t.common.none}</td>
                        <td>{p.plan ? p.plan.name : <span className="muted" title={t.payments.planNotRecordedHint}>{t.payments.planNotRecorded}</span>}</td>
                        <td className="num">{money(p.amount, t)}</td>
                        <td>
                          {t.methods[p.method] ?? p.method}
                          {p.reference && <div className="muted">{p.reference}</div>}
                        </td>
                        <td className="nowrap">
                          {date(p.period_starts_at)} — {date(p.period_ends_at)}
                        </td>
                        <td>{p.recorded_by_name ?? t.common.none}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </TableRegion>
              <Pagination meta={list.pagination} path="/payments" query={query} t={t} />
            </>
          )}
        </>
      )}
    </div>
  );
}
