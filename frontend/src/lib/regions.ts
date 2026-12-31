import type { Region } from "./types";

export type RegionStatus = "open" | "partly" | "empty" | "preparing" | "closed";

/** One word for the list: what customers get in the region now, or how far it is from opening. */
export function regionStatus(region: Pick<Region, "is_open" | "districts_count" | "open_districts_count" | "factories_count">): RegionStatus {
  if (region.is_open) {
    if (region.open_districts_count === 0) return "empty";
    return region.open_districts_count === region.districts_count ? "open" : "partly";
  }
  return region.factories_count > 0 || region.open_districts_count > 0 ? "preparing" : "closed";
}
