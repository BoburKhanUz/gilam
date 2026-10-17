import { describe, expect, it } from "vitest";
import { qrMatrix } from "@/lib/qr";

const URI = "otpauth://totp/Carpet%20Platform:boss%40example.uz?secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP&issuer=Carpet%20Platform&algorithm=SHA1&digits=6&period=30";

/** The dark modules the path draws, as "row,col" (without the quiet zone). */
function cells(path: string, margin = 4): Set<string> {
  const dark = new Set<string>();
  for (const [, col, row] of path.matchAll(/M(\d+) (\d+)h1v1h-1z/g)) dark.add(`${Number(row) - margin},${Number(col) - margin}`);
  return dark;
}

describe("QR code of the two-factor key (Phase 16b)", () => {
  it("is drawn here: square modules only, a quiet zone, the same every time", () => {
    const qr = qrMatrix(URI);
    expect(qr.path).toMatch(/^(M\d+ \d+h1v1h-1z)+$/);
    expect(qr).toEqual(qrMatrix(URI));
    expect(qrMatrix(`${URI}x`).path).not.toBe(qr.path);
    const size = qr.side - 8;
    expect((size - 17) % 4).toBe(0);
    for (const cell of cells(qr.path)) {
      const [row, col] = cell.split(",").map(Number);
      expect(row >= 0 && row < size && col >= 0 && col < size).toBe(true);
    }
  });

  it("has the three finder patterns a scanner looks for", () => {
    const qr = qrMatrix(URI);
    const dark = cells(qr.path);
    const size = qr.side - 8;
    // 7×7: dark ring, light ring, dark 3×3 centre.
    const finder = (top: number, left: number) => {
      for (let r = 0; r < 7; r++) {
        for (let c = 0; c < 7; c++) {
          const ring = Math.max(Math.abs(r - 3), Math.abs(c - 3));
          expect(dark.has(`${top + r},${left + c}`), `finder at ${top},${left}: ${r},${c}`).toBe(ring !== 2);
        }
      }
    };
    finder(0, 0);
    finder(0, size - 7);
    finder(size - 7, 0);
  });
});
