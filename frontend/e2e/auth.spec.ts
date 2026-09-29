import { expect, test } from "playwright/test";
import { admin, owner } from "./env";
import { expectAccessible, t, watchConsole } from "./helpers";

test.describe("authentication (D1)", () => {
  test("protected pages redirect to login and keep the target", async ({ page }) => {
    await page.goto("/factories?status=active");
    await expect(page).toHaveURL(/\/login\?next=%2Ffactories%3Fstatus%3Dactive$/);
    await expect(page.getByRole("heading", { name: t.login.title })).toBeVisible();
    await expectAccessible(page);
  });

  test("empty fields are refused before any request", async ({ page }) => {
    await page.goto("/login");
    let posted = false;
    page.on("request", (r) => {
      if (r.url().endsWith("/auth/login")) posted = true;
    });
    await page.getByRole("button", { name: t.login.submit }).click();
    await expect(page.getByText(t.login.required)).toHaveCount(2);
    await expect(page.locator("#login")).toHaveAttribute("aria-invalid", "true");
    expect(posted).toBe(false);
  });

  test("wrong password shows a localized error", async ({ page }) => {
    await page.goto("/login");
    await page.fill("#login", admin.login);
    await page.fill("#password", "wrong-password-1");
    await page.getByRole("button", { name: t.login.submit }).click();
    await expect(page.locator(".alert-error")).toHaveText(t.login.invalid);
  });

  test("a factory owner is refused and gets no session", async ({ page, context }) => {
    test.skip(!owner.login || !owner.password, "E2E_OWNER_LOGIN / E2E_OWNER_PASSWORD not set");
    await page.goto("/login");
    await page.fill("#login", owner.login);
    await page.fill("#password", owner.password);
    await page.getByRole("button", { name: t.login.submit }).click();
    await expect(page.locator(".alert-error")).toHaveText(t.login.notAdmin);
    expect((await context.cookies()).find((c) => c.name === "cp_admin_session")).toBeUndefined();
  });

  test("super admin: sealed HttpOnly cookie, returns to the target, logout ends the session", async ({ page, context }) => {
    const problems = watchConsole(page);
    await page.goto("/login?next=%2Fplans");
    await page.fill("#login", admin.login);
    await page.fill("#password", admin.password);
    await page.getByRole("button", { name: t.login.submit }).click();
    await expect(page).toHaveURL(/\/plans$/);
    await expect(page.getByRole("heading", { level: 1, name: t.plans.title })).toBeVisible();

    const cookie = (await context.cookies()).find((c) => c.name === "cp_admin_session")!;
    expect(cookie.httpOnly).toBe(true);
    expect(cookie.sameSite).toBe("Strict");
    expect(cookie.value).not.toMatch(/cp_/);
    expect(cookie.expires * 1000 - Date.now()).toBeLessThanOrEqual(8 * 3600 * 1000 + 60_000); // D3: 8 hours
    expect(await page.evaluate(() => document.cookie)).not.toContain("cp_admin_session");
    const html = await page.content();
    expect(html).not.toMatch(/\d+\|cp_[A-Za-z0-9]/);
    expect(html).not.toContain("/api/v1");

    await page.getByRole("button", { name: t.nav.logout }).click();
    await expect(page).toHaveURL(/\/login\?loggedOut=1$/);
    await expect(page.locator(".alert-info")).toContainText(t.login.loggedOut);
    expect((await context.cookies()).find((c) => c.name === "cp_admin_session")).toBeUndefined();
    await page.goto("/");
    await expect(page).toHaveURL(/\/login/);
    expect(problems).toEqual([]);
  });

  test("a forged session cookie is ignored", async ({ page, context }) => {
    await context.addCookies([{ name: "cp_admin_session", value: "forged-value", domain: "localhost", path: "/", httpOnly: true, sameSite: "Strict" }]);
    await page.goto("/factories");
    await expect(page).toHaveURL(/\/login/);
  });
});
