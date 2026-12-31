import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { CircleCheck, Clock } from "lucide-react";
import { Alert } from "@/components/Alert";
import { ActiveBadge } from "@/components/Badges";
import { ErrorState, PageHeader, TableRegion } from "@/components/Page";
import { DistrictNorm, DistrictSwitch, RegionSwitch } from "@/components/RegionSwitches";
import { apiGet } from "@/lib/api";
import { date } from "@/lib/format";
import { fmt } from "@/lib/i18n";
import { getDictionary } from "@/lib/i18n/server";
import type { Region } from "@/lib/types";
import styles from "../regions.module.css";

type Params = Promise<{ id: string }>;

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.regions.title };
}

export default async function RegionPage({ params }: { params: Params }) {
  const { id } = await params;
  if (!/^[1-9]\d{0,17}$/.test(id)) notFound();
  const { t, locale } = await getDictionary();
  const r = t.regions;
  const result = await apiGet<{ region: Region }>(`/admin/regions/${id}`);
  if (!result.ok && result.status === 404) notFound();
  const back = { href: "/regions", label: r.title };
  if (!result.ok) {
    return (
      <div className="stack-lg">
        <PageHeader title={r.title} back={back} />
        <ErrorState failure={result} t={t} />
      </div>
    );
  }
  const region = result.data.region;
  const name = region.name[locale];
  const summary = fmt(r.summary, { factories: region.factories_count, waiting: region.waiting_count });

  return (
    <div className="stack-lg">
      <PageHeader title={name} back={back} description={region.is_open && region.opened_at ? `${fmt(r.since, { date: date(region.opened_at) })} · ${summary}` : summary} />

      <section className="card spread" aria-labelledby="region-step">
        <div className="stack">
          <h2 id="region-step">{r.step1}</h2>
          <p className="muted">{r.step1Body}</p>
        </div>
        <div className="row" data-testid="region-state">
          <ActiveBadge active={region.is_open} on={r.on} off={r.off} />
          <RegionSwitch region={region} />
        </div>
      </section>

      <section className="stack" aria-labelledby="districts-step">
        <div className="spread">
          <h2 id="districts-step">{r.step2}</h2>
          <span className={styles.count} data-testid="open-count">
            {fmt(r.openCount, { open: region.open_districts_count, total: region.districts_count })}
          </span>
        </div>
        <p className="muted">{r.step2Body}</p>
        {!region.is_open && region.open_districts_count > 0 && <Alert kind="warning">{r.regionClosedNote}</Alert>}
        <TableRegion label={fmt(r.districtsCaption, { region: name })}>
          <table className="table" data-testid="districts-table">
            <caption className="visually-hidden">{fmt(r.districtsCaption, { region: name })}</caption>
            <thead>
              <tr>
                <th scope="col">{r.colDistrict}</th>
                <th scope="col">{r.colNorm}</th>
                <th scope="col">{r.colReady}</th>
                <th scope="col" className="num">
                  {r.colWaiting}
                </th>
                <th scope="col">{r.colSwitch}</th>
              </tr>
            </thead>
            <tbody>
              {(region.districts ?? []).map((d) => {
                const missing = Math.max(0, d.required_factories - d.factories_count);
                return (
                  <tr key={d.id} data-district={d.code}>
                    <th scope="row">
                      {d.name[locale]}
                      {d.is_center && region.code !== "tashkent-city" && <div className="muted">{r.center}</div>}
                    </th>
                    <td>
                      <div className="row">
                        <span>
                          <span className="nowrap">
                            {d.factories_count} / {d.required_factories}
                          </span>
                          <svg className={styles.bar} viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                            <rect className={styles.fill} data-ready={missing === 0 ? "1" : "0"} width={Math.min(100, (d.factories_count / d.required_factories) * 100)} height="8" />
                          </svg>
                        </span>
                        <DistrictNorm district={d} />
                      </div>
                    </td>
                    <td>
                      <span className={`badge ${missing === 0 ? "badge-success" : "badge-warning"}`}>
                        {missing === 0 ? <CircleCheck size={14} aria-hidden="true" /> : <Clock size={14} aria-hidden="true" />}
                        {missing === 0 ? r.ready : fmt(r.needMore, { count: missing })}
                      </span>
                    </td>
                    <td className="num">{d.waiting_count}</td>
                    <td>
                      <div className="row">
                        <ActiveBadge active={d.is_open} on={r.on} off={r.off} />
                        <DistrictSwitch district={d} regionOpen={region.is_open} />
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </TableRegion>
      </section>
    </div>
  );
}
