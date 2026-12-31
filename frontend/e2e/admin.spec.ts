import { expect, test, type Page } from "playwright/test";
import { expectAccessible, openDialog, t, unique, watchConsole } from "./helpers";

/**
 * The Super Admin journey on the real stack: plans, a new factory and its
 * owner, the whole subscription lifecycle, the ledger and the audit log.
 * Serial: later steps use what earlier ones created.
 */
test.describe.configure({ mode: "serial" });

const run = unique();
const trialCode = `E2E_T${run}`.slice(0, 32);
const paidCode = `E2E_P${run}`.slice(0, 32);
const factoryName = `E2E Wash ${run}`;
const ownerPhone = `+99897${String(Date.now()).slice(-7)}`;
const ownerPassword = `e2e${run.toLowerCase()}9`;
let trialPlanId = "";
let paidPlanId = "";
let factoryUrl = "";
let problems: string[] = [];

test.beforeEach(({ page }) => {
  problems = watchConsole(page);
});
test.afterEach(() => {
  expect(problems, "console errors / CSP violations").toEqual([]);
});

const field = (page: Page, name: string) => page.locator(`[name="${name}"]`);

test("dashboard: figures, period switch, invalid period error state, accessibility", async ({ page }) => {
  await page.goto("/");
  await expect(page.getByRole("heading", { level: 1, name: t.dashboard.title })).toBeVisible();
  for (const id of ["stat-payments", "stat-new", "stat-cancellations", "stat-expirations", "stat-factories", "stat-employees", "state-counts"]) {
    await expect(page.getByTestId(id)).toBeVisible();
  }
  await expectAccessible(page);

  await page.locator("#period").selectOption("year");
  await page.getByRole("button", { name: t.common.apply }).click();
  await expect(page).toHaveURL(/period=year/);
  await expect(page.getByTestId("period-range")).toContainText("01.01.");
  await expect(page.getByTestId("period-range")).toContainText("31.12.");

  await page.goto("/?period=custom&from=2026-10-05&to=2026-10-01");
  await expect(page.getByTestId("error-state")).toBeVisible();
  await expect(page.getByTestId("error-state")).toContainText(t.errors.validation);
  await expect(page.getByRole("button", { name: t.common.retry })).toBeVisible();
});

test("language switch: Russian, then back to Uzbek", async ({ page }) => {
  await page.goto("/");
  await page.getByRole("button", { name: "Русский" }).click();
  await expect(page.getByRole("heading", { level: 1, name: "Главная" })).toBeVisible();
  await expect(page.locator("html")).toHaveAttribute("lang", "ru");
  await page.getByRole("button", { name: "Oʻzbekcha" }).click();
  await expect(page.getByRole("heading", { level: 1, name: t.dashboard.title })).toBeVisible();
});

test("plans: validation, create (catalogue form), duplicate code from the API, edit", async ({ page }) => {
  await page.goto("/plans/new");
  await expect(page.getByTestId("plan-features")).toContainText(t.features.max_employees);
  await expectAccessible(page);

  await page.getByRole("button", { name: t.common.save }).click();
  await expect(page.locator(".alert-error").first()).toContainText(t.errors.validation);
  await field(page, "code").fill("lowercase");
  await page.getByRole("button", { name: t.common.save }).click();
  await expect(page.getByText(t.validation.code)).toBeVisible();

  const create = async (code: string, trial: string, price: string) => {
    await page.goto("/plans/new");
    await field(page, "code").fill(code);
    await field(page, "name").fill(`E2E ${code}`);
    await field(page, "price").fill(price);
    await field(page, "trial_days").fill(trial);
    await field(page, "feature_flag.analytics").check();
    await field(page, "feature_limit.max_employees").fill("3");
    await page.getByRole("button", { name: t.common.save }).click();
  };

  await create(trialCode, "14", "120 000");
  await expect(page).toHaveURL(/\/plans\/\d+\?flash=planCreated/);
  await expect(page.locator(".alert-success").first()).toContainText(t.plans.created);
  trialPlanId = /\/plans\/(\d+)/.exec(page.url())![1];

  await create(paidCode, "0", "250000");
  await expect(page).toHaveURL(/\/plans\/\d+\?flash=planCreated/);
  paidPlanId = /\/plans\/(\d+)/.exec(page.url())![1];
  await expect(field(page, "feature_flag.analytics")).toBeChecked();
  await expect(field(page, "feature_flag.exports")).not.toBeChecked();

  await create(trialCode, "14", "1000");
  await expect(page).toHaveURL(/\/plans\/new$/);
  await expect(page.locator(".field .error").first()).toBeVisible();
  await expect(field(page, "name")).toHaveValue(`E2E ${trialCode}`); // input kept

  await page.goto(`/plans/${paidPlanId}`);
  await field(page, "price").fill("260000");
  await field(page, "feature_limit.max_employees").fill("");
  await page.getByRole("button", { name: t.common.save }).click();
  await expect(page.getByRole("status").filter({ hasText: t.plans.updated })).toBeVisible();
  await page.reload();
  await expect(field(page, "price")).toHaveValue("260000");
  await expect(field(page, "feature_limit.max_employees")).toHaveValue("");
});

