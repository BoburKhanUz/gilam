"use client";

import Form from "next/form";
import { useState } from "react";
import { CalendarRange } from "lucide-react";
import { useT } from "./I18nProvider";

type FieldsProps = {
  period: string;
  date?: string;
  from?: string;
  to?: string;
  /** Allow "no period" (all time) — lists; the dashboard always has one. */
  allowAll?: boolean;
};

/** The API's report-period inputs (the server resolves the dates). */
export function PeriodFields({ period, date, from, to, allowAll }: FieldsProps) {
  const { t } = useT();
  const [type, setType] = useState(period);
  const options = [
    ...(allowAll ? [{ value: "", label: t.periods.allTime }] : []),
    ...(["today", "week", "month", "quarter", "year", "custom"] as const).map((p) => ({ value: p, label: t.periods[p] })),
  ];
  return (
    <>
      <div className="field">
        <label htmlFor="period">{t.periods.label}</label>
        <select id="period" name="period" className="select" value={type} onChange={(e) => setType(e.currentTarget.value)}>
          {options.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </select>
      </div>
      {type === "custom" ? (
        <>
          <div className="field">
            <label htmlFor="from">{t.periods.from}</label>
            <input id="from" name="from" type="date" className="input" defaultValue={from} required />
          </div>
          <div className="field">
            <label htmlFor="to">{t.periods.to}</label>
            <input id="to" name="to" type="date" className="input" defaultValue={to} required />
          </div>
        </>
      ) : type !== "" ? (
        <div className="field">
          <label htmlFor="date">{t.periods.date}</label>
          <input id="date" name="date" type="date" className="input" defaultValue={date} />
        </div>
      ) : null}
    </>
  );
}

/** Stand-alone period form (dashboard). */
export function PeriodFilter({ action, ...fields }: FieldsProps & { action: string }) {
  const { t } = useT();
  return (
    <Form action={action} className="filters" aria-label={t.periods.label}>
      <PeriodFields {...fields} />
      <button type="submit" className="btn">
        <CalendarRange size={16} aria-hidden="true" />
        {t.common.apply}
      </button>
    </Form>
  );
}
