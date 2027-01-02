/**
 * Printable QR card style overrides.
 * Missing / null fields resolve to today's look so saved cards stay unchanged.
 */

export type QrTextAlign = "right" | "center" | "left";
export type QrVAlign = "start" | "center" | "end";
export type QrPlaceV = "top" | "center" | "bottom";
/** Physical horizontal placement. `right` is the right edge of the card, even in RTL. */
export type QrPlaceH = "right" | "center" | "left";
export type QrFontId = "heebo" | "outfit" | "frank" | "amatic";

export interface QrCardStyle {
  nameSize: number;
  taglineSize: number;
  textColor: string | null;
  taglineColor: string | null;
  textAlign: QrTextAlign;
  textVAlign: QrVAlign;
  qrVPos: QrPlaceV;
  qrHPos: QrPlaceH;
  qrSize: number;
  fontFamily: QrFontId | "inherit";
  bold: boolean;
  qrForeground: string | null;
  overlayColor: string;
  overlayOpacity: number;
  cornerRadius: number;
  padding: number;
}

export const QR_CARD_FONT_OPTIONS: { value: QrFontId | "inherit"; label: string; stack: string }[] = [
  { value: "inherit", label: "ברירת המחדל של האפליקציה", stack: "inherit" },
  { value: "heebo", label: "Heebo", stack: '"Heebo", "Segoe UI", Tahoma, sans-serif' },
  { value: "outfit", label: "Outfit", stack: '"Outfit", "Heebo", sans-serif' },
  { value: "frank", label: "Frank Ruhl Libre", stack: '"Frank Ruhl Libre", Heebo, serif' },
  { value: "amatic", label: "Amatic SC", stack: '"Amatic SC", Heebo, cursive' },
];

export const QR_TEXT_ALIGN_OPTIONS: { value: QrTextAlign; label: string }[] = [
  { value: "right", label: "ימין" },
  { value: "center", label: "מרכז" },
  { value: "left", label: "שמאל" },
];

export const QR_TEXT_VALIGN_OPTIONS: { value: QrVAlign; label: string }[] = [
  { value: "start", label: "למעלה" },
  { value: "center", label: "מרכז" },
  { value: "end", label: "למטה" },
];

export const QR_PLACE_V_OPTIONS: { value: QrPlaceV; label: string }[] = [
  { value: "top", label: "למעלה" },
  { value: "center", label: "מרכז" },
  { value: "bottom", label: "למטה" },
];

export const QR_PLACE_H_OPTIONS: { value: QrPlaceH; label: string }[] = [
  { value: "right", label: "ימין" },
  { value: "center", label: "מרכז" },
  { value: "left", label: "שמאל" },
];

/** Palette presets already used across SnapShare host screens. */
export const QR_TEXT_COLOR_PRESETS: { value: string; label: string }[] = [
  { value: "#161310", label: "דיו" },
  { value: "#12100e", label: "אספרסו" },
  { value: "#5e564e", label: "מעושן" },
  { value: "#f3eee6", label: "שנהב" },
  { value: "#ffffff", label: "לבן" },
  { value: "#dc5b66", label: "ורד" },
  { value: "#c9a36a", label: "זהב" },
  { value: "#6e5228", label: "זהב כהה" },
];

export const QR_FG_PRESETS: { value: string; label: string }[] = [
  { value: "#12100e", label: "שחור" },
  { value: "#1c1612", label: "דיו" },
  { value: "#0e3b38", label: "ירוק כהה" },
  { value: "#1a2830", label: "כחול כהה" },
  { value: "#3e2428", label: "יין" },
];

/** Today's card look. Color null = follow the selected template. */
export const DEFAULT_QR_CARD_STYLE: QrCardStyle = {
  nameSize: 100,
  taglineSize: 100,
  textColor: null,
  taglineColor: null,
  textAlign: "center",
  textVAlign: "center",
  qrVPos: "center",
  qrHPos: "center",
  qrSize: 52,
  fontFamily: "inherit",
  bold: true,
  qrForeground: null,
  overlayColor: "#12100e",
  overlayOpacity: 0,
  cornerRadius: 22,
  padding: 15,
};

const HEX = /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/;

export function isHexColor(value: unknown): value is string {
  return typeof value === "string" && HEX.test(value.trim());
}

export function normalizeHex(value: string): string {
  const hex = value.trim();
  if (hex.length === 4) {
    return `#${hex[1]}${hex[1]}${hex[2]}${hex[2]}${hex[3]}${hex[3]}`.toLowerCase();
  }
  return hex.toLowerCase();
}

function clamp(n: number, min: number, max: number): number {
  return Math.min(max, Math.max(min, n));
}