test("plans: deactivate / activate with confirmation (cancel does nothing)", async ({ page }) => {
  await page.goto("/plans");
  await expectAccessible(page);
  const row = page.locator(`tr[data-plan-code="${trialCode}"]`);
  await expect(row).toContainText(t.plans.active);

  let dialog = await openDialog(page, `plan-deactivate-${trialPlanId}`);
  await expect(dialog).toContainText(t.plans.deactivateBody);
  await expectAccessible(page);
  await dialog.getByRole("button", { name: t.common.cancel }).click();
  await expect(row).toContainText(t.plans.active);

  dialog = await openDialog(page, `plan-deactivate-${trialPlanId}`);
  await dialog.getByRole("button", { name: t.plans.deactivate }).click();
  await expect(row).toContainText(t.plans.inactive);
  dialog = await openDialog(page, `plan-activate-${trialPlanId}`);
  await dialog.getByRole("button", { name: t.plans.activate }).click();
  await expect(row).toContainText(t.plans.active);
});

test("factory create: validation, then factory + owner + trial plan", async ({ page }) => {
  await page.goto("/factories/new");
  await expectAccessible(page);
  await field(page, "display_name").fill(factoryName);
  await field(page, "legal_name").fill(`${factoryName} LLC`);
  await field(page, "phone").fill("+998 71 200 00 99");
  await field(page, "city").fill("Toshkent");
  await field(page, "owner.first_name").fill("E2E");
  await field(page, "owner.last_name").fill("Owner");
  await field(page, "owner.phone").fill(ownerPhone);
  await field(page, "owner.password").fill(ownerPassword);
  await field(page, "owner.password_confirmation").fill(`${ownerPassword}x`);
  await field(page, "subscription_plan_id").selectOption(trialPlanId);
  await expect(page.getByText("14 kunlik sinov")).toBeVisible();
  await page.getByRole("button", { name: t.common.save }).click();
  await expect(page.getByText(t.validation.passwordMismatch)).toBeVisible();
  await expect(field(page, "owner.password_confirmation")).toHaveAttribute("aria-invalid", "true");

  await field(page, "owner.password_confirmation").fill(ownerPassword);
  await page.getByRole("button", { name: t.common.save }).click();
  await expect(page).toHaveURL(/\/factories\/\d+\?flash=factoryCreated/);
  await expect(page.locator(".alert-success").first()).toContainText(t.factory.created);
  factoryUrl = new URL(page.url()).pathname;
  await expect(page.locator('[data-state="trialing"]').first()).toBeVisible();
  await expect(page.getByTestId("employee-usage")).toContainText("0 / 3");
  await expectAccessible(page);
});

test("factories list: search, plan filter, empty state", async ({ page }) => {
  await page.goto(`/factories?search=${encodeURIComponent(factoryName)}`);
  await expect(page.getByTestId("factories-table")).toContainText(factoryName);
  await expectAccessible(page);
  await page.goto(`/factories?plan_id=${trialPlanId}`);
  await expect(page.getByTestId("factories-table").locator("tbody tr")).toHaveCount(1);
  await page.goto("/factories?search=zz-no-such-factory-zz");
  await expect(page.getByTestId("empty-state")).toContainText(t.common.emptyFiltered);
  await page.getByRole("link", { name: t.common.clearFilters }).click();
  await expect(page).toHaveURL(/\/factories$/);
});

