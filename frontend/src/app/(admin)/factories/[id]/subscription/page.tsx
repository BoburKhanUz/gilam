import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { EmptyState, ErrorState, PageHeader, TableRegion } from "@/components/Page";
import { SubscriptionSummary } from "@/components/SubscriptionSummary";
import { apiGet } from "@/lib/api";
import { date, dateTime, money } from "@/lib/format";
import { fmt } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import type { AdminFactory, SubscriptionOverview, SubscriptionPlan } from "@/lib/types";
import { SubscriptionActions } from "./SubscriptionActions";

type Params = Promise<{ id: string }>;

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.subscription.title };
}

const RUNNING = ["trialing", "active", "past_due"];

export default async function SubscriptionPage({ params }: { params: Params }) {
  const { id } = await params;
  if (!/^[1-9]\d{0,18}$/.test(id)) notFound();
  const { t } = await getDictionary();
  const [factory, overview, plans] = await Promise.all([
    apiGet<{ factory: AdminFactory }>(`/admin/factories/${id}`),
    apiGet<SubscriptionOverview>(`/admin/factories/${id}/subscription`),
    apiGet<{ plans: SubscriptionPlan[] }>("/admin/subscription-plans"),
  ]);
  if ((!factory.ok && factory.status === 404) || (!overview.ok && overview.status === 404)) notFound();
  const name = factory.ok ? factory.data.factory.display_name : `#${id}`;
  const back = { href: `/factories/${id}`, label: name };

  const failed = !overview.ok ? overview : !plans.ok ? plans : null;
  if (failed || !overview.ok || !plans.ok) {
    return (
      <div className="stack-lg">
        <PageHeader title={`${t.subscription.title} — ${name}`} back={back} />
        {failed && <ErrorState failure={failed} t={t} />}
      </div>
    );
  }

  const o = overview.data;
  const s = o.subscription;
  const usage = o.usage.max_employees;

  return (
    <div className="stack-lg">
      <PageHeader title={`${t.subscription.title} — ${name}`} back={back} />

      <div className="grid-2">
        <section className="card" aria-labelledby="state-title">
          <h2 id="state-title">{t.subscription.state}</h2>
          <SubscriptionSummary s={s} t={t} employees={usage ? { used: usage.used, allowed: usage.allowed } : undefined} />
        </section>
        <section className="card stack" aria-labelledby="term-title">
          <h2 id="term-title">{t.subscription.plan}</h2>
          <dl className="dl">
            <dt>{t.subscription.price}</dt>
            <dd>{s.price !== null && s.billing_interval ? fmt(t.perInterval[s.billing_interval], { price: money(s.price, t) }) : t.common.none}</dd>
            <dt>{t.subscription.periodStart}</dt>
            <dd>{date(s.current_period_starts_at)}</dd>
            <dt>{t.subscription.periodEnd}</dt>
            <dd>{date(s.current_period_ends_at)}</dd>
          </dl>
          <SubscriptionActions
            factoryId={Number(id)}
            plans={plans.data.plans}
            currentPlanId={s.plan?.id ?? null}
            running={RUNNING.includes(s.state)}
            hasHistory={o.history.length > 0}
            cancelAtPeriodEnd={s.cancel_at_period_end}
          />
          {!RUNNING.includes(s.state) && <p className="muted">{t.subscription.noLiveTerm}</p>}
        </section>
      </div>

      <section aria-labelledby="payments-title" className="stack">
        <h2 id="payments-title">{t.subscription.payments}</h2>
        {o.payments.length === 0 ? (
          <EmptyState>{t.subscription.paymentsEmpty}</EmptyState>
        ) : (
          <TableRegion label={t.subscription.payments}>
            <table className="table" data-testid="subscription-payments">
              <caption className="visually-hidden">{t.subscription.payments}</caption>
              <thead>
                <tr>
                  <th scope="col">{t.subscription.colPaidAt}</th>
                  <th scope="col" className="num">
                    {t.subscription.colAmount}
                  </th>
                  <th scope="col">{t.subscription.colMethod}</th>
                  <th scope="col">{t.subscription.colReference}</th>
                  <th scope="col">{t.subscription.colPeriod}</th>
                  <th scope="col">{t.subscription.colNotes}</th>
                </tr>
              </thead>
              <tbody>
                {o.payments.map((p) => (
                  <tr key={p.id}>
                    <th scope="row" className="nowrap">
                      {dateTime(p.paid_at)}
                    </th>
                    <td className="num">{money(p.amount, t)}</td>
                    <td>{t.methods[p.method] ?? p.method}</td>
                    <td>{p.reference ?? t.common.none}</td>
                    <td className="nowrap">
                      {date(p.period_starts_at)} — {date(p.period_ends_at)}
                    </td>
                    <td>{p.notes ?? t.common.none}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </TableRegion>
        )}
      </section>

      <section aria-labelledby="history-title" className="stack">
        <h2 id="history-title">{t.subscription.history}</h2>
        {o.history.length === 0 ? (
          <EmptyState>{t.states.none}</EmptyState>
        ) : (
          <TableRegion label={t.subscription.history}>
            <table className="table" data-testid="subscription-history">
              <caption className="visually-hidden">{t.subscription.history}</caption>
              <thead>
                <tr>
                  <th scope="col">{t.subscription.plan}</th>
                  <th scope="col">{t.subscription.historyStatus}</th>
                  <th scope="col" className="num">
                    {t.subscription.price}
                  </th>
                  <th scope="col">{t.subscription.periodStart}</th>
                  <th scope="col">{t.subscription.periodEnd}</th>
                  <th scope="col">{t.subscription.colCancelled}</th>
                  <th scope="col">{t.subscription.colCreated}</th>
                </tr>
              </thead>
              <tbody>
                {o.history.map((h) => (
                  <tr key={h.id}>
                    <th scope="row">{h.plan ? `${h.plan.name} (${h.plan.code})` : t.subscription.noPlan}</th>
                    <td>
                      <span data-stored-status={h.status}>{(t.states as Record<string, string>)[h.status] ?? h.status}</span>
                      {h.cancel_at_period_end && <div className="muted">{t.subscription.cancelAtPeriodEnd}</div>}
                    </td>
                    <td className="num">{fmt(t.perInterval[h.billing_interval], { price: money(h.price, t) })}</td>
                    <td className="nowrap">{date(h.current_period_starts_at)}</td>
                    <td className="nowrap">{date(h.current_period_ends_at)}</td>
                    <td className="nowrap">{date(h.cancelled_at)}</td>
                    <td className="nowrap">{date(h.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </TableRegion>
        )}
      </section>
    </div>
  );
}
