import { mkdirSync } from "node:fs";
import { chromium, type FullConfig } from "playwright/test";
import { admin } from "./env";

/** One Super Admin sign-in for the admin project (the API allows 5 logins/min per account). */
export default async function globalSetup(config: FullConfig) {
  // Phase 15 (QF3): the suite creates plans, factories and payments; it runs
  // only against the throwaway database of e2e/run-isolated.sh (`npm run e2e`).
  if (process.env.E2E_ISOLATED !== "1") {
    throw new Error("Run the e2e suite with `npm run e2e`: it creates a throwaway database and never touches the development one.");
  }
  if (!admin.login || !admin.password) throw new Error("Set E2E_ADMIN_LOGIN and E2E_ADMIN_PASSWORD (or E2E_ADMIN_PASSWORD_FILE)");
  const baseURL = config.projects[0].use.baseURL!;
  const browser = await chromium.launch();
  const page = await browser.newPage();
  await page.goto(`${baseURL}/login`);
  await page.fill("#login", admin.login);
  await page.fill("#password", admin.password);
  await Promise.all([page.waitForURL(`${baseURL}/`), page.click("button[type=submit]")]);
  mkdirSync("e2e/.auth", { recursive: true });
  await page.context().storageState({ path: "e2e/.auth/admin.json" });
  await browser.close();
}
