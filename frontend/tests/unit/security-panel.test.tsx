// @vitest-environment jsdom
import { act, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { I18nProvider } from "@/components/I18nProvider";
import { TwoFactorPanel } from "@/app/(admin)/security/TwoFactorPanel";
import type { FormState } from "@/lib/errors";
import { dictionary } from "@/lib/i18n";
import type { TwoFactorStatus } from "@/lib/types";

const refresh = vi.fn();
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh }), usePathname: () => "/security" }));

const actions = vi.hoisted(() => ({
  startTwoFactorSetup: vi.fn(),
  confirmTwoFactor: vi.fn(),
  regenerateRecoveryCodes: vi.fn(),
  disableTwoFactor: vi.fn(),
}));
vi.mock("@/app/actions/security", () => actions);

const t = dictionary("uz");
const off: TwoFactorStatus = { enabled: false, confirmed_at: null, recovery_codes_left: 0, required: true };
const on: TwoFactorStatus = { enabled: true, confirmed_at: "2026-10-17T04:00:00+00:00", recovery_codes_left: 10, required: true };
const CODES = ["7KQ2M-XH4PD", "9TRWB-2CN5Z", "M3H8F-QJ6VA", "PZ4YE-K7D2S", "W5NXR-8BGT3", "C2V9L-6HMQE", "J4SDA-T8W7N", "R6EKF-3ZPYB", "X9GHM-5RV2C", "B8TQN-4LJXW"];
const view = (status: TwoFactorStatus) =>
  render(
    <I18nProvider locale="uz" t={t}>
      <TwoFactorPanel status={status} />
    </I18nProvider>,
  );

async function submit(button: HTMLElement) {
  await act(async () => {
    fireEvent.submit(button.closest("form")!);
  });
}

beforeEach(() => {
  refresh.mockReset();
  for (const action of Object.values(actions)) action.mockReset();
});

describe("security page: two-factor authentication (Phase 16b)", () => {
  it("set-up: password → QR code and key → first code → recovery codes shown once", async () => {
    actions.startTwoFactorSetup.mockResolvedValue({ status: "success", message: "", result: { secret: "JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP", qr: { side: 29, path: "M4 4h1v1h-1z" } }, at: 1 } satisfies FormState);
    actions.confirmTwoFactor.mockResolvedValue({ status: "success", message: t.security.enabled, result: { recoveryCodes: CODES }, at: 2 } satisfies FormState);
    view(off);
    expect(screen.getByTestId("two-factor-status").textContent).toBe(t.security.statusOff);

    fireEvent.change(screen.getByLabelText(new RegExp(t.security.password)), { target: { value: "Str0ngPass!" } });
    await submit(screen.getByRole("button", { name: t.security.start }));
    await waitFor(() => expect(screen.getByRole("img", { name: t.security.qrAlt })).toBeTruthy());
    expect(screen.getByTestId("two-factor-secret").textContent).toBe("JBSW Y3DP EHPK 3PXP JBSW Y3DP EHPK 3PXP");
    expect((actions.startTwoFactorSetup.mock.calls[0] as [FormState, FormData])[1].get("password")).toBe("Str0ngPass!");

    fireEvent.change(screen.getByLabelText(new RegExp(t.security.code)), { target: { value: "123 456" } });
    await submit(screen.getByRole("button", { name: t.security.confirm }));
    await waitFor(() => expect(screen.getByTestId("recovery-codes")).toBeTruthy());
    expect(screen.getAllByRole("listitem").map((li) => li.textContent)).toEqual(CODES);
    expect(screen.getByText(t.security.enabled)).toBeTruthy();
    expect(document.activeElement?.id).toBe("recovery-codes-title");
    const download = screen.getByRole("link", { name: t.security.download });
    expect(decodeURIComponent(download.getAttribute("href")!)).toContain(CODES.join("\n"));
    expect(refresh).not.toHaveBeenCalled();

    fireEvent.click(screen.getByTestId("recovery-codes-done"));
    expect(refresh).toHaveBeenCalledTimes(1);
    expect(screen.queryByTestId("recovery-codes")).toBeNull();
  });

  it("a wrong code is not sent: six digits first", async () => {
    actions.startTwoFactorSetup.mockResolvedValue({ status: "success", message: "", result: { secret: "JBSWY3DPEHPK3PXP", qr: { side: 29, path: "M4 4h1v1h-1z" } }, at: 1 } satisfies FormState);
    view(off);
    fireEvent.change(screen.getByLabelText(new RegExp(t.security.password)), { target: { value: "x" } });
    await submit(screen.getByRole("button", { name: t.security.start }));
    await waitFor(() => expect(screen.getByLabelText(new RegExp(t.security.code))).toBeTruthy());
    fireEvent.change(screen.getByLabelText(new RegExp(t.security.code)), { target: { value: "12345" } });
    fireEvent.click(screen.getByRole("button", { name: t.security.confirm }));
    expect(actions.confirmTwoFactor).not.toHaveBeenCalled();
    expect(screen.getByText(t.validation.totp)).toBeTruthy();
  });

  it("on: the date, the recovery codes left, a warning when few are left", () => {
    const { unmount } = view(on);
    expect(screen.getByTestId("two-factor-status").textContent).toBe(t.security.statusOn);
    expect(screen.getByTestId("recovery-codes-left").textContent).toBe("10");
    expect(screen.queryByText(t.security.codesLow)).toBeNull();
    unmount();
    view({ ...on, recovery_codes_left: 2 });
    expect(screen.getByText(t.security.codesLow)).toBeTruthy();
  });

  it("new recovery codes and turning it off go through confirmation dialogs", async () => {
    actions.regenerateRecoveryCodes.mockResolvedValue({ status: "success", message: t.security.regenerated, result: { recoveryCodes: CODES }, at: 3 } satisfies FormState);
    actions.disableTwoFactor.mockResolvedValue({ status: "success", message: t.security.disabled, at: 4 } satisfies FormState);
    const { unmount } = view(on);
    fireEvent.click(screen.getByTestId("two-factor-regenerate"));
    const dialog = document.querySelector("dialog[open]")!;
    fireEvent.change(dialog.querySelector('input[name="password"]')!, { target: { value: "Str0ngPass!" } });
    fireEvent.change(dialog.querySelector('input[name="code"]')!, { target: { value: "123456" } });
    await act(async () => {
      fireEvent.submit(dialog.querySelector("form")!);
    });
    await waitFor(() => expect(screen.getByTestId("recovery-codes")).toBeTruthy());
    expect(screen.getByText(t.security.regenerated)).toBeTruthy();
    unmount();

    view(on);
    fireEvent.click(screen.getByTestId("two-factor-disable"));
    const disable = document.querySelector("dialog[open]")!;
    expect(disable.textContent).toContain(t.security.disableRequiredBody);
    fireEvent.change(disable.querySelector('input[name="password"]')!, { target: { value: "Str0ngPass!" } });
    fireEvent.change(disable.querySelector('input[name="recovery_code"]')!, { target: { value: "7KQ2M-XH4PD" } });
    await act(async () => {
      fireEvent.submit(disable.querySelector("form")!);
    });
    await waitFor(() => expect(refresh).toHaveBeenCalledTimes(1));
    expect(screen.getAllByText(t.security.disabled).length).toBeGreaterThan(0);
    const sent = (actions.disableTwoFactor.mock.calls[0] as [FormState, FormData])[1];
    expect(sent.get("recovery_code")).toBe("7KQ2M-XH4PD");
  });
});
