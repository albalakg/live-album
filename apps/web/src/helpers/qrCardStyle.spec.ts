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
  const right = resolveQrCardStyle({ textAlign: "right" });
  const left = resolveQrCardStyle({ textAlign: "left" });
  if (right.textAlign !== "right" || left.textAlign !== "left") {
    errors.push("textAlign right/left must stay physical directions");
  }
  if (resolveQrCardStyle({ qrHPos: "start" }).qrHPos !== "right") {
    errors.push("legacy qrHPos start must map to the physical right edge");
  }
  if (resolveQrCardStyle({ qrHPos: "end" }).qrHPos !== "left") {
    errors.push("legacy qrHPos end must map to the physical left edge");
  }
  if (resolveQrCardStyle({ qrHPos: "right" }).qrHPos !== "right") {
    errors.push("physical qrHPos right must be kept");
  }
  if (resolveQrCardStyle({ qrHPos: "left" }).qrHPos !== "left") {
    errors.push("physical qrHPos left must be kept");
  }
  return { ok: errors.length === 0, errors };
}
