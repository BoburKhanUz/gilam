// @vitest-environment jsdom
import { act, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { I18nProvider } from "@/components/I18nProvider";
import { LoginForm } from "@/app/login/LoginForm";
import { dictionary } from "@/lib/i18n";

vi.mock("@/app/actions/locale", () => ({ setLocale: vi.fn() }));
const t = dictionary("ru");
const view = () =>
  render(
    <I18nProvider locale="ru" t={t}>
      <LoginForm next="/" initialError={null} initialSeconds={null} notice={null} />
    </I18nProvider>,
  );

afterEach(() => vi.unstubAllGlobals());

describe("login form", () => {
  it("requires both fields before posting", () => {
    const fetchMock = vi.fn();
    vi.stubGlobal("fetch", fetchMock);
    view();
    fireEvent.click(screen.getByRole("button", { name: /Войти/ }));
    expect(fetchMock).not.toHaveBeenCalled();
    expect(screen.getAllByText(t.login.required)).toHaveLength(2);
  });

  it("posts to the route handler (never the API) and shows the non-admin refusal", async () => {
    const fetchMock = vi.fn(async () => new Response(JSON.stringify({ error: "notAdmin" }), { status: 403 }));
    vi.stubGlobal("fetch", fetchMock);
    view();
    fireEvent.change(screen.getByLabelText(t.login.login), { target: { value: "owner@demo.local" } });
    fireEvent.change(screen.getByLabelText(t.login.password), { target: { value: "x" } });
    await act(async () => {
      fireEvent.click(screen.getByRole("button", { name: /Войти/ }));
    });
    await waitFor(() => expect(screen.getByRole("alert").textContent).toBe(t.login.notAdmin));
    expect((fetchMock.mock.calls[0] as unknown as [string])[0]).toBe("/auth/login");
  });

  it("shows the rate-limit wait time", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => new Response(JSON.stringify({ error: "tooMany", seconds: 40 }), { status: 429 })));
    view();
    fireEvent.change(screen.getByLabelText(t.login.login), { target: { value: "a" } });
    fireEvent.change(screen.getByLabelText(t.login.password), { target: { value: "b" } });
    await act(async () => {
      fireEvent.click(screen.getByRole("button", { name: /Войти/ }));
    });
    await waitFor(() => expect(screen.getByRole("alert").textContent).toContain("40"));
  });
});

describe("Phase 16b: the two-factor step", () => {
  const codeStep = (initialError: "invalidCode" | null = null) =>
    render(
      <I18nProvider locale="ru" t={t}>
        <LoginForm next="/plans" step="code" initialError={initialError} initialSeconds={null} notice={null} />
      </I18nProvider>,
    );
  const reply = (status: number, body: unknown) => vi.fn(async () => new Response(JSON.stringify(body), { status }));

  it("a right password with two-factor on switches to the code, which gets the focus", async () => {
    vi.stubGlobal("fetch", reply(200, { twoFactor: true, next: "/" }));
    view();
    fireEvent.change(screen.getByLabelText(t.login.login), { target: { value: "boss@example.uz" } });
    fireEvent.change(screen.getByLabelText(t.login.password), { target: { value: "x" } });
    await act(async () => {
      fireEvent.click(screen.getByRole("button", { name: /Войти/ }));
    });
    await waitFor(() => expect(screen.getByRole("heading", { name: t.login.codeTitle })).toBeTruthy());
    expect(document.activeElement).toBe(screen.getByLabelText(t.login.code));
    expect(screen.queryByLabelText(t.login.password)).toBeNull();
  });

  it("asks for a code before posting, then posts it to /auth/two-factor (never the API)", async () => {
    const fetchMock = reply(422, { error: "invalidCode" });
    vi.stubGlobal("fetch", fetchMock);
    codeStep();
    fireEvent.click(screen.getByRole("button", { name: t.login.verify }));
    expect(fetchMock).not.toHaveBeenCalled();
    expect(screen.getByText(t.login.codeRequired)).toBeTruthy();

    fireEvent.change(screen.getByLabelText(t.login.code), { target: { value: "123 456" } });
    await act(async () => {
      fireEvent.click(screen.getByRole("button", { name: t.login.verify }));
    });
    await waitFor(() => expect(screen.getByRole("alert").textContent).toBe(t.login.invalidCode));
    const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
    expect(url).toBe("/auth/two-factor");
    expect((init.body as FormData).get("code")).toBe("123 456");
    expect((init.body as FormData).get("next")).toBe("/plans");
  });

  it("a recovery code alone is enough", async () => {
    const fetchMock = reply(422, { error: "invalidRecoveryCode" });
    vi.stubGlobal("fetch", fetchMock);
    codeStep();
    fireEvent.change(screen.getByLabelText(t.login.recoveryCode), { target: { value: "7KQ2M-XH4PD" } });
    await act(async () => {
      fireEvent.click(screen.getByRole("button", { name: t.login.verify }));
    });
    await waitFor(() => expect(screen.getByRole("alert").textContent).toBe(t.login.invalidRecoveryCode));
    expect(((fetchMock.mock.calls[0] as unknown as [string, RequestInit])[1].body as FormData).get("recovery_code")).toBe("7KQ2M-XH4PD");
  });

  it("an expired sign-in goes back to the password with the reason; start over asks the server to forget it", async () => {
    vi.stubGlobal("fetch", reply(401, { error: "expired" }));
    codeStep();
    fireEvent.change(screen.getByLabelText(t.login.code), { target: { value: "123456" } });
    await act(async () => {
      fireEvent.click(screen.getByRole("button", { name: t.login.verify }));
    });
    await waitFor(() => expect(screen.getByRole("alert").textContent).toBe(t.login.challengeExpired));
    expect(screen.getByLabelText(t.login.password)).toBeTruthy();

    const cancel = reply(200, { restart: true });
    vi.stubGlobal("fetch", cancel);
    codeStep();
    await act(async () => {
      fireEvent.click(screen.getByRole("button", { name: t.login.startOver }));
    });
    const [url, init] = cancel.mock.calls[0] as unknown as [string, RequestInit];
    expect(url).toBe("/auth/two-factor");
    expect((init.body as FormData).get("cancel")).toBe("1");
  });
});
