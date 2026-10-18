import { defineConfig, devices } from "playwright/test";

/**
 * End-to-end tests against a running stack (docker compose --profile web
 * up -d, or `next start`). Playwright comes from the environment (D10).
 * Credentials: E2E_ADMIN_LOGIN + E2E_ADMIN_PASSWORD[_FILE]; optional
 * E2E_OWNER_LOGIN + E2E_OWNER_PASSWORD[_FILE] for the non-admin refusal.
 * The tests create plans and factories prefixed "E2E": run them with
 * `npm run e2e` (e2e/run-isolated.sh), which gives every run its own
 * throwaway database and removes it afterwards (Phase 15, QF3).
 */
export default defineConfig({
  testDir: ".",
  outputDir: "../test-results",
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  reporter: [["list"]],
  globalSetup: "./global-setup.ts",
  use: {
    baseURL: process.env.E2E_BASE_URL ?? "http://localhost:3000",
    locale: "uz-UZ",
    timezoneId: "Asia/Tashkent",
    trace: "retain-on-failure",
    ...devices["Desktop Chrome"],
    viewport: { width: 1280, height: 800 },
  },
  projects: [
    { name: "auth", testMatch: /auth\.spec\.ts/ },
    { name: "admin", testMatch: /admin\.spec\.ts/, use: { storageState: "e2e/.auth/admin.json" }, dependencies: ["auth"] },
    // Phase 15 (QF8): navigation, sessions and outages — after the others (it pauses the API once).
    { name: "navigation", testMatch: /navigation\.spec\.ts/, use: { storageState: "e2e/.auth/admin.json" }, dependencies: ["admin"] },
    // Phase 16b: two-factor authentication of a third Super Admin, signed in by the test itself.
    { name: "two-factor", testMatch: /two-factor\.spec\.ts/, dependencies: ["navigation"] },
  ],
});
