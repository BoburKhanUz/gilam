import AxeBuilder from "@axe-core/playwright";
import { expect, type Page } from "playwright/test";
import uz from "../src/lib/i18n/uz";

export const t = uz;

/** WCAG 2.1 A/AA scan of the current page; any violation fails. */
export async function expectAccessible(page: Page) {
  const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const summary = results.violations.map((v) => `${v.id} (${v.impact}): ${v.nodes.map((n) => n.target.join(" ")).slice(0, 3).join(", ")}`);
  expect(summary, "axe violations").toEqual([]);
}

/** Collects console errors, page errors and CSP violations for a test. */
export function watchConsole(page: Page): string[] {
  const problems: string[] = [];
  page.on("console", (m) => {
    if (m.type() === "error" && !/status of 404/.test(m.text())) problems.push(m.text());
  });
  page.on("pageerror", (e) => problems.push(e.message));
  return problems;
}

/** Opens the dialog behind a trigger (by test id) and returns it. */
export async function openDialog(page: Page, testId: string) {
  await page.getByTestId(testId).click();
  const dialog = page.locator("dialog[open]");
  await expect(dialog).toBeVisible();
  return dialog;
}

export const unique = () => `${Date.now().toString(36).toUpperCase()}${Math.floor(Math.random() * 1000)}`;