test("subscription: payment, plan change, cancel at period end, cancel now, re-assign with payment", async ({ page }) => {
  await page.goto(`${factoryUrl}/subscription`);
  await expectAccessible(page);

  let dialog = await openDialog(page, "record-payment");
  await dialog.locator('[name="amount"]').fill("0");
  await dialog.locator('[name="method"]').selectOption("cash");
  await dialog.getByRole("button", { name: t.subscription.recordPayment }).click();
  await expect(dialog.locator(".error")).toContainText("1");
  await dialog.locator('[name="amount"]').fill("120 000");
  await dialog.locator('[name="reference"]').fill(`E2E-${run}`);
  await dialog.getByRole("button", { name: t.subscription.recordPayment }).click();
  await expect(page.getByRole("status").filter({ hasText: t.subscription.recorded })).toBeVisible();
  await expect(page.getByTestId("subscription-payments")).toContainText(`E2E-${run}`);

  dialog = await openDialog(page, "assign-plan");
  await expect(dialog).toContainText(t.subscription.changeBody);
  await dialog.locator('[name="plan_id"]').selectOption(paidPlanId);
  await dialog.getByRole("button", { name: t.subscription.change }).click();
  await expect(page.getByRole("status").filter({ hasText: t.subscription.assigned })).toBeVisible();
  await expect(page.locator("main")).toContainText(`E2E ${paidCode}`);

  dialog = await openDialog(page, "cancel-at-end");
  await dialog.getByRole("button", { name: t.subscription.cancelAtEnd }).click();
  await expect(page.locator("main")).toContainText(t.subscription.cancelAtPeriodEnd);
  await expect(page.getByTestId("cancel-at-end")).toHaveCount(0);

  dialog = await openDialog(page, "cancel-now");
  await expect(dialog).toContainText(t.subscription.cancelNowBody);
  await dialog.getByRole("button", { name: t.subscription.cancelNow }).click();
  await expect(page.locator('[data-state="cancelled"]').first()).toBeVisible();
  await expect(page.locator("main")).toContainText(t.subscription.noLiveTerm);
  await expect(page.getByTestId("cancel-now")).toHaveCount(0);

  dialog = await openDialog(page, "assign-plan");
  await dialog.locator('[name="plan_id"]').selectOption(paidPlanId);
  await expect(dialog).toContainText(t.factory.firstPaymentHint);
  await dialog.getByRole("button", { name: t.subscription.assign }).click();
  await expect(dialog.getByRole("alert")).toContainText(t.errors.validation);
  await dialog.locator('[name="payment.amount"]').fill("260000");
  await dialog.locator('[name="payment.method"]').selectOption("bank_transfer");
  await expectAccessible(page);
  await dialog.getByRole("button", { name: t.subscription.assign }).click();
  await expect(page.locator('[data-state="active"]').first()).toBeVisible();
  await expect(page.getByTestId("subscription-history").locator("tbody tr")).toHaveCount(2);
});

test("owner: suspend (reason required), activate, reset password, edit", async ({ page }) => {
  await page.goto(factoryUrl);
  let dialog = await openDialog(page, "owner-suspend");
  await dialog.locator('[name="reason"]').fill("ab");
  await dialog.getByRole("button", { name: t.owner.suspend }).click();
  await expect(dialog.getByText("Kamida 3 belgi.")).toBeVisible();
  await dialog.locator('[name="reason"]').fill("E2E check");
  await dialog.getByRole("button", { name: t.owner.suspend }).click();
  await expect(page.getByRole("status").filter({ hasText: t.owner.suspended })).toBeVisible();
  await expect(page.getByTestId("owner-activate")).toBeVisible();

  dialog = await openDialog(page, "owner-activate");
  await dialog.getByRole("button", { name: t.owner.activate }).click();
  await expect(page.getByTestId("owner-suspend")).toBeVisible();

  dialog = await openDialog(page, "owner-reset-password");
  await dialog.locator('[name="password"]').fill("newpass123");
  await dialog.locator('[name="password_confirmation"]').fill("newpass124");
  await dialog.getByRole("button", { name: t.owner.resetPassword }).click();
  await expect(dialog.getByText(t.validation.passwordMismatch)).toBeVisible();
  await dialog.locator('[name="password_confirmation"]').fill("newpass123");
  await dialog.getByRole("button", { name: t.owner.resetPassword }).click();
  await expect(page.getByRole("status").filter({ hasText: t.owner.reset })).toBeVisible();

  await page.goto(`${factoryUrl}/owner`);
  await field(page, "first_name").fill("E2E-Edited");
  await page.getByRole("button", { name: t.common.save }).click();
  await expect(page).toHaveURL(/flash=ownerUpdated/);
  await expect(page.locator("main")).toContainText("E2E-Edited Owner");
});

