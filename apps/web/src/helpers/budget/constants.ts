import type { BudgetTab } from "./types";

export const GIFT_PARTIC = 0.93;

export const KIND_COLORS: Record<string, string> = {
  check: "#12100e",
  bit: "#1f6b5a",
  paybox: "#3f5f8f",
  cash: "#8a6a2f",
  transfer: "#6b3a6b",
  bank: "#6b3a6b",
  card: "#3f5f8f",
};

export const TAB_LEDE: Record<BudgetTab, string> = {
  overview: "תמונת מצב אחת: כמה תכננתם, כמה סגרתם, כמה שולם, ומה מגיע בשבועות הקרובים.",
  expenses: "כל ההוצאות לפי קטגוריות. לחצו על שורה כדי לערוך, ואפשר להוסיף או למחוק כל דבר.",
  vendors: "חוזים ולוח תשלומים לכל ספק: מקדמות, תשלומים, תאריכי יעד, ומה כבר שולם.",
  income: "מתנות, צ׳קים, Bit ו-PayBox מהאורחים, לפי אורח וקבוצה. SnapShare לא מעבירה כסף ורק מתעדת.",
  forecast: "כמה צריך להגיע כדי לצאת בלי חור? שחקו עם מספר האורחים והמתנה הממוצעת.",
  templates: "נקודת פתיחה לפי סוג האירוע, עם טווחי מחירים מהשוק הישראלי. הכול ניתן לעריכה.",
};

export const ALL_TABS: { id: BudgetTab; label: string; short: string }[] = [
  { id: "overview", label: "סקירה", short: "סקירה" },
  { id: "expenses", label: "הוצאות", short: "הוצאות" },
  { id: "vendors", label: "ספקים ותשלומים", short: "ספקים" },
  { id: "income", label: "הכנסות ומתנות", short: "הכנסות" },
  { id: "forecast", label: "תחזית ונקודת איזון", short: "תחזית" },
  { id: "templates", label: "תבניות", short: "תבניות" },
];

export const TERMS_CHECKS = [
  "כמה המקדמה, ומה היא מכסה",
  "מה קורה אם אתם מבטלים או דוחים: האם המקדמה עוברת לתאריך חדש",
  "מה קורה אם הספק מבטל: החזר מלא או ספק מחליף",
  "מתי משלמים את היתרה, ומי מעביר אותה ביום האירוע",
  "קבלה או חשבונית על כל תשלום",
  "בצילום: שלושה תשלומים והשארת לפחות 50% עד קבלת התוצר הסופי",
];

export const ICONS = {
  plus: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>`,
  check: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>`,
  warn: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4 3 19.5h18z"/><path d="M12 10v4.5M12 17.2h.01"/></svg>`,
  edit: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>`,
  trash: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7h14M10 7V4.5h4V7M7 7l1 13h8l1-13"/></svg>`,
  info: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.8h.01"/></svg>`,
  task: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12.5l2.7 2.7L16 9.5"/></svg>`,
  chev: `<svg class="chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M7 10l5 5 5-5"/></svg>`,
  ext: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>`,
};

export const TPL_ICONS: Record<string, string> = {
  rings: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="9" cy="14" r="5"/><circle cx="15" cy="14" r="5"/><path d="M7.5 5.5 9 8l1.5-2.5z"/></svg>`,
  star: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.9L12 17l-5.2 2.7 1-5.9-4.3-4.1 5.9-.8z"/></svg>`,
  leaf: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 19c0-8 5-13 14-14 0 9-5 14-13 14z"/><path d="M5 19c3-4 6-6 9-8"/></svg>`,
  cake: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M5 20v-7h14v7zM5 16.5c2 1.5 3.5-1.5 7 0s5-1.5 7 0M12 13V9M12 6.5c1-1 1-2 0-3-1 1-1 2 0 3z"/></svg>`,
  building: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M5 20V5h9v15M14 10h5v10M8 9h3M8 13h3M8 17h3M16.5 14h.01M16.5 17h.01M3 20h18"/></svg>`,
};

export const EVENT_TYPE_ICON: Record<string, string> = {
  wedding: "rings",
  bar: "star",
  barmitzvah: "star",
  brit: "leaf",
  birthday: "cake",
  corporate: "building",
  corp: "building",
};
