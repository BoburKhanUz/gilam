import { describe, expect, it } from "vitest";
import { safeNext, sameOrigin } from "@/lib/origin";

describe("CSRF origin check and redirect targets", () => {
  it("accepts only the same host", () => {
    expect(sameOrigin(new Headers({ origin: "http://localhost:3000", host: "localhost:3000" }))).toBe(true);
    expect(sameOrigin(new Headers({ origin: "https://admin.example", host: "internal:3000", "x-forwarded-host": "admin.example" }))).toBe(true);
    expect(sameOrigin(new Headers({ origin: "http://evil.example", host: "localhost:3000" }))).toBe(false);
    expect(sameOrigin(new Headers({ host: "localhost:3000" }))).toBe(false);
    expect(sameOrigin(new Headers({ origin: "null", host: "localhost:3000" }))).toBe(false);
    // no-referrer policy: a same-origin form POST carries Origin: null + Sec-Fetch-Site.
    expect(sameOrigin(new Headers({ origin: "null", host: "localhost:3000", "sec-fetch-site": "same-origin" }))).toBe(true);
    expect(sameOrigin(new Headers({ origin: "null", host: "localhost:3000", "sec-fetch-site": "cross-site" }))).toBe(false);
    expect(sameOrigin(new Headers({ origin: "http://evil.example", host: "localhost:3000", "sec-fetch-site": "same-origin" }))).toBe(false);
  });

  it("never redirects off-site", () => {
    expect(safeNext("/factories?page=2")).toBe("/factories?page=2");
    expect(safeNext("//evil.example")).toBe("/");
    expect(safeNext("/\\evil.example")).toBe("/");
    expect(safeNext("https://evil.example")).toBe("/");
    expect(safeNext("/login")).toBe("/");
    expect(safeNext(null)).toBe("/");
  });
});