test("factory: edit validation and save, suspend and activate", async ({ page }) => {
  await page.goto(`${factoryUrl}/edit`);
  await field(page, "display_name").fill("");
  await page.getByRole("button", { name: t.common.save }).click();
  await expect(field(page, "display_name")).toHaveAttribute("aria-invalid", "true");
  await field(page, "display_name").fill(factoryName);
  await field(page, "district").fill("Chilonzor");
  await page.getByRole("button", { name: t.common.save }).click();
  await expect(page).toHaveURL(/flash=factoryUpdated/);
  await expect(page.locator("main")).toContainText("Chilonzor");

  let dialog = await openDialog(page, "factory-suspend");
  await dialog.locator('[name="reason"]').fill("E2E suspension");
  await dialog.getByRole("button", { name: t.factory.suspend }).click();
  await expect(page.locator('[data-status="suspended"]').first()).toBeVisible();
  dialog = await openDialog(page, "factory-activate");
  await dialog.locator('[name="reason"]').fill("E2E reactivation");
  await dialog.getByRole("button", { name: t.factory.activate }).click();
  await expect(page.getByTestId("factory-suspend")).toBeVisible();
});

test("payments ledger: factory filter, plan snapshot, totals", async ({ page }) => {
  await page.goto(factoryUrl);
  await page.getByRole("link", { name: t.factory.viewPayments, exact: true }).click();
  await expect(page).toHaveURL(/\/payments\?factory_id=\d+/);
  await expect(page.locator("main")).toContainText(factoryName);
  const rows = page.getByTestId("payments-table").locator("tbody tr");
  await expect(rows).toHaveCount(2);
  await expect(page.getByTestId("payments-total")).toContainText("380 000");
  await expect(page.getByTestId("totals-by-plan")).toContainText(`E2E ${trialCode}`); // plan at payment time (D4)
  await expect(page.getByTestId("totals-by-plan")).toContainText(`E2E ${paidCode}`);
  await expectAccessible(page);

  await page.goto(`/payments?plan_id=${paidPlanId}`);
  await expect(page.getByTestId("payments-table").locator("tbody tr")).toHaveCount(1);
  await page.goto("/payments?plan_id=none");
  await expect(page.locator("main")).toContainText(t.payments.planNotRecorded);
});

test("customers: exact lookup only, reset a forgotten password", async ({ page }) => {
  await page.goto("/customers");
  await expect(page.getByRole("heading", { level: 1, name: t.customers.title })).toBeVisible();
  await expectAccessible(page);

  // An owner's phone is not a customer's: nothing is shown.
  await field(page, "login").fill(ownerPhone);
  await page.getByRole("button", { name: t.customers.find }).click();
  await expect(page.getByText(t.customers.notFound)).toBeVisible();
  await expect(page.getByTestId("customer-card")).toHaveCount(0);

  // The demo customer, typed the way people say a number.
  await field(page, "login").fill("+998 90 000 00 21");
  await page.getByRole("button", { name: t.customers.find }).click();
  await expect(page.getByTestId("customer-card")).toContainText("Demo Customer");
  await expectAccessible(page);

  const dialog = await openDialog(page, "customer-reset-password");
  await dialog.locator('[name="password"]').fill("client123");
  await dialog.locator('[name="password_confirmation"]').fill("client124");
  await dialog.getByRole("button", { name: t.customers.resetPassword }).click();
  await expect(dialog.getByText(t.validation.passwordMismatch)).toBeVisible();
  await dialog.locator('[name="password_confirmation"]').fill("client123");
  await dialog.getByRole("button", { name: t.customers.resetPassword }).click();
  await expect(page.getByRole("status").filter({ hasText: t.customers.reset })).toBeVisible();

  // A new lookup that finds nobody hides the previous customer at once.
  await field(page, "login").fill("nobody@example.invalid");
  await page.getByRole("button", { name: t.customers.find }).click();
  await expect(page.getByText(t.customers.notFound)).toBeVisible();
  await expect(page.getByTestId("customer-card")).toHaveCount(0);

  await page.goto("/audit?scope=platform&action=admin.customer_password_reset");
  await expect(page.getByTestId("audit-table")).toContainText("admin.customer_password_reset");
});

