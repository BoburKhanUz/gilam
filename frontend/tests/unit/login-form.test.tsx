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
