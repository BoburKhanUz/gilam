import { expect, test, type Page } from "playwright/test";
import { admin3 } from "./env";
import { expectAccessible, freshCode, t, watchConsole, wrongCode } from "./helpers";

/**
 * Phase 16b (Q10): a Super Admin turns two-factor authentication on, signs
 * in with a code and with a recovery code, renews the recovery codes and
 * turns it off. A third Super Admin of this throwaway run, signed in by the
 * test itself, so the other accounts and sessions are untouched.
 */
test.use({ storageState: { cookies: [], origins: [] } });

async function signInWithPassword(page: Page) {
  await page.goto("/login");
  await page.fill("#login", admin3.login);
  await page.fill("#password", admin3.password);
  await page.getByRole("button", { name: t.login.submit }).click();
}

async function signOut(page: Page) {
  await page.getByRole("button", { name: t.nav.logout }).click();
  await expect(page).toHaveURL(/\/login\?loggedOut=1$/);
}

test("turn on, sign in with a code and with a recovery code, renew the codes, turn off", async ({ page }) => {
  test.skip(!admin3.login || !admin3.password, "needs E2E_ADMIN3_* (npm run e2e)");
  // Each code works once: the third one may wait for the next 30-second step.
  test.setTimeout(180_000);
  const problems = watchConsole(page);
  let last: number | null = null;

  // Off: the password alone signs in.
  await signInWithPassword(page);
  await expect(page).toHaveURL(/\/$/);
  await page.getByRole("link", { name: t.nav.security }).click();
  await expect(page.getByRole("heading", { level: 1, name: t.security.title })).toBeVisible();
  await expect(page.getByTestId("two-factor-status")).toHaveText(t.security.statusOff);
  await expectAccessible(page);

  // Turn on: the password → the QR code and the key → the first code → recovery codes, once.
  await page.getByLabel(t.security.password).fill(admin3.password);
  await page.getByRole("button", { name: t.security.start }).click();
  await expect(page.getByRole("img", { name: t.security.qrAlt })).toBeVisible();
  const secret = (await page.getByTestId("two-factor-secret").innerText()).replace(/\s/g, "");
  expect(secret).toMatch(/^[A-Z2-7]{32}$/);
  await expectAccessible(page);
  let fresh = await freshCode(secret, last);
  last = fresh.step;
  await page.getByLabel(t.security.code).fill(fresh.code);
  await page.getByRole("button", { name: t.security.confirm }).click();
  const list = page.getByTestId("recovery-code-list").getByRole("listitem");
  await expect(list).toHaveCount(10);
  const codes = await list.allInnerTexts();
  await expect(page.getByText(t.security.enabled)).toBeVisible();
  await expectAccessible(page);
  await page.getByTestId("recovery-codes-done").click();
  await expect(page.getByTestId("two-factor-status")).toHaveText(t.security.statusOn);
  await expect(page.getByTestId("recovery-codes-left")).toHaveText("10");
  await signOut(page);

  // Now the password alone is not enough: the code step. A wrong code, then the right one.
  await signInWithPassword(page);
  await expect(page.getByRole("heading", { name: t.login.codeTitle })).toBeVisible();
  await expect(page.locator("#code")).toBeFocused();
  const cookies = await page.context().cookies();
  expect(cookies.find((c) => c.name === "cp_admin_session")).toBeUndefined();
  expect(cookies.find((c) => c.name === "cp_admin_two_factor")).toMatchObject({ httpOnly: true, sameSite: "Strict" });
  await expectAccessible(page);
  await page.fill("#code", wrongCode(secret));
  await page.getByRole("button", { name: t.login.verify }).click();
  await expect(page.locator(".alert-error")).toHaveText(t.login.invalidCode);
  fresh = await freshCode(secret, last);
  last = fresh.step;
  await page.fill("#code", fresh.code);
  await page.getByRole("button", { name: t.login.verify }).click();
  await expect(page).toHaveURL(/\/$/);
  expect((await page.context().cookies()).find((c) => c.name === "cp_admin_two_factor")).toBeUndefined();
  await signOut(page);

  // A recovery code instead of the code — however it is typed, and only once.
  await signInWithPassword(page);
  await page.getByText(t.login.useRecoveryCode).click();
  await page.fill("#recovery_code", codes[0].toLowerCase());
  await page.getByRole("button", { name: t.login.verify }).click();
  await expect(page).toHaveURL(/\/$/);
  await page.goto("/security");
  await expect(page.getByTestId("recovery-codes-left")).toHaveText("9");

  // New recovery codes need the password and a code; the old ones stop working.
  await page.getByTestId("two-factor-regenerate").click();
  let dialog = page.locator("dialog[open]");
  await dialog.getByLabel(t.security.password).fill(admin3.password);
  fresh = await freshCode(secret, last);
  last = fresh.step;
  await dialog.getByLabel(t.security.code).fill(fresh.code);
  await dialog.getByRole("button", { name: t.security.regenerate }).click();
  await expect(list).toHaveCount(10);
  const renewed = await list.allInnerTexts();
  expect(renewed.filter((code) => codes.includes(code))).toEqual([]);
  await page.getByTestId("recovery-codes-done").click();
  await expect(page.getByTestId("recovery-codes-left")).toHaveText("10");

  // Turn off with a recovery code: then the password alone signs in again.
  await page.getByTestId("two-factor-disable").click();
  dialog = page.locator("dialog[open]");
  await dialog.getByLabel(t.security.password).fill(admin3.password);
  await dialog.getByLabel(t.security.recoveryCode).fill(renewed[0]);
  await dialog.getByRole("button", { name: t.security.disable }).click();
  await expect(page.getByTestId("two-factor-status")).toHaveText(t.security.statusOff);
  await expect(page.getByText(t.security.disabled).first()).toBeVisible();
  await signOut(page);
  await signInWithPassword(page);
  await expect(page).toHaveURL(/\/$/);

  // The wrong code's 422 is the only failed request.
  expect(problems.filter((p) => !/status of 422/.test(p))).toEqual([]);
});
