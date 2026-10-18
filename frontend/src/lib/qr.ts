import "server-only";
import qrcode from "qrcode-generator";
import type { QrMatrix } from "./types";

/**
 * A QR code drawn here on the server (Phase 16b): the two-factor key in its
 * otpauth:// URI never goes to a third-party service. Returns the dark
 * modules as one SVG path, with the standard four-module quiet zone; the
 * security page renders it as an inline SVG.
 */
export function qrMatrix(text: string): QrMatrix {
  const qr = qrcode(0, "M");
  qr.addData(text, "Byte");
  qr.make();
  const size = qr.getModuleCount();
  const margin = 4;
  let path = "";
  for (let row = 0; row < size; row++) {
    for (let col = 0; col < size; col++) {
      if (qr.isDark(row, col)) path += `M${col + margin} ${row + margin}h1v1h-1z`;
    }
  }
  return { side: size + margin * 2, path };
}
