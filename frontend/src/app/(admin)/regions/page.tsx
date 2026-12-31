import type { Metadata } from "next";
import Link from "next/link";
import { CircleCheck, CircleMinus, Clock } from "lucide-react";
import { ErrorState, PageHeader, TableRegion } from "@/components/Page";
import { apiGet } from "@/lib/api";
import { getDictionary } from "@/lib/i18n/server";
import { regionStatus, type RegionStatus } from "@/lib/regions";
import type { Region } from "@/lib/types";
import styles from "./regions.module.css";

const BADGE: Record<RegionStatus, { tone: string; Icon: typeof Clock }> = {
  open: { tone: "success", Icon: CircleCheck },
  partly: { tone: "success", Icon: CircleCheck },
  empty: { tone: "warning", Icon: Clock },
  preparing: { tone: "warning", Icon: Clock },
  closed: { tone: "neutral", Icon: CircleMinus },
};

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.regions.title };
}

export default async function RegionsPage() {
  const { t, locale } = await getDictionary();
  const result = await apiGet<{ regions: Region[] }>("/admin/regions");
  const r = t.regions;

  return (
    <div className="stack-lg">
      <PageHeader title={r.title} description={r.intro} />
      {!result.ok ? (
        <ErrorState failure={result} t={t} />
      ) : (
        <>
          <TableRegion label={r.tableCaption}>
            <table className="table" data-testid="regions-table">
              <caption className="visually-hidden">{r.tableCaption}</caption>
              <thead>
                <tr>
                  <th scope="col">{r.colRegion}</th>
                  <th scope="col">{r.colStatus}</th>
                  <th scope="col" className="num">
                    {r.colOpen}
                  </th>
                  <th scope="col" className="num">
                    {r.colFactories}
                  </th>
                  <th scope="col" className="num">
                    {r.colWaiting}
                  </th>
                </tr>
              </thead>
              <tbody>
                {result.data.regions.map((region) => {
                  const status = regionStatus(region);
                  const { tone, Icon } = BADGE[status];
                  return (
                    <tr key={region.id} data-region={region.code}>
                      <th scope="row">
                        <Link href={`/regions/${region.id}`}>{region.name[locale]}</Link>
                      </th>
                      <td>
                        <span className={`badge badge-${tone}`} data-status={status}>
                          <Icon size={14} aria-hidden="true" />
                          {r.status[status]}
                        </span>
                      </td>
                      <td className="num">
                        {region.open_districts_count} / {region.districts_count}
                      </td>
                      <td className="num">{region.factories_count}</td>
                      <td className="num">{region.waiting_count}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </TableRegion>
          <p className="muted">{r.waitingHint}</p>
          <section className="card">
            <h2>{r.rulesTitle}</h2>
            <ol className={styles.rules}>
              {r.rules.map((rule) => (
                <li key={rule}>{rule}</li>
              ))}
            </ol>
          </section>
        </>
      )}
    </div>
  );
}