function asNumber(value: unknown, fallback: number): number {
  const n = typeof value === "number" ? value : typeof value === "string" ? Number(value) : NaN;
  return Number.isFinite(n) ? n : fallback;
}

function asEnum<T extends string>(value: unknown, allowed: readonly T[], fallback: T): T {
  return typeof value === "string" && (allowed as readonly string[]).includes(value)
    ? (value as T)
    : fallback;
}

function asColorOrNull(value: unknown): string | null {
  if (value == null || value === "") return null;
  return isHexColor(value) ? normalizeHex(value) : null;
}

/**
 * Older saves used logical `start`/`end` for QR horizontal position.
 * In this RTL app those labels meant the right and left edges, so map them
 * to physical sides. `right`/`left`/`center` pass through unchanged.
 * textAlign was already stored as right/center/left (the labels the user clicked);
 * the old renderer flipped them, so those values are kept and now paint on the
 * side the user originally chose.
 */
export function normalizeQrHPos(value: unknown): QrPlaceH {
  if (value === "start" || value === "right") return "right";
  if (value === "end" || value === "left") return "left";
  if (value === "center") return "center";
  return DEFAULT_QR_CARD_STYLE.qrHPos;
}

/** Merge a saved payload (possibly partial / missing) onto today's defaults. */
export function resolveQrCardStyle(saved: unknown): QrCardStyle {
  const src = saved && typeof saved === "object" ? (saved as Record<string, unknown>) : {};
  const d = DEFAULT_QR_CARD_STYLE;
  return {
    nameSize: clamp(asNumber(src.nameSize, d.nameSize), 70, 160),
    taglineSize: clamp(asNumber(src.taglineSize, d.taglineSize), 70, 160),
    textColor: asColorOrNull(src.textColor),
    taglineColor: asColorOrNull(src.taglineColor),
    textAlign: asEnum(src.textAlign, ["right", "center", "left"], d.textAlign),
    textVAlign: asEnum(src.textVAlign, ["start", "center", "end"], d.textVAlign),
    qrVPos: asEnum(src.qrVPos, ["top", "center", "bottom"], d.qrVPos),
    qrHPos: normalizeQrHPos(src.qrHPos),
    qrSize: clamp(asNumber(src.qrSize, d.qrSize), 36, 72),
    fontFamily: asEnum(src.fontFamily, ["inherit", "heebo", "outfit", "frank", "amatic"], d.fontFamily),
    bold: typeof src.bold === "boolean" ? src.bold : d.bold,
    qrForeground: asColorOrNull(src.qrForeground),
    overlayColor: isHexColor(src.overlayColor) ? normalizeHex(String(src.overlayColor)) : d.overlayColor,
    overlayOpacity: clamp(asNumber(src.overlayOpacity, d.overlayOpacity), 0, 70),
    cornerRadius: clamp(asNumber(src.cornerRadius, d.cornerRadius), 0, 48),
    padding: clamp(asNumber(src.padding, d.padding), 8, 24),
  };
}

export function cloneQrCardStyle(style: QrCardStyle): QrCardStyle {
  return { ...style };
}

export function isDefaultQrCardStyle(style: QrCardStyle): boolean {
  const a = resolveQrCardStyle(style);
  const b = DEFAULT_QR_CARD_STYLE;
  return (Object.keys(b) as (keyof QrCardStyle)[]).every((key) => a[key] === b[key]);
}

export function fontStack(id: QrCardStyle["fontFamily"]): string {
  return QR_CARD_FONT_OPTIONS.find((f) => f.value === id)?.stack || "inherit";
}

export function hexLuminance(color: string): number {
  if (!isHexColor(color)) return 0;
  const full = normalizeHex(color).slice(1);
  const r = parseInt(full.slice(0, 2), 16);
  const g = parseInt(full.slice(2, 4), 16);
  const b = parseInt(full.slice(4, 6), 16);
  return (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
}

export function isLightHex(color: string): boolean {
  return hexLuminance(color) > 0.45;
}

/**
 * Keep QR modules dark enough to scan. Light colours are replaced with ink.
 * Returns the colour that will actually be painted.
 */
export function scannableQrForeground(requested: string | null | undefined, templateColor?: string): string {
  const raw = (requested && isHexColor(requested) ? requested : templateColor) || "#12100e";
  return isLightHex(raw) ? "#12100e" : normalizeHex(raw);
}

export function qrForegroundWasAdjusted(requested: string | null | undefined, templateColor?: string): boolean {
  const raw = (requested && isHexColor(requested) ? requested : templateColor) || "#12100e";
  return isLightHex(raw);
}

/** Payload stored on the backend. Defaults are sent explicitly so a reset persists. */
export function serializeQrCardStyle(style: QrCardStyle): QrCardStyle {
  return resolveQrCardStyle(style);
}
