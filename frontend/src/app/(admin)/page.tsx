import type { Metadata } from "next";
import Link from "next/link";
import { Ban, Building, CircleX, FilePlusCorner, Users, Wallet } from "lucide-react";
import { BarChart } from "@/components/BarChart";
import { StateBadge } from "@/components/Badges";
import { ErrorState, PageHeader } from "@/components/Page";
import { PeriodFilter } from "@/components/PeriodFilter";
import { apiGet } from "@/lib/api";
import { day, groupDigits, money, monthLabel } from "@/lib/format";
import { fmt } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import { param, periodQuery, type SearchParams } from "@/lib/params";
import { SUBSCRIPTION_STATES, type PlatformDashboard } from "@/lib/types";
import styles from "./dashboard.module.css";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.dashboard.title };
}

export default async function DashboardPage({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const { t } = await getDictionary();
  const query = periodQuery(params);
  const result = await apiGet<{ dashboard: PlatformDashboard }>("/admin/dashboard", query);

  if (!result.ok) {
    return (
      <div className="stack-lg">
        <PageHeader title={t.dashboard.title} />
        <PeriodFilter action="/" period={param(params, "period") || "month"} date={param(params, "date")} from={param(params, "from")} to={param(params, "to")} />
        <ErrorState failure={result} t={t} />
      </div>
    );
  }

  const d = result.data.dashboard;
  const p = d.period;
  const nav = (range: { from: string; to: string } | null) =>
    range ? (p.type === "custom" ? `/?period=custom&from=${range.from}&to=${range.to}` : `/?period=${p.type}&date=${range.from}`) : null;
  const prev = nav(p.previous);
  const next = nav(p.next);

  return (
    <div className="stack-lg">
      <PageHeader title={t.dashboard.title} />
      <PeriodFilter action="/" period={p.type} date={param(params, "date")} from={p.from} to={p.to} />

      <section aria-labelledby="period-figures" className="stack">
        <div className="spread">
          <h2 id="period-figures">
            {t.dashboard.periodFigures}: <span data-testid="period-range">{fmt(t.periods.range, { from: day(p.from), to: day(p.to) })}</span>{" "}
            <span className="muted">({t.periods.timezone})</span>
          </h2>
          <div className="row">
            {prev && (
              <Link className="btn btn-sm" href={prev}>
                {t.periods.previous}
              </Link>
            )}
            {next && (
              <Link className="btn btn-sm" href={next}>
                {t.periods.next}
              </Link>
            )}
          </div>
        </div>
        <div className="grid">
          <Stat icon={<Wallet size={18} />} label={t.dashboard.paymentsReceived} value={money(d.payments_received.amount, t)} sub={fmt(t.dashboard.paymentsCount, { count: d.payments_received.count })} hint={t.dashboard.paymentsReceivedHint} testId="stat-payments" />
          <Stat icon={<FilePlusCorner size={18} />} label={t.dashboard.newSubscriptions} value={groupDigits(d.new_subscriptions)} testId="stat-new" />
          <Stat icon={<Ban size={18} />} label={t.dashboard.cancellations} value={groupDigits(d.cancellations)} testId="stat-cancellations" />
          <Stat icon={<CircleX size={18} />} label={t.dashboard.expirations} value={groupDigits(d.expirations)} testId="stat-expirations" />
        </div>
      </section>

      <section aria-labelledby="now-figures" className="grid">
        <h2 id="now-figures" className="visually-hidden">
          {t.dashboard.factories}
        </h2>
        <Stat
          icon={<Building size={18} />}
          label={t.dashboard.factoriesTotal}
          value={groupDigits(d.factories.total)}
          sub={`${t.dashboard.factoriesActive}: ${d.factories.active} · ${t.dashboard.factoriesSuspended}: ${d.factories.suspended}`}
          testId="stat-factories"
        />
        <Stat
          icon={<Users size={18} />}
          label={t.dashboard.employeesTotal}
          value={groupDigits(d.employees.total)}
          sub={`${t.dashboard.atLimit}: ${d.employees.factories_at_limit}`}
          testId="stat-employees"
        />
      </section>

      <div className="grid-2">
        <section className="card" aria-labelledby="states-title">
          <h2 id="states-title">{t.dashboard.subscriptions}</h2>
          <p className="muted">{t.dashboard.subscriptionsHint}</p>
          <ul className={styles.states} data-testid="state-counts">
            {SUBSCRIPTION_STATES.map((s) => (
              <li key={s}>
                <StateBadge state={s} t={t} />
                <span className="num" data-state-count={s}>
                  {d.subscriptions[s] ?? 0}
                </span>
              </li>
            ))}
          </ul>
        </section>

        <section className="card" aria-labelledby="plans-title">
          <h2 id="plans-title">{t.dashboard.plans}</h2>
          {d.plans.length === 0 ? (
            <p className="muted">{t.dashboard.plansEmpty}</p>
          ) : (
            <table className="table">
              <thead>
                <tr>
                  <th scope="col">{t.factories.colPlan}</th>
                  <th scope="col" className="num">
                    {t.dashboard.factories}
                  </th>
                </tr>
              </thead>
              <tbody>
                {d.plans.map((row) => (
                  <tr key={row.plan.id}>
                    <th scope="row">
                      <Link href={`/factories?plan_id=${row.plan.id}`}>{row.plan.name}</Link> <code className="muted">{row.plan.code}</code>
                    </th>
                    <td className="num">{row.factories}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </section>
      </div>

      <section className="card" aria-labelledby="by-month-title">
        <h2 id="by-month-title">{t.dashboard.byMonth}</h2>
        {d.payments_by_month.every((m) => m.count === 0) ? (
          <p className="muted">{t.dashboard.byMonthEmpty}</p>
        ) : (
          <BarChart
            caption={t.dashboard.byMonth}
            labelHeader={t.periods.month}
            valueHeader={t.dashboard.paymentsReceived}
            bars={d.payments_by_month.map((m) => ({
              key: m.month,
              label: monthLabel(m.month, t),
              value: m.amount,
              description: fmt(t.dashboard.chartLabel, { month: monthLabel(m.month, t), amount: money(m.amount, t), count: m.count }),
            }))}
          />
        )}
      </section>
    </div>
  );
}

function Stat({ icon, label, value, sub, hint, testId }: { icon: React.ReactNode; label: string; value: string; sub?: string; hint?: string; testId?: string }) {
  return (
    <div className={`card ${styles.stat}`} data-testid={testId}>
      <div className={styles.statLabel}>
        <span aria-hidden="true">{icon}</span>
        {label}
      </div>
      <div className={styles.statValue}>{value}</div>
      {sub && <div className="muted">{sub}</div>}
      {hint && <div className={styles.hint}>{hint}</div>}
    </div>
  );
}
