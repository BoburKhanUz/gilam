import { execFileSync } from "node:child_process";
import { expect, test, type Browser, type Page } from "playwright/test";
import { admin2, isolated } from "./env";
import { t, watchConsole } from "./helpers";

/**
 * Phase 15 (QF8): navigation, sessions and outages in the browser —
 * refresh / direct URL / back / forward on protected pages, a narrow
 * viewport, logout in another tab, a session revoked or expired on the
 * server, a stale form after the session ended, and the API being
 * unreachable. Session tests use a second Super Admin of this throwaway run
 * and change its token in the throwaway database only. A page passes only
 * with its data: an error state (a refused or failed API request) fails it,
 * not just a missing heading.
 */
const pages = [
  { path: "/", heading: t.dashboard.title },
  { path: "/factories", heading: t.factories.title },
  { path: "/plans", heading: t.plans.title },
  { path: "/payments", heading: t.payments.title },
  { path: "/audit", heading: t.audit.title },
  { path: "/regions", heading: t.regions.title },
];

/** SQL against this run's throwaway database (never the development one). */
function sql(query: string): string {
  test.skip(!isolated.db.startsWith("carpet_platform_e2e_"), "needs the throwaway database of npm run e2e");
  return execFileSync("docker", ["compose", "-f", isolated.composeFile, "exec", "-T", "postgres", "psql", "-U", isolated.pgUser, "-d", isolated.db, "-qAt", "-c", query], {
    encoding: "utf8",
  }).trim();
}

/** The newest web session of the second admin. */
const newestSession = `(SELECT max(t.id) FROM personal_access_tokens t JOIN users u ON u.id = t.tokenable_id WHERE u.email = '${admin2.login.replace(/'/g, "''")}')`;

async function signIn(browser: Browser, baseURL: string | undefined): Promise<{ page: Page; close: () => Promise<void> }> {
  test.skip(!admin2.login || !admin2.password, "needs E2E_ADMIN2_* (npm run e2e)");
  // A fresh context: its own session, not the shared storage state.
  const context = await browser.newContext({ baseURL, locale: "uz-UZ", timezoneId: "Asia/Tashkent", storageState: { cookies: [], origins: [] } });
  const page = await context.newPage();
  await page.goto("/login");
  await page.fill("#login", admin2.login);
  await page.fill("#password", admin2.password);
  await Promise.all([page.waitForURL(/\/$/), page.getByRole("button", { name: t.login.submit }).click()]);
  return { page, close: () => context.close() };
}

async function expectSentToSignIn(page: Page, expired: boolean) {
  await expect(page).toHaveURL(expired ? /\/login\?expired=1$/ : /\/login/);
  if (expired) await expect(page.locator(".alert-info, .alert")).toContainText(t.login.expired);
  expect((await page.context().cookies()).find((c) => c.name === "cp_admin_session")).toBeUndefined();
}

test.describe.configure({ mode: "serial" });

test("refresh and direct URLs keep every protected page", async ({ page }) => {
  const problems = watchConsole(page);
  for (const p of pages) {
    await page.goto(p.path);
    await expect(page.getByRole("heading", { level: 1, name: p.heading })).toBeVisible();
    await expect(page.getByTestId("error-state")).toHaveCount(0);
    await page.reload();
    await expect(page.getByRole("heading", { level: 1, name: p.heading })).toBeVisible();
    await expect(page.getByTestId("error-state")).toHaveCount(0);
  }
  await page.goto("/factories");
  await page.getByTestId("factories-table").locator("tbody a").first().click();
  await expect(page).toHaveURL(/\/factories\/\d+$/);
  const detail = page.url();
  await page.reload();
  await expect(page).toHaveURL(detail);
  await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
  await expect(page.getByTestId("error-state")).toHaveCount(0);
  expect(problems).toEqual([]);
});

