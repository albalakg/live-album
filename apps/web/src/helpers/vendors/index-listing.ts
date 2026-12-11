import type { ClaimRequestType } from "./types";

/** Copy for unverified index listings ("פרופיל אינדקס"): built from public information, not a SnapShare partner. */
export const INDEX_BADGE = "פרופיל אינדקס · לא מאומת";
export const INDEX_DISCLAIMER =
  "פרופיל זה מבוסס על מידע פומבי בלבד ואינו שותף רשמי של SnapShare. התמחור והזמינות מתעדכנים ישירות מול הספק.";
export const INDEX_CLAIM_LINK = "בעל העסק? קחו בעלות על הפרופיל או בקשו הסרה";
export const INDEX_PRICE_LABEL = "תמחור מול הספק";

export const CLAIM_TYPES: { key: ClaimRequestType; label: string }[] = [
  { key: "claim", label: "לקיחת בעלות ועדכון פרופיל" },
  { key: "removal", label: "בקשת הסרה מהאינדקס" },
];

/** Only http(s) links are ever rendered as an external link; anything else (javascript:, data:) is dropped. */
export function safeExternalUrl(raw: string | null | undefined): string | null {
  const value = (raw || "").trim();
  if (!value) return null;
  const withScheme = /^[a-z][a-z0-9+.-]*:/i.test(value) ? value : "https://" + value;
  try {
    const u = new URL(withScheme);
    return u.protocol === "https:" || u.protocol === "http:" ? u.toString() : null;
  } catch {
    return null;
  }
}

/** Instagram is stored as a handle ("@studio") or as a link. */
export function instagramUrl(raw: string | null | undefined): string | null {
  const value = (raw || "").trim();
  if (!value) return null;
  if (/^https?:\/\//i.test(value) || /instagram\.com/i.test(value)) return safeExternalUrl(value);
  const handle = value.replace(/^@/, "").replace(/[^A-Za-z0-9._]/g, "");
  return handle ? `https://instagram.com/${handle}` : null;
}

/** The one link the profile leads with: the vendor's own site, else their Instagram. */
export function primaryExternalLink(website: string | null | undefined, instagram: string | null | undefined): { url: string; label: string } | null {
  const site = safeExternalUrl(website);
  if (site) return { url: site, label: "לאתר של הספק" };
  const ig = instagramUrl(instagram);
  return ig ? { url: ig, label: "לאינסטגרם של הספק" } : null;
}
