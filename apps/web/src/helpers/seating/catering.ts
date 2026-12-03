/** Catering numbers from the guest list: totals, the menu filter and the per-table report rows. */
import { CrmGuest } from "./types";

export type CateringScope = "confirmed" | "all";
export type MenuFilter = "all" | "kids" | "veg" | "vegan" | "allergy" | "missing";

export interface CateringTotals {
  people: number;
  kids: number;
  adults: number;
  vegetarian: number;
  vegan: number;
  regular: number;
  allergyGuests: number;
  /** confirmed invitations nobody answered the menu questions for */
  missing: number;
}

export const MENU_FILTER_LABELS: Record<MenuFilter, string> = {
  all: "תפריט: הכל",
  kids: "יש ילדים",
  veg: "צמחוני",
  vegan: "טבעוני",
  allergy: "אלרגיות",
  missing: "חסר מידע על תפריט",
};

/** Declined and cancelled invitations never count for the caterer. "confirmed" = coming; "all" adds invited and maybe. */
export function inCateringScope(g: CrmGuest, scope: CateringScope): boolean {
  return scope === "confirmed" ? g.status === 1 : g.status === 0 || g.status === 1 || g.status === 3;
}

export function regularCount(g: CrmGuest): number {
  return Math.max(0, g.party_size - g.vegetarian_count - g.vegan_count);
}

export function cateringTotals(guests: CrmGuest[], scope: CateringScope): CateringTotals {
  const t: CateringTotals = { people: 0, kids: 0, adults: 0, vegetarian: 0, vegan: 0, regular: 0, allergyGuests: 0, missing: 0 };
  guests.forEach((g) => {
    if (!inCateringScope(g, scope)) return;
    t.people += g.party_size;
    t.kids += g.kids_count;
    t.vegetarian += g.vegetarian_count;
    t.vegan += g.vegan_count;
    if (g.allergies) t.allergyGuests += 1;
    if (g.status === 1 && !g.menu_answered) t.missing += 1;
  });
  t.adults = t.people - t.kids;
  t.regular = t.people - t.vegetarian - t.vegan;
  return t;
}

export function guestMatchesMenu(g: CrmGuest, f: MenuFilter): boolean {
  switch (f) {
    case "kids":
      return g.kids_count > 0;
    case "veg":
      return g.vegetarian_count > 0;
    case "vegan":
      return g.vegan_count > 0;
    case "allergy":
      return !!g.allergies;
    case "missing":
      return g.status === 1 && !g.menu_answered;
    default:
      return true;
  }
}

export const MENU_SOURCE_LABELS: Record<string, string> = {
  whatsapp: "נענה בוואטסאפ",
  web: "נענה בקישור האישי",
  host: "עודכן מתשובה בשיחה",
  manual: "הוזן ידנית",
  excel: "יובא מאקסל",
};

export const CATERING_HEADERS = ["שולחן", "אנשים", "מבוגרים", "ילדים", "צמחוני", "טבעוני", "רגיל", "אלרגיות"];
export const CATERING_WIDTHS = [16, 9, 10, 9, 9, 9, 9, 48];

const UNSEATED = "לא הושבו";

/** One row per table (natural order), unseated guests last, then a totals row. Allergies list the guest names. */
export function cateringTableRows(guests: CrmGuest[], scope: CateringScope): (string | number | null)[][] {
  const by = new Map<string, CrmGuest[]>();
  guests
    .filter((g) => inCateringScope(g, scope))
    .forEach((g) => {
      const key = g.table_label || UNSEATED;
      by.set(key, (by.get(key) || []).concat(g));
    });
  const keys = Array.from(by.keys()).sort((a, b) => {
    if (a === UNSEATED) return 1;
    if (b === UNSEATED) return -1;
    return a.localeCompare(b, "he", { numeric: true });
  });
  const rows: (string | number | null)[][] = [CATERING_HEADERS.slice()];
  keys.forEach((k) => {
    const list = by.get(k) || [];
    const t = cateringTotals(list, "all");
    rows.push([k, t.people, t.adults, t.kids, t.vegetarian, t.vegan, t.regular, list.filter((g) => g.allergies).map((g) => `${g.full_name}: ${g.allergies}`).join(" · ")]);
  });
  const all = cateringTotals(guests, scope);
  rows.push([]);
  rows.push(["סה״כ", all.people, all.adults, all.kids, all.vegetarian, all.vegan, all.regular, all.allergyGuests ? `${all.allergyGuests} הזמנות עם אלרגיה` : ""]);
  if (all.missing) rows.push(["חסר מידע על תפריט", all.missing, null, null, null, null, null, "הזמנות שאישרו הגעה ולא ענו על שאלות התפריט"]);
  return rows;
}
