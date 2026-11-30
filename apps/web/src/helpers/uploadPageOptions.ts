/**
 * Guest upload page cover text: where the event name and date sit and their colours.
 * Stored on event_configs.upload_page_options (JSON), sent as a JSON string on update.
 */
import type { IEvent } from "@/helpers/interfaces";

export type CoverTextPosition = "top" | "bottom";
export type CoverTextKey = "name" | "date";

export interface CoverTextStyle {
  position: CoverTextPosition;
  color: string;
}

export type UploadPageOptions = Record<CoverTextKey, CoverTextStyle>;

/** Light text on the dark scrim over the cover is the safe default. */
export const DEFAULT_COVER_TEXT_COLOR = "#ffffff";

export const DEFAULT_UPLOAD_PAGE_OPTIONS: UploadPageOptions = {
  name: { position: "bottom", color: DEFAULT_COVER_TEXT_COLOR },
  date: { position: "bottom", color: DEFAULT_COVER_TEXT_COLOR },
};

/** Swatches offered in settings; all light enough for the dark scrim except the last two. */
export const COVER_TEXT_SWATCHES: { value: string; label: string }[] = [
  { value: "#ffffff", label: "לבן" },
  { value: "#f6f1e8", label: "שמנת" },
  { value: "#f3d9a4", label: "זהב בהיר" },
  { value: "#ffc9cf", label: "ורוד בהיר" },
  { value: "#cfe8ff", label: "תכלת" },
  { value: "#161310", label: "שחור" },
  { value: "#7a1f2b", label: "בורדו" },
];

const HEX = /^#[0-9a-fA-F]{6}$/;

export function isHexColor(value: unknown): value is string {
  return typeof value === "string" && HEX.test(value);
}

function readStyle(raw: unknown, fallback: CoverTextStyle): CoverTextStyle {
  const src = (raw && typeof raw === "object" ? raw : {}) as Record<string, unknown>;
  const position =
    src.position === "top" || src.position === "bottom"
      ? src.position
      : fallback.position;
  const color = isHexColor(src.color) ? src.color.toLowerCase() : fallback.color;
  return { position, color };
}

export function parseUploadPageOptions(raw: unknown): UploadPageOptions {
  let value = raw;
  if (typeof value === "string") {
    try {
      value = JSON.parse(value);
    } catch (e) {
      value = null;
    }
  }
  const src = (value && typeof value === "object" ? value : {}) as Record<string, unknown>;
  return {
    name: readStyle(src.name, DEFAULT_UPLOAD_PAGE_OPTIONS.name),
    date: readStyle(src.date, DEFAULT_UPLOAD_PAGE_OPTIONS.date),
  };
}

export function uploadPageOptionsOf(event: IEvent | null | undefined): UploadPageOptions {
  const cfg = (event?.config ?? {}) as unknown as Record<string, unknown>;
  return parseUploadPageOptions(cfg.upload_page_options);
}

/** Relative luminance (WCAG) of a #rrggbb colour, 0..1. */
export function luminance(hex: string): number {
  if (!isHexColor(hex)) return 1;
  const ch = [1, 3, 5].map((i) => {
    const c = parseInt(hex.slice(i, i + 2), 16) / 255;
    return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
  });
  return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
}

/** The cover always sits under a dark scrim, so dark text risks disappearing. */
export function isDarkTextColor(hex: string): boolean {
  return luminance(hex) < 0.35;
}

/** Ink that reads on top of a given swatch (for the swatch tick mark). */
export function inkOn(hex: string): string {
  return luminance(hex) > 0.45 ? "#161310" : "#ffffff";
}

/** A soft shadow that keeps the chosen colour readable on any cover. */
export function coverTextShadow(hex: string): string {
  return isDarkTextColor(hex)
    ? "0 0 2px rgba(255,255,255,.9), 0 2px 14px rgba(255,255,255,.55)"
    : "0 2px 4px rgba(18,16,14,.45), 0 4px 18px rgba(18,16,14,.4)";
}
