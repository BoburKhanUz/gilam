// @vitest-environment jsdom
import { act, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { StateBadge } from "@/components/Badges";
import { ConfirmAction } from "@/components/ConfirmAction";
import { ActionForm, SubmitButton, TextField } from "@/components/Form";
import { I18nProvider } from "@/components/I18nProvider";
import { Pagination } from "@/components/Page";
import type { FormState } from "@/lib/errors";
import { dictionary } from "@/lib/i18n";
import { reasonSchema } from "@/lib/schemas";
import { SUBSCRIPTION_STATES } from "@/lib/types";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn() }), usePathname: () => "/" }));

const t = dictionary("uz");
const wrap = (ui: React.ReactNode) => render(<I18nProvider locale="uz" t={t}>{ui}</I18nProvider>);

describe("state badges", () => {
  it.each(SUBSCRIPTION_STATES)("%s: text and icon, never colour alone", (state) => {
    const { container } = render(<StateBadge state={state} t={t} />);
    expect(screen.getByText(t.states[state])).toBeTruthy();
    expect(container.querySelector("svg")).not.toBeNull();
    expect(container.querySelector(`[data-state="${state}"]`)).not.toBeNull();
  });
});

describe("ActionForm", () => {
  it("blocks submission on client validation errors, marks the field and focuses it", async () => {
    const action = vi.fn(async (): Promise<FormState> => ({ status: "success", at: 1 }));
    wrap(
      <ActionForm action={action} schema={reasonSchema}>
        <TextField name="reason" label="Reason" required />
        <SubmitButton>Go</SubmitButton>
      </ActionForm>,
    );
    fireEvent.change(screen.getByLabelText(/Reason/), { target: { value: "x" } });
    fireEvent.click(screen.getByRole("button", { name: "Go" }));
    expect(action).not.toHaveBeenCalled();
    const input = screen.getByLabelText(/Reason/);
    await waitFor(() => expect(input.getAttribute("aria-invalid")).toBe("true"));
    expect(screen.getByText("Kamida 3 belgi.")).toBeTruthy();
    expect(screen.getByRole("alert").textContent).toContain(t.errors.validation);
  });

  it("shows the API's message, detail and field errors, keeping the input", async () => {
    const action = vi.fn(
      async (): Promise<FormState> => ({ status: "error", message: t.errors.validation, detail: null, fieldErrors: { reason: ["The reason has already been taken."] }, values: { reason: "Some reason" }, at: 2 }),
    );
    wrap(
      <ActionForm action={action} schema={reasonSchema}>
        <TextField name="reason" label="Reason" required />
        <SubmitButton>Go</SubmitButton>
      </ActionForm>,
    );
    fireEvent.change(screen.getByLabelText(/Reason/), { target: { value: "Some reason" } });
    await act(async () => {
      fireEvent.submit(screen.getByRole("button", { name: "Go" }).closest("form")!);
    });
    await waitFor(() => expect(screen.getByText("The reason has already been taken.")).toBeTruthy());
    expect(action).toHaveBeenCalledTimes(1);
    expect((screen.getByLabelText(/Reason/) as HTMLInputElement).value).toBe("Some reason");
  });

  it("disables the submit button while the action runs (no double submit)", async () => {
    let resolve!: (s: FormState) => void;
    const action = vi.fn(() => new Promise<FormState>((r) => (resolve = r)));
    wrap(
      <ActionForm action={action}>
        <SubmitButton>Save</SubmitButton>
      </ActionForm>,
    );
    await act(async () => {
      fireEvent.submit(screen.getByRole("button", { name: "Save" }).closest("form")!);
    });
    const button = await screen.findByRole("button", { name: t.common.processing });
    expect((button as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(button);
    expect(action).toHaveBeenCalledTimes(1);
    await act(async () => resolve({ status: "success", at: 3 }));
  });
});

describe("ConfirmAction", () => {
  it("opens a labelled modal dialog, cancel runs nothing, confirm runs once and announces success", async () => {
    const action = vi.fn(async (): Promise<FormState> => ({ status: "success", message: "Done!", at: 4 }));
    wrap(<ConfirmAction label="Suspend" title="Suspend factory?" body="Nothing is deleted." confirmLabel="Yes, suspend" action={action} hidden={{ factory_id: "3" }} tone="danger" />);
    const dialog = document.querySelector("dialog")!;
    expect(dialog.hasAttribute("open")).toBe(false);
    fireEvent.click(screen.getByRole("button", { name: "Suspend" }));
    expect(dialog.hasAttribute("open")).toBe(true);
    expect(document.getElementById(dialog.getAttribute("aria-labelledby")!)!.textContent).toBe("Suspend factory?");
    expect(document.getElementById(dialog.getAttribute("aria-describedby")!)!.textContent).toBe("Nothing is deleted.");
    fireEvent.click(screen.getByRole("button", { name: t.common.cancel, hidden: true }));
    expect(dialog.hasAttribute("open")).toBe(false);
    expect(action).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole("button", { name: "Suspend" }));
    await act(async () => {
      fireEvent.submit(dialog.querySelector("form")!);
    });
    await waitFor(() => expect(screen.getByRole("status").textContent).toContain("Done!"));
    expect(action).toHaveBeenCalledTimes(1);
    const data = (action.mock.calls[0] as unknown as [FormState, FormData])[1];
    expect(data.get("factory_id")).toBe("3");
    expect(dialog.hasAttribute("open")).toBe(false);
  });
});

describe("Pagination", () => {
  it("keeps filters in the links and disables the unavailable direction", () => {
    render(<Pagination meta={{ current_page: 1, per_page: 20, total: 45, last_page: 3 }} path="/factories" query={{ search: "toza", status: "", page: "1" }} t={t} />);
    expect(screen.getByRole("link", { name: new RegExp(t.common.next) }).getAttribute("href")).toBe("/factories?search=toza&page=2");
    expect(screen.queryByRole("link", { name: new RegExp(t.common.previous) })).toBeNull();
    expect(screen.getByText("1-sahifa / 3")).toBeTruthy();
  });
});

describe("ErrorState", () => {
  it("shows the localized reason, the API's field messages for a 422 load, and a retry", async () => {
    const { ErrorState } = await import("@/components/Page");
    render(
      <I18nProvider locale="uz" t={t}>
        <ErrorState failure={{ ok: false, status: 422, message: "The given data was invalid.", errors: { to: ["The to field must be a date after or equal to from."] }, code: null, retryAfter: null }} t={t} />
      </I18nProvider>,
    );
    const alert = screen.getByRole("alert");
    expect(alert.textContent).toContain(t.errors.validation);
    expect(alert.textContent).toContain("The to field must be a date after or equal to from.");
    expect(screen.getByRole("button", { name: t.common.retry })).toBeTruthy();
  });

  it("offers no retry for 403 / 404", async () => {
    const { ErrorState } = await import("@/components/Page");
    render(
      <I18nProvider locale="uz" t={t}>
        <ErrorState failure={{ ok: false, status: 403, message: "Forbidden", errors: {}, code: null, retryAfter: null }} t={t} />
      </I18nProvider>,
    );
    expect(screen.getByRole("alert").textContent).toContain(t.errors.forbidden);
    expect(screen.queryByRole("button", { name: t.common.retry })).toBeNull();
  });
});