test("back and forward walk the history without errors", async ({ page }) => {
  const problems = watchConsole(page);
  for (const p of pages.slice(0, 3)) {
    await page.goto(p.path);
    await expect(page.getByRole("heading", { level: 1, name: p.heading })).toBeVisible();
    await expect(page.getByTestId("error-state")).toHaveCount(0);
  }
  await page.goBack();
  await expect(page.getByRole("heading", { level: 1, name: t.factories.title })).toBeVisible();
  await expect(page.getByTestId("error-state")).toHaveCount(0);
  await page.goBack();
  await expect(page.getByRole("heading", { level: 1, name: t.dashboard.title })).toBeVisible();
  await expect(page.getByTestId("error-state")).toHaveCount(0);
  await page.goForward();
  await expect(page.getByRole("heading", { level: 1, name: t.factories.title })).toBeVisible();
  await expect(page.getByTestId("error-state")).toHaveCount(0);
  await page.goForward();
  await expect(page.getByRole("heading", { level: 1, name: t.plans.title })).toBeVisible();
  await expect(page.getByTestId("error-state")).toHaveCount(0);
  expect(problems).toEqual([]);
});

test("a 390 px viewport needs no horizontal scrolling on any main page", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  for (const p of pages) {
    await page.goto(p.path);
    await expect(page.getByRole("heading", { level: 1, name: p.heading })).toBeVisible();
    await expect(page.getByTestId("error-state")).toHaveCount(0);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, `${p.path} overflows by ${overflow}px`).toBeLessThanOrEqual(0);
  }
});

test("logging out in one tab ends the session in the other", async ({ browser, baseURL }) => {
  const { page, close } = await signIn(browser, baseURL);
  const other = await page.context().newPage();
  await other.goto("/plans");
  await expect(other.getByRole("heading", { level: 1, name: t.plans.title })).toBeVisible();

  await page.getByRole("button", { name: t.nav.logout }).click();
  await expect(page).toHaveURL(/\/login\?loggedOut=1$/);
  await other.reload();
  await expect(other).toHaveURL(/\/login/);
  await close();
});

test("a session revoked on the server sends the next request to sign-in", async ({ browser, baseURL }) => {
  const { page, close } = await signIn(browser, baseURL);
  await page.goto("/factories");
  sql(`DELETE FROM personal_access_tokens WHERE id = ${newestSession}`);

  await page.reload();
  await expectSentToSignIn(page, true);
  await close();
});

test("an expired session is treated the same way", async ({ browser, baseURL }) => {
  const { page, close } = await signIn(browser, baseURL);
  sql(`UPDATE personal_access_tokens SET expires_at = now() - interval '1 minute' WHERE id = ${newestSession}`);

  await page.goto("/payments");
  await expectSentToSignIn(page, true);
  await close();
});

test("a form submitted after the session ended changes nothing", async ({ browser, baseURL }) => {
  const { page, close } = await signIn(browser, baseURL);
  await page.goto("/plans/new");
  const code = `STALE${Date.now().toString(36).toUpperCase()}`.slice(0, 20);
  await page.locator('[name="code"]').fill(code);
  await page.locator('[name="name"]').fill(`Stale ${code}`);
  await page.locator('[name="price"]').fill("99000");
  sql(`DELETE FROM personal_access_tokens WHERE id = ${newestSession}`);

  await page.getByRole("button", { name: t.common.save }).click();
  await expectSentToSignIn(page, true);
  expect(sql(`SELECT count(*) FROM subscription_plans WHERE code = '${code}'`)).toBe("0");
  await close();
});

test("an unreachable API shows the error state and recovers on retry", async ({ page }) => {
  test.skip(!isolated.apiContainer, "needs the API container of npm run e2e");
  test.setTimeout(90_000);
  execFileSync("docker", ["pause", isolated.apiContainer]);
  try {
    await page.goto("/factories", { timeout: 45_000 });
    await expect(page.getByTestId("error-state")).toBeVisible({ timeout: 30_000 });
    await expect(page.getByTestId("error-state")).toContainText(t.errors.network);
  } finally {
    execFileSync("docker", ["unpause", isolated.apiContainer]);
  }
  await page.getByRole("button", { name: t.common.retry }).click();
  await expect(page.getByTestId("factories-table")).toBeVisible({ timeout: 30_000 });
  await expect(page.getByTestId("error-state")).toHaveCount(0);
});
