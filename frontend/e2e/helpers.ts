import { createHmac } from "node:crypto";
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

const BASE32 = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";

function base32(text: string): Buffer {
  let bits = "";
  for (const char of text.replace(/[\s=]/g, "").toUpperCase()) bits += BASE32.indexOf(char).toString(2).padStart(5, "0");
  const bytes: number[] = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(bytes);
}

/** Phase 16b: what an authenticator app shows for a 30-second step (RFC 6238: SHA1, 6 digits). */
export function totpAt(secret: string, step: number): string {
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(step));
  const hash = createHmac("sha1", base32(secret)).update(counter).digest();
  const offset = hash[19] & 0x0f;
  const binary = ((hash[offset] & 0x7f) << 24) | (hash[offset + 1] << 16) | (hash[offset + 2] << 8) | hash[offset + 3];
  return String(binary % 1_000_000).padStart(6, "0");
}

const currentStep = () => Math.floor(Date.now() / 30_000);

/**
 * A code the server has not accepted yet: each step works once, so after
 * `last` comes a later step — waiting for the clock while that step is
 * still beyond the accepted window (now + 1).
 */
export async function freshCode(secret: string, last: number | null): Promise<{ code: string; step: number }> {
  const step = Math.max(currentStep(), (last ?? 0) + 1);
  while (step > currentStep() + 1) await new Promise((resolve) => setTimeout(resolve, 1_000));
  return { code: totpAt(secret, step), step };
}

/** Six digits that are no valid code right now. */
export function wrongCode(secret: string): string {
  const valid = [-1, 0, 1, 2].map((offset) => totpAt(secret, currentStep() + offset));
  let n = 0;
  while (valid.includes(String(n).padStart(6, "0"))) n++;
  return String(n).padStart(6, "0");
}
