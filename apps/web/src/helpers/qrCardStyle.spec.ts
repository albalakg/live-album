import {
  DEFAULT_QR_CARD_STYLE,
  isDefaultQrCardStyle,
  resolveQrCardStyle,
  scannableQrForeground,
} from "./qrCardStyle";

/** Unit checks for backward-compatible QR card style defaults. */
export function runQrCardStyleUnitChecks(): { ok: boolean; errors: string[] } {
  const errors: string[] = [];
  const missing = resolveQrCardStyle(undefined);
  if (!isDefaultQrCardStyle(missing)) {
    errors.push("missing saved style must resolve to today's defaults");
  }
  const empty = resolveQrCardStyle({});
  if (empty.qrSize !== 52 || empty.padding !== 15 || empty.cornerRadius !== 22) {
    errors.push("empty object must keep default QR size, padding, and radius");
  }
  if (empty.textColor !== null || empty.qrForeground !== null) {
    errors.push("empty object must keep template colours (null overrides)");
  }
  const partial = resolveQrCardStyle({ nameSize: 130, textAlign: "right" });
  if (partial.nameSize !== 130 || partial.textAlign !== "right") {
    errors.push("partial saved style must keep provided fields");
  }
  if (partial.taglineSize !== DEFAULT_QR_CARD_STYLE.taglineSize) {
    errors.push("partial saved style must fill remaining fields from defaults");
  }
  const clamped = resolveQrCardStyle({ qrSize: 200, overlayOpacity: -4, nameSize: 12 });
  if (clamped.qrSize !== 72 || clamped.overlayOpacity !== 0 || clamped.nameSize !== 70) {
    errors.push("out-of-range values must clamp");
  }
  if (scannableQrForeground("#f3eee6") !== "#12100e") {
    errors.push("light QR foreground must be replaced so the code stays scannable");
  }
  if (scannableQrForeground("#1c1612") !== "#1c1612") {
    errors.push("dark QR foreground must be kept");
  }
  return { ok: errors.length === 0, errors };
}
