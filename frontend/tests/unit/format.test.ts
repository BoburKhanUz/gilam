import { describe, expect, it } from "vitest";
import { date, dateTime, day, groupDigits, money, monthLabel, tashkentLocalToIso, tashkentNowLocal } from "@/lib/format";
import { dictionary } from "@/lib/i18n";

describe("formatting (Asia/Tashkent, whole soʻm)", () => {
  it("money groups digits and localizes the currency", () => {
    expect(money(199000, dictionary("uz"))).toBe("199 000 soʻm");
    expect(money(1234567, dictionary("ru"))).toBe("1 234 567 сум");
    expect(groupDigits(0)).toBe("0");
    expect(groupDigits(-5000)).toBe("−5 000");
  });

  it("dates are shown in Tashkent time", () => {
    expect(dateTime("2026-09-30T19:00:00+00:00")).toBe("01.10.2026 00:00");
    expect(date("2026-09-30T18:59:59Z")).toBe("30.09.2026");
    expect(dateTime(null)).toBe("—");
    expect(dateTime("garbage")).toBe("—");
    expect(day("2026-09-01")).toBe("01.09.2026");
  });

  it("month labels and datetime-local conversion", () => {
    expect(monthLabel("2026-09", dictionary("uz"))).toBe("Sentabr 2026");
    expect(monthLabel("2026-01", dictionary("ru"))).toBe("Январь 2026");
    expect(tashkentLocalToIso("2026-09-29T10:30")).toBe("2026-09-29T10:30:00+05:00");
    expect(tashkentLocalToIso("")).toBeNull();
    expect(tashkentLocalToIso("2026-13-40T99:99")).toBeNull();
    expect(tashkentNowLocal(new Date("2026-09-29T20:15:00Z"))).toBe("2026-09-30T01:15");
  });
});