test("regions: a district opens on its own, below its norm only with a warning, and stays when the region closes", async ({ page }) => {
  await page.goto("/regions");
  await expect(page.getByRole("heading", { level: 1, name: t.regions.title })).toBeVisible();
  await expect(page.getByTestId("regions-table").locator("tbody tr")).toHaveCount(14);
  const andijan = page.locator('[data-region="andijan"]');
  await expect(andijan).toContainText(t.regions.status.closed);
  await expect(andijan).toContainText("0 / 16");
  await expectAccessible(page);

  await andijan.getByRole("link").click();
  await expect(page.getByRole("heading", { level: 1, name: "Andijon viloyati" })).toBeVisible();
  await expect(page.getByTestId("districts-table").locator("tbody tr")).toHaveCount(16);
  await expectAccessible(page);

  const asaka = page.locator('[data-district="asaka"]');
  let dialog = await openDialog(page, "district-switch-asaka");
  await expect(dialog).toContainText(t.regions.openDistrictRegionClosed);
  await expect(dialog).toContainText(t.regions.openDistrictNobody);
  await dialog.getByRole("button", { name: t.regions.turnOn }).click();
  await expect(asaka).toContainText(t.regions.on);
  await expect(page.getByTestId("open-count")).toContainText("1 / 16");
  await expect(page.getByText(t.regions.regionClosedNote)).toBeVisible();

  dialog = await openDialog(page, "region-switch");
  await dialog.getByRole("button", { name: t.regions.turnOn }).click();
  await expect(page.getByTestId("region-state")).toContainText(t.regions.on);
  await expect(page.getByText(t.regions.regionClosedNote)).toHaveCount(0);

  dialog = await openDialog(page, "district-norm-asaka");
  await dialog.locator('[name="required_factories"]').fill("0");
  await dialog.getByRole("button", { name: t.common.save }).click();
  await expect(dialog.locator('[name="required_factories"]')).toHaveAttribute("aria-invalid", "true");
  await dialog.locator('[name="required_factories"]').fill("4");
  await dialog.getByRole("button", { name: t.common.save }).click();
  await expect(asaka).toContainText("0 / 4");

  dialog = await openDialog(page, "region-switch");
  await dialog.getByRole("button", { name: t.regions.turnOff }).click();
  await expect(page.getByTestId("region-state")).toContainText(t.regions.off);
  await expect(asaka).toContainText(t.regions.on);
});

test("audit log: platform entries in full, factory-internal entries withheld", async ({ page }) => {
  await page.goto("/audit?scope=platform&action=subscription_plan.created");
  const row = page.getByTestId("audit-table").locator("tbody tr").first();
  await row.getByText(t.audit.showDetails).click();
  await expect(row.locator("pre")).toContainText(paidCode);
  await expectAccessible(page);

  await page.goto("/audit?scope=factory");
  const withheld = page.getByTestId("audit-table").locator('tbody tr[data-scope="factory"]');
  if ((await withheld.count()) > 0) {
    await expect(withheld.first()).toContainText(t.audit.withheld);
    await expect(withheld.first().locator("pre")).toHaveCount(0);
  }

  await page.goto(`${factoryUrl}`);
  await page.getByRole("link", { name: t.factory.viewAudit, exact: true }).click();
  await expect(page.getByTestId("audit-table")).toContainText("owner.password_reset");
});

test("unknown records show the not-found page", async ({ page }) => {
  await page.goto("/factories/999999999");
  await expect(page.getByTestId("not-found")).toBeVisible();
  await page.goto("/plans/999999999");
  await expect(page.getByTestId("not-found")).toBeVisible();
});
