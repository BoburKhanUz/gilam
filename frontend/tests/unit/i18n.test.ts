import { describe, expect, it } from "vitest";
import { dictionary, fmt, LOCALES } from "@/lib/i18n";

function leaves(value: unknown, path = ""): [string, unknown][] {
  if (value && typeof value === "object") return Object.entries(value).flatMap(([k, v]) => leaves(v, path ? `${path}.${k}` : k));
  return [[path, value]];
}

describe("dictionaries (D8: uz default + ru; externalized for English later)", () => {
  it("every locale has exactly the same keys, all non-empty strings", () => {
    const [uz, ...rest] = LOCALES.map((l) => leaves(dictionary(l)));
    for (const other of rest) expect(other.map(([k]) => k)).toEqual(uz.map(([k]) => k));
    for (const l of LOCALES) for (const [k, v] of leaves(dictionary(l))) expect(typeof v === "string" && v.trim().length > 0, `${l}:${k}`).toBe(true);
  });

  it("placeholders match across locales", () => {
    const ph = (s: unknown) => (String(s).match(/\{\w+\}/g) ?? []).sort().join();
    const ru = new Map(leaves(dictionary("ru")));
    for (const [k, v] of leaves(dictionary("uz"))) expect(ph(ru.get(k)), k).toBe(ph(v));
  });

  it("revenue wording is avoided (D6)", () => {
    for (const l of LOCALES) {
      const text = leaves(dictionary(l)).map(([, v]) => String(v)).join(" ").toLowerCase();
      expect(text).not.toMatch(/\bmrr\b|profit/);
    }
    expect(fmt("{a} / {b}", { a: 1 })).toBe("1 / {b}");
  });
});
