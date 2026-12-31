import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { CreditCard, Pencil, Receipt, ScrollText, UserRoundPen } from "lucide-react";
import { StatusBadge } from "@/components/Badges";
import { Flash } from "@/components/Flash";
import { ErrorState, PageHeader } from "@/components/Page";
import { SubscriptionSummary } from "@/components/SubscriptionSummary";
import { apiGet } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { fmt } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import { param, type SearchParams } from "@/lib/params";
import type { AdminFactory } from "@/lib/types";
import { FactoryStatusAction, OwnerStatusAction, ResetPasswordAction } from "./FactoryActions";

type Params = Promise<{ id: string }>;

export async function generateMetadata({ params }: { params: Params }): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: `${t.factory.profile} #${(await params).id}` };
}

export default async function FactoryPage({ params, searchParams }: { params: Params; searchParams: SearchParams }) {
  const { id } = await params;
  if (!/^[1-9]\d{0,18}$/.test(id)) notFound();
  const { t } = await getDictionary();
  const result = await apiGet<{ factory: AdminFactory }>(`/admin/factories/${id}`);
  if (!result.ok && result.status === 404) notFound();
  if (!result.ok) {
    return (
      <div className="stack-lg">
        <PageHeader title={t.factory.profile} back={{ href: "/factories", label: t.factories.title }} />
        <ErrorState failure={result} t={t} />
      </div>
    );
  }

  const f = result.data.factory;
  const flash = param(await searchParams, "flash");
  const limit = f.subscription.limits.max_employees ?? null;
  const yesNo = (v: boolean) => (v ? t.common.yes : t.common.no);

  return (
    <div className="stack-lg">
      <PageHeader
        title={f.display_name}
        back={{ href: "/factories", label: t.factories.title }}
        description={
          <span className="row">
            <StatusBadge status={f.status} labels={t.factoryStatus} />
            <span>{f.legal_name}</span>
          </span>
        }
        actions={
          <>
            <Link href={`/factories/${f.id}/edit`} className="btn">
              <Pencil size={16} aria-hidden="true" />
              {t.factory.edit}
            </Link>
            <FactoryStatusAction factoryId={f.id} status={f.status} />
          </>
        }
      />
      <Flash value={flash} t={t} />

      <div className="grid-2">
        <section className="card" aria-labelledby="sub-title">
          <div className="section-title">
            <h2 id="sub-title">{t.factory.subscription}</h2>
            <Link href={`/factories/${f.id}/subscription`} className="btn btn-sm btn-primary">
              <CreditCard size={16} aria-hidden="true" />
              {t.factory.manageSubscription}
            </Link>
          </div>
          <SubscriptionSummary s={f.subscription} t={t} employees={{ used: f.employees_count, allowed: limit }} />
        </section>

        <section className="card" aria-labelledby="owner-title">
          <div className="section-title">
            <h2 id="owner-title">{t.owner.title}</h2>
            {f.owner && <StatusBadge status={f.owner.status} labels={t.userStatus} />}
          </div>
          {f.owner ? (
            <div className="stack">
              <dl className="dl">
                <dt>{t.owner.fullName}</dt>
                <dd>{f.owner.name}</dd>
                <dt>{t.owner.phone}</dt>
                <dd>{f.owner.phone ?? t.common.none}</dd>
                <dt>{t.owner.email}</dt>
                <dd>{f.owner.email ?? t.common.none}</dd>
                <dt>{t.owner.lastLogin}</dt>
                <dd>{f.owner.last_login_at ? dateTime(f.owner.last_login_at) : t.owner.never}</dd>
              </dl>
              <div className="row">
                <Link href={`/factories/${f.id}/owner`} className="btn btn-sm">
                  <UserRoundPen size={16} aria-hidden="true" />
                  {t.owner.edit}
                </Link>
                <OwnerStatusAction ownerId={f.owner.id} status={f.owner.status} />
                <ResetPasswordAction ownerId={f.owner.id} />
              </div>
            </div>
          ) : (
            <p className="muted">{t.factories.noOwner}</p>
          )}
        </section>
      </div>

      <div className="grid-2">
        <section className="card" aria-labelledby="profile-title">
          <h2 id="profile-title">{t.factory.profile}</h2>
          <dl className="dl">
            <dt>{t.factory.legalName}</dt>
            <dd>{f.legal_name}</dd>
            <dt>{t.factory.displayName}</dt>
            <dd>{f.display_name}</dd>
            <dt>{t.factory.phone}</dt>
            <dd>{f.phone}</dd>
            <dt>{t.factory.secondaryPhone}</dt>
            <dd>{f.secondary_phone ?? t.common.none}</dd>
            <dt>{t.factory.email}</dt>
            <dd>{f.email ?? t.common.none}</dd>
            <dt>{t.factory.addressLine}</dt>
            <dd>{[f.address_line, f.district, f.city].filter(Boolean).join(", ") || t.common.none}</dd>
            <dt>{t.factory.description}</dt>
            <dd>{f.description ?? t.common.none}</dd>
            <dt>{t.factory.createdAt}</dt>
            <dd>{dateTime(f.created_at)}</dd>
          </dl>
        </section>
        <section className="card stack" aria-labelledby="settings-title">
          <h2 id="settings-title">{t.factory.settings}</h2>
          <dl className="dl">
            <dt>{t.factory.acceptsOrders}</dt>
            <dd>{yesNo(f.settings.accepts_orders)}</dd>
            <dt>{t.factory.acceptsPickup}</dt>
            <dd>{yesNo(f.settings.accepts_pickup)}</dd>
            <dt>{t.factory.acceptsDelivery}</dt>
            <dd>{yesNo(f.settings.accepts_delivery)}</dd>
            <dt>{t.factory.minimumOrder}</dt>
            <dd>{money(f.settings.minimum_order_amount, t)}</dd>
            <dt>{t.factory.employees}</dt>
            <dd>{f.employees_count}</dd>
            <dt>{t.factory.rating}</dt>
            <dd>{f.rating ? fmt(t.factory.ratingOf, { average: f.rating.average.toFixed(1), count: f.rating.count }) : t.factory.noRating}</dd>
          </dl>
          <div className="row">
            <Link href={`/payments?factory_id=${f.id}`} className="btn btn-sm">
              <Receipt size={16} aria-hidden="true" />
              {t.factory.viewPayments}
            </Link>
            <Link href={`/audit?factory_id=${f.id}`} className="btn btn-sm">
              <ScrollText size={16} aria-hidden="true" />
              {t.factory.viewAudit}
            </Link>
          </div>
        </section>
      </div>
    </div>
  );
}
