import type { PriceUnit, VendorEventStatus } from "./types";

const nf = new Intl.NumberFormat("he-IL");

export function ils(n: number | null | undefined): string {
  if (n === null || n === undefined || Number.isNaN(n)) return "";
  return "₪" + nf.format(Math.round(n));
}

export function unitLabel(unit: PriceUnit): string {
  return unit === "head" ? "לסועד" : "לאירוע";
}

export const STATUS_META: Record<VendorEventStatus, { label: string; pill: string }> = {
  saved: { label: "נשמר", pill: "pill-mute" },
  sent: { label: "נשלחה פנייה", pill: "pill-info" },
  quote: { label: "התקבלה הצעה", pill: "pill-warn" },
  booked: { label: "נסגר", pill: "pill-ok" },
  declined: { label: "לא מתאים", pill: "pill-err" },
};

export const STATUS_ORDER: VendorEventStatus[] = ["saved", "sent", "quote", "booked", "declined"];

/** "חמישי, 27.05.2027" */
export function hebDate(iso: string | null | undefined, withDay = true): string {
  if (!iso) return "";
  const d = new Date(iso.slice(0, 10) + "T12:00:00");
  if (Number.isNaN(d.getTime())) return "";
  const days = ["ראשון", "שני", "שלישי", "רביעי", "חמישי", "שישי", "שבת"];
  const dd = String(d.getDate()).padStart(2, "0");
  const mm = String(d.getMonth() + 1).padStart(2, "0");
  const base = `${dd}.${mm}.${d.getFullYear()}`;
  return withDay ? `${days[d.getDay()]}, ${base}` : base;
}

export function shortDate(iso: string | null | undefined): string {
  if (!iso) return "";
  const d = new Date(iso.slice(0, 10) + "T12:00:00");
  return `${String(d.getDate()).padStart(2, "0")}.${String(d.getMonth() + 1).padStart(2, "0")}`;
}

export function responseLabel(h: number | null | undefined): string {
  if (h === null || h === undefined) return "";
  return h <= 1 ? "שעה" : `${h} שעות`;
}
