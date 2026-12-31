// @vitest-environment jsdom
import { act, fireEvent, render, screen } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { DistrictSwitch, RegionSwitch } from "@/components/RegionSwitches";
import { I18nProvider } from "@/components/I18nProvider";
import type { FormState } from "@/lib/errors";
import { dictionary } from "@/lib/i18n";
import { regionStatus } from "@/lib/regions";
import type { District, Region } from "@/lib/types";

const actions = vi.hoisted(() => ({
  setDistrictOpen: vi.fn<(state: FormState, data: FormData) => Promise<FormState>>(async () => ({ status: "success", at: 1 })),
  setRegionOpen: vi.fn<(state: FormState, data: FormData) => Promise<FormState>>(async () => ({ status: "success", at: 1 })),
  setDistrictNorm: vi.fn<(state: FormState, data: FormData) => Promise<FormState>>(async () => ({ status: "success", at: 1 })),
}));
vi.mock("@/app/actions/regions", () => actions);

const t = dictionary("uz");
const r = t.regions;
const district = (over: Partial<District> = {}): District => ({
  id: 4, region_id: 1, code: "asaka", name: { uz: "Asaka tumani", ru: "Асакинский район" }, is_city: false, is_center: false,
  is_open: false, opened_at: null, required_factories: 3, factories_count: 3, waiting_count: 2, ...over,
});
const region = (over: Partial<Region> = {}): Region => ({
  id: 1, code: "andijan", name: { uz: "Andijon viloyati", ru: "Андижанская область" }, is_open: false, opened_at: null,
  districts_count: 16, open_districts_count: 0, factories_count: 0, waiting_count: 0, ...over,
});

beforeEach(() => {
  // jsdom has no modal dialogs.
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
  };
  vi.clearAllMocks();
});

function openSwitch(ui: React.ReactNode, testId: string) {
  render(<I18nProvider locale="uz" t={t}>{ui}</I18nProvider>);
  fireEvent.click(screen.getByTestId(testId));
  return screen.getByRole("dialog");
}

describe("region status", () => {
  it.each([
    [{}, "closed"],
    [{ factories_count: 1 }, "preparing"],
    [{ open_districts_count: 1 }, "preparing"],
    [{ is_open: true }, "empty"],
    [{ is_open: true, open_districts_count: 4 }, "partly"],
    [{ is_open: true, open_districts_count: 16 }, "open"],
  ])("%o → %s", (over, status) => expect(regionStatus(region(over))).toBe(status));
});

describe("switches", () => {
  it("a ready district opens without a warning and sends its id", async () => {
    const dialog = openSwitch(<DistrictSwitch district={district()} regionOpen />, "district-switch-asaka");
    expect(dialog.textContent).toContain("Asaka tumani yoqilsinmi?");
    expect(dialog.textContent).toContain("Kutayotgan 2 ta mijozga xabar boradi.");
    expect(dialog.querySelector(".alert-warning")).toBeNull();
    await act(async () => {
      fireEvent.submit(dialog.querySelector("form")!);
    });
    const sent = actions.setDistrictOpen.mock.calls[0][1];
    expect([sent.get("id"), sent.get("open")]).toEqual(["4", "1"]);
  });

  it("warns below the norm, without any company, and while the region is off", () => {
    expect(openSwitch(<DistrictSwitch district={district({ factories_count: 1 })} regionOpen />, "district-switch-asaka").textContent).toContain("Meʼyor 3 ta, hozir 1 ta");
    document.body.innerHTML = "";
    const dialog = openSwitch(<DistrictSwitch district={district({ factories_count: 0 })} regionOpen={false} />, "district-switch-asaka");
    expect(dialog.textContent).toContain(r.openDistrictNobody);
    expect(dialog.textContent).toContain(r.openDistrictRegionClosed);
    expect(dialog.textContent).not.toContain("xabar boradi");
  });

  it("an open region is switched off, the consequence stated", async () => {
    const dialog = openSwitch(<RegionSwitch region={region({ is_open: true })} />, "region-switch");
    expect(dialog.textContent).toContain(r.closeRegionBody);
    await act(async () => {
      fireEvent.submit(dialog.querySelector("form")!);
    });
    expect(actions.setRegionOpen.mock.calls[0][1].get("open")).toBe("0");
  });
});
