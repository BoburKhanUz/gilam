"use client";

import { SlidersHorizontal } from "lucide-react";
import { setDistrictNorm, setDistrictOpen, setRegionOpen } from "@/app/actions/regions";
import { fmt } from "@/lib/i18n";
import { districtNormSchema } from "@/lib/schemas";
import type { District, Region } from "@/lib/types";
import { Alert } from "./Alert";
import { ConfirmAction } from "./ConfirmAction";
import { TextField } from "./Form";
import { useT } from "./I18nProvider";

export function RegionSwitch({ region }: { region: Region }) {
  const { t, locale } = useT();
  const name = region.name[locale];
  const r = t.regions;
  return (
    <ConfirmAction
      testId="region-switch"
      label={region.is_open ? r.turnOff : r.turnOn}
      tone={region.is_open ? "danger" : "primary"}
      title={fmt(region.is_open ? r.closeRegionTitle : r.openRegionTitle, { name })}
      body={region.is_open ? r.closeRegionBody : region.open_districts_count === 0 ? r.openRegionNone : fmt(r.openRegionBody, { open: region.open_districts_count })}
      confirmLabel={region.is_open ? r.turnOff : r.turnOn}
      action={setRegionOpen}
      hidden={{ id: String(region.id), open: region.is_open ? "0" : "1" }}
    />
  );
}

export function DistrictSwitch({ district, regionOpen }: { district: District; regionOpen: boolean }) {
  const { t, locale } = useT();
  const name = district.name[locale];
  const r = t.regions;
  const counts = { factories: district.factories_count, waiting: district.waiting_count, required: district.required_factories };
  const warning = district.factories_count === 0 ? r.openDistrictNobody : district.factories_count < district.required_factories ? fmt(r.openDistrictBelow, counts) : null;
  return (
    <ConfirmAction
      testId={`district-switch-${district.code}`}
      small
      label={district.is_open ? r.turnOff : r.turnOn}
      tone={district.is_open ? "default" : "primary"}
      title={fmt(district.is_open ? r.closeDistrictTitle : r.openDistrictTitle, { name })}
      body={
        district.is_open ? (
          r.closeDistrictBody
        ) : (
          <div className="stack">
            <p>{regionOpen ? fmt(r.openDistrictBody, counts) : r.openDistrictRegionClosed}</p>
            {warning && <Alert kind="warning">{warning}</Alert>}
          </div>
        )
      }
      confirmLabel={district.is_open ? r.turnOff : r.turnOn}
      action={setDistrictOpen}
      hidden={{ id: String(district.id), open: district.is_open ? "0" : "1" }}
    />
  );
}

export function DistrictNorm({ district }: { district: District }) {
  const { t, locale } = useT();
  const name = district.name[locale];
  return (
    <ConfirmAction
      testId={`district-norm-${district.code}`}
      small
      triggerClassName="btn btn-sm btn-ghost"
      icon={<SlidersHorizontal size={14} aria-hidden="true" />}
      label={t.regions.norm}
      title={fmt(t.regions.normTitle, { name })}
      body={t.regions.normBody}
      confirmLabel={t.common.save}
      action={setDistrictNorm}
      schema={districtNormSchema}
      hidden={{ id: String(district.id) }}
    >
      <TextField name="required_factories" label={t.regions.normField} required defaultValue={district.required_factories} inputMode="numeric" maxLength={3} />
    </ConfirmAction>
  );
}
