import type { EventStatus, PlanSlug, UserStatus } from "@/types/admin-api";

export const PLAN_FILTERS: { id: number; slug: PlanSlug; label: string }[] = [
  { id: 1, slug: "trial", label: "ניסיון" },
  { id: 2, slug: "classic", label: "קלאסי" },
  { id: 3, slug: "premium", label: "פרימיום" },
];

export const PLAN_LABELS: Record<PlanSlug, string> = {
  trial: "ניסיון",
  classic: "קלאסי",
  premium: "פרימיום",
  other: "אחר",
};

export const USER_STATUS_LABELS: Record<UserStatus, string> = {
  active: "פעיל",
  pending: "ממתין לאימות",
  disabled: "מושבת",
  other: "אחר",
};

export const EVENT_STATUS_LABELS: Record<EventStatus, string> = {
  pending: "ממתין",
  ready: "מוכן",
  in_progress: "בתהליך",
  active: "פעיל",
  inactive: "ארכיון / כבוי",
  closed: "סגור",
  blocked: "חסום",
  other: "אחר",
};

export const EVENT_STATUS_FILTERS: EventStatus[] = [
  "pending",
  "ready",
  "in_progress",
  "active",
  "inactive",
];

/** Same ids as QR_EVENT_TYPES in apps/web. */
export const EVENT_TYPE_LABELS: Record<string, string> = {
  wedding: "חתונה",
  barmitzvah: "בר / בת מצווה",
  birthday: "יום הולדת",
  brit: "ברית ובריתה",
  corporate: "אירוע חברה",
  party: "מסיבה",
  festival: "פסטיבל",
};

export function eventTypeLabel(type: string | null | undefined): string {
  if (!type) return "לא צוין";
  return EVENT_TYPE_LABELS[type] ?? type;
}

export const AUDIT_ACTION_LABELS: Record<string, string> = {
  "user.update": "עריכת פרטי משתמש",
  "user.disable": "השבתת משתמש",
  "user.enable": "הפעלת משתמש",
  "user.password_reset_link": "קישור לאיפוס סיסמה",
  "event.features": "שינוי פיצ׳רים",
  "event.archive": "העברה לארכיון",
  "event.unarchive": "החזרה מהארכיון",
  "vendor.create": "הוספת ספק",
  "vendor.update": "עריכת ספק",
  "vendor.status": "שינוי סטטוס ספק",
  "vendor.delete": "מחיקת ספק",
  "vendor.claim_request.approved": "אישור בקשת בעלות / הסרה",
  "vendor.claim_request.rejected": "דחיית בקשת בעלות / הסרה",
};

export const VENDOR_STATUS_LABELS: Record<string, string> = {
  draft: "טיוטה",
  pending: "ממתין לאישור",
  active: "פעיל",
  suspended: "מושהה",
  rejected: "נדחה",
};

export function fullName(person: { first_name: string; last_name: string }): string {
  return `${person.first_name} ${person.last_name}`.trim() || "ללא שם";
}

export const LISTING_SOURCE_LABELS: Record<string, string> = {
  self_registered: "רישום עצמי",
  public_index: "פרופיל אינדקס (לא מאומת)",
};
