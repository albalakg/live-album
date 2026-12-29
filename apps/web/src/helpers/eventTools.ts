import Time from "@/helpers/time";
import { reactive } from "vue";
import {
  isSeatingEnabled,
  isWhatsAppMessagingEnabled,
} from "@/helpers/features";

export type EventTypeId =
  | "wedding"
  | "barmitzvah"
  | "brit"
  | "birthday"
  | "corporate"
  | "party"
  | "festival";

export type EventToolId =
  | "guests"
  | "tasks"
  | "budget"
  | "vendors"
  | "page"
  | "std"
  | "msg"
  | "seat"
  | "album"
  | "live"
  | "qr"
  | "trivia";

export interface EventTypeOption {
  id: EventTypeId;
  label: string;
  hint: string;
  suggestedName: string;
  icon: string;
}

export interface EventToolDefinition {
  id: EventToolId;
  name: string;
  navLabel: string;
  desc: string;
  path: string;
  paidNote?: string;
}

export interface VenueCatalogItem {
  id: string;
  name: string;
  address: string;
  city: string;
  region: string;
  x: number;
  y: number;
}

export interface SetupDraft {
  eventType: EventTypeId;
  name: string;
  date: string;
  time: string;
  guestEstimate: string;
  stage: string;
  venueName: string;
  venueAddress: string;
  chosenTools: EventToolId[];
}

export const EVENT_TYPES: EventTypeOption[] = [
  {
    id: "wedding",
    label: "חתונה",
    hint: "אירוסין, חינה וחתונה",
    suggestedName: "החתונה של ",
    icon: "rings",
  },
  {
    id: "barmitzvah",
    label: "בר / בת מצווה",
    hint: "טקס וחגיגה",
    suggestedName: "בר המצווה של ",
    icon: "star",
  },
  {
    id: "brit",
    label: "ברית / בריתה",
    hint: "אירוע קצר ומשפחתי",
    suggestedName: "הברית של ",
    icon: "baby",
  },
  {
    id: "birthday",
    label: "יום הולדת",
    hint: "כולל ימי הולדת עגולים",
    suggestedName: "יום ההולדת של ",
    icon: "cake",
  },
  {
    id: "corporate",
    label: "אירוע חברה",
    hint: "כנס, השקה, ערב צוות",
    suggestedName: "אירוע החברה ",
    icon: "brief",
  },
  {
    id: "party",
    label: "מסיבה",
    hint: "מסיבת רווקות, מסיבת סיום",
    suggestedName: "המסיבה של ",
    icon: "music",
  },
  {
    id: "festival",
    label: "פסטיבל",
    hint: "אירוע פתוח לקהל",
    suggestedName: "פסטיבל ",
    icon: "flag",
  },
];

export const ALL_EVENT_TOOLS: EventToolDefinition[] = [
  {
    id: "guests",
    name: "אורחים ואישורי הגעה",
    navLabel: "אורחים",
    desc: "רשימת מוזמנים, ייבוא מאקסל, קבוצות, העדפות תזונה ודוח קייטרינג.",
    path: "/event/guests",
  },
  {
    id: "tasks",
    name: "משימות",
    navLabel: "משימות",
    desc: "רשימת משימות מוכנה לפי סוג האירוע עם תאריכי יעד ומעקב.",
    path: "/event/tasks",
  },
  {
    id: "budget",
    name: "תקציב",
    navLabel: "תקציב",
    desc: "תקציב התחלתי לפי סוג האירוע, מעקב הוצאות, מקדמות ויתרות.",
    path: "/event/budget",
  },
  {
    id: "vendors",
    name: "ספקים",
    navLabel: "ספקים",
    desc: "קטלוג ספקים מותאם לסוג האירוע, שמירת מועדפים וניהול הצעות.",
    path: "/event/vendors",
  },
  {
    id: "page",
    name: "דף אירוע לאורחים",
    navLabel: "דף אירוע",
    desc: "עורך מלא לדף הזמנה דיגיטלי עם עיצוב, תוכן, ניווט ואישור הגעה.",
    path: "/event/page",
  },
  {
    id: "std",
    name: "Save the Date",
    navLabel: "Save the Date",
    desc: "עיצוב כרטיס «שמרו את התאריך» לשליחה מוקדמת לאורחים.",
    path: "/event/save-the-date",
  },
  {
    id: "msg",
    name: "הודעות לאורחים",
    navLabel: "הודעות לאורחים",
    desc: "שליחת הזמנות, תזכורות ואישורי הגעה ב-WhatsApp לפי קבוצות.",
    path: "/event/messages",
    paidNote: "WhatsApp Pro ₪129 · תוספת ₪59",
  },
  {
    id: "seat",
    name: "הושבה",
    navLabel: "הושבה",
    desc: "מפת אולם אינטראקטיבית, שולחנות, אילוצים, שיבוץ חכם וייצוא.",
    path: "/event/seating",
  },
  {
    id: "album",
    name: "אלבום האירוע",
    navLabel: "אלבום האירוע",
    desc: "העלאת תמונות וסרטונים מהאורחים, סינון, דף העלאה, QR ומסך חי.",
    path: "/event/assets",
    paidNote: "כלול בניסיון עד 10 קבצים",
  },
  {
    id: "live",
    name: "מסך חי להקרנה",
    navLabel: "מסך חי",
    desc: "הקרנת תמונות וברכות בזמן אמת על מסך האולם.",
    path: "/event/gallery",
  },
  {
    id: "qr",
    name: "כרטיסי QR",
    navLabel: "כרטיסי QR",
    desc: "כרטיסים מעוצבים להדפסה על השולחנות להעלאת תמונות לאלבום.",
    path: "/event/qr",
  },
  {
    id: "trivia",
    name: "טריוויה לאורחים",
    navLabel: "טריוויה",
    desc: "משחק טריוויה אינטראקטיבי לאורחים עם לוח תוצאות על המסך.",
    path: "/event/trivia",
  },
];

export const RECOMMENDED_TOOLS_BY_TYPE: Record<EventTypeId, EventToolId[]> = {
  wedding: [
    "guests",
    "tasks",
    "budget",
    "vendors",
    "page",
    "std",
    "msg",
    "seat",
    "album",
    "live",
    "qr",
  ],
  barmitzvah: [
    "guests",
    "tasks",
    "budget",
    "vendors",
    "page",
    "std",
    "msg",
    "seat",
    "album",
    "qr",
    "trivia",
  ],
  brit: ["guests", "tasks", "page", "msg", "album", "qr"],
  birthday: ["guests", "tasks", "budget", "page", "msg", "album", "trivia", "qr"],
  corporate: ["guests", "tasks", "budget", "page", "msg", "seat", "album", "live", "qr"],
  party: ["guests", "page", "msg", "album", "live", "trivia"],
  festival: ["page", "album", "live", "qr", "trivia"],
};

export const RECOMMENDATION_REASON_BY_TYPE: Record<EventTypeId, string> = {
  wedding: "לחתונה סימנו מראש את הכלים המרכזיים לתכנון, אישורי הגעה, הושבה ואלבום חי.",
  barmitzvah: "לבר או בת מצווה סימנו את הכלים לאורחים, תכנון, הושבה, אלבום וטריוויה משפחתית.",
  brit: "לברית או בריתה סימנו סט קליל ומהיר של אורחים, דף אירוע, הודעות ואלבום תמונות.",
  birthday: "ליום הולדת סימנו הזמנה דיגיטלית, אורחים, משימות, תקציב, אלבום וטריוויה.",
  corporate: "לאירוע חברה סימנו ניהול משתתפים, תקציב, הושבה, אלבום ומסך חי.",
  party: "למסיבה סימנו רק מה שצריך: אורחים, דף הזמנה, הודעות, אלבום וטריוויה.",
  festival: "לפסטיבל סימנו דף אירוע, אלבום חי, מסך הקרנה, QR וטריוויה לקהל.",
};

export const ISRAELI_VENUES: VenueCatalogItem[] = [
  {
    id: "trask-tlv",
    name: "טראסק",
    address: "נמל תל אביב, האנגר 12, תל אביב-יפו",
    city: "תל אביב-יפו",
    region: "מרכז",
    x: 44,
    y: 46,
  },
  {
    id: "beit-al-hayam",
    name: "בית על הים",
    address: "שדרות ירושלים 10, יפו, תל אביב-יפו",
    city: "תל אביב-יפו",
    region: "מרכז",
    x: 41,
    y: 52,
  },
  {
    id: "sheva-tlv",
    name: "שבע תל אביב",
    address: "התנופה 7, תל אביב-יפו",
    city: "תל אביב-יפו",
    region: "מרכז",
    x: 49,
    y: 50,
  },
  {
    id: "kaleef-jaffa",
    name: "כליף יפו",
    address: "הצורפים 33, יפו העתיקה",
    city: "תל אביב-יפו",
    region: "מרכז",
    x: 38,
    y: 55,
  },
  {
    id: "yarok-al-hamayim",
    name: "ירוק על המים",
    address: "קיבוץ חולדה, עמק איילון",
    city: "קיבוץ חולדה",
    region: "שפלה",
    x: 56,
    y: 66,
  },
  {
    id: "via-nes-ziona",
    name: "ויה אירועים",
    address: "הפועל 1, נס ציונה",
    city: "נס ציונה",
    region: "מרכז",
    x: 47,
    y: 61,
  },
  {
    id: "gan-vradim",
    name: "גן ורדים",
    address: "דרך השבעה 14, ראשון לציון",
    city: "ראשון לציון",
    region: "מרכז",
    x: 45,
    y: 58,
  },
  {
    id: "harmonia-bagan",
    name: "הרמוניה בגן",
    address: "צומת כנות, אזור תעשייה כנות",
    city: "כנות",
    region: "שפלה",
    x: 43,
    y: 72,
  },
  {
    id: "ahuza-margo",
    name: "אחוזת מרגו",
    address: "דרך יבנה 2, רחובות",
    city: "רחובות",
    region: "מרכז",
    x: 48,
    y: 65,
  },
  {
    id: "avenue-airport",
    name: "אולם אבניו",
    address: "הגולן 1, קריית שדה התעופה",
    city: "איירפורט סיטי",
    region: "מרכז",
    x: 59,
    y: 54,
  },
  {
    id: "emek-hefer-garden",
    name: "עלמה אבן יהודה",
    address: "המייסדים 18, אבן יהודה",
    city: "אבן יהודה",
    region: "שרון",
    x: 49,
    y: 34,
  },
  {
    id: "kiryat-anavim",
    name: "קדמא בנווה אילן",
    address: "נווה אילן, הרי ירושלים",
    city: "נווה אילן",
    region: "ירושלים",
    x: 69,
    y: 62,
  },
  {
    id: "kfar-hamaccabiah",
    name: "כפר המכביה",
    address: "פרץ ברנשטיין 7, רמת גן",
    city: "רמת גן",
    region: "מרכז",
    x: 53,
    y: 47,
  },
  {
    id: "krayot-north",
    name: "כחול אירועים על הים",
    address: "חוף הכרמל, חיפה",
    city: "חיפה",
    region: "צפון",
    x: 48,
    y: 18,
  },
];

export const SETUP_PLAN_CARDS = [
  {
    id: "demo" as const,
    name: "ניסיון חינם",
    priceLabel: "₪0",
    sub: "בלי כרטיס אשראי · ממשיכים ישר לניהול",
    badge: "מומלץ להתחלה",
    features: [
      "כל כלי התכנון והארגון פתוחים",
      "אלבום חי עד 10 קבצים (עם סימן מים)",
      "אפשר לשדרג לחבילה מלאה בכל רגע",
    ],
    cta: "המשך בחינם",
    recommended: true,
  },
  {
    id: "classic" as const,
    name: "חבילה קלאסית",
    priceLabel: "₪200",
    sub: "תשלום אחד לאירוע · בלי מנוי",
    features: [
      "אלבום חי מלא ללא סימן מים",
      "כל כלי הניהול, ההושבה והדף לאורחים",
      "שדרוג לפרימיום בכל עת בתשלום ההפרש (₪100)",
    ],
    cta: "בחירת קלאסי · ₪200",
    recommended: false,
  },
  {
    id: "premium" as const,
    name: "חבילת פרימיום",
    priceLabel: "₪300",
    sub: "תשלום אחד לאירוע · החבילה המלאה",
    features: [
      "נפח אחסון וזמן שמירה מורחבים לאלבום",
      "זיהוי פנים ואלבומים אישיים לאורחים",
      "כל כלי ניהול האירוע ללא הגבלה",
    ],
    cta: "בחירת פרימיום · ₪300",
    recommended: false,
  },
];

export function getAvailableEventTools(): EventToolDefinition[] {
  return ALL_EVENT_TOOLS.filter((tool) => {
    if (tool.id === "seat" && !isSeatingEnabled()) return false;
    if (tool.id === "msg" && !isWhatsAppMessagingEnabled()) return false;
    return true;
  });
}

export function getRecommendedTools(eventType?: string | null): EventToolId[] {
  const availableIds = new Set(getAvailableEventTools().map((t) => t.id));
  const key = (eventType || "wedding") as EventTypeId;
  const raw = RECOMMENDED_TOOLS_BY_TYPE[key] || RECOMMENDED_TOOLS_BY_TYPE.wedding;
  return raw.filter((id) => availableIds.has(id));
}

const TOOLS_KEY_PREFIX = "snapshare.eventTools.v1.";
const PENDING_TOOLS_KEY = "snapshare.eventTools.v1.pending";
const SETUP_DRAFT_KEY = "snapshare.eventSetupDraft.v1";

function safeGet(key: string): string | null {
  if (typeof window === "undefined") return null;
  try {
    return window.localStorage.getItem(key);
  } catch {
    return null;
  }
}

function safeSet(key: string, value: string): void {
  if (typeof window === "undefined") return;
  try {
    window.localStorage.setItem(key, value);
  } catch {
    /* ignore storage quota / private mode */
  }
}

function safeRemove(key: string): void {
  if (typeof window === "undefined") return;
  try {
    window.localStorage.removeItem(key);
  } catch {
    /* ignore */
  }
}

function parseToolIds(raw: string | null): EventToolId[] | null {
  if (!raw) return null;
  try {
    const parsed = JSON.parse(raw);
    if (!Array.isArray(parsed)) return null;
    const valid = new Set(ALL_EVENT_TOOLS.map((t) => t.id));
    return parsed.filter((id): id is EventToolId => typeof id === "string" && valid.has(id as EventToolId));
  } catch {
    return null;
  }
}

export function loadChosenTools(eventId?: number | null): EventToolId[] | null {
  if (eventId && eventId > 0) {
    const saved = parseToolIds(safeGet(TOOLS_KEY_PREFIX + eventId));
    if (saved) return saved;
    const pending = parseToolIds(safeGet(PENDING_TOOLS_KEY));
    if (pending) {
      saveChosenTools(pending, eventId);
      safeRemove(PENDING_TOOLS_KEY);
      return pending;
    }
    return null;
  }
  return parseToolIds(safeGet(PENDING_TOOLS_KEY));
}

export function saveChosenTools(tools: EventToolId[], eventId?: number | null): void {
  const unique = Array.from(new Set(tools));
  if (eventId && eventId > 0) {
    safeSet(TOOLS_KEY_PREFIX + eventId, JSON.stringify(unique));
  } else {
    safeSet(PENDING_TOOLS_KEY, JSON.stringify(unique));
  }
}

/**
 * v3: chosen tools as stored on the server (event.config.chosen_tools).
 * Accepts an array or a JSON string. Returns null when the server has no
 * stored choice (legacy events), so callers can fall back to localStorage.
 */
export function serverChosenTools(raw: unknown): EventToolId[] | null {
  let value: unknown = raw;
  if (typeof value === "string") {
    const trimmed = value.trim();
    if (!trimmed) return null;
    try {
      value = JSON.parse(trimmed);
    } catch {
      return null;
    }
  }
  if (!Array.isArray(value)) return null;
  const valid = new Set<string>(ALL_EVENT_TOOLS.map((t) => t.id));
  const out: EventToolId[] = [];
  value.forEach((id) => {
    if (typeof id === "string" && valid.has(id) && !out.includes(id as EventToolId)) {
      out.push(id as EventToolId);
    }
  });
  return out;
}

/**
 * Resolve the tools to show for an event:
 * server config first (synced into localStorage), then localStorage
 * (including a pending choice made during setup), then null = all tools.
 */
export function resolveChosenTools(
  event: { id?: number | null; config?: { chosen_tools?: unknown } | null } | null | undefined
): EventToolId[] | null {
  const eventId = Number(event?.id || 0) || null;
  const fromServer = serverChosenTools(event?.config?.chosen_tools);
  if (fromServer) {
    if (eventId) saveChosenTools(fromServer, eventId);
    return fromServer;
  }
  return loadChosenTools(eventId);
}

/**
 * JSON string for event/update: multipart (object-to-formdata) drops empty
 * arrays, so a string keeps "no tools selected" intact. The API accepts both.
 */
export function encodeChosenTools(tools: EventToolId[]): string {
  return JSON.stringify(Array.from(new Set(tools)));
}

/**
 * Reactive copy of the chosen tools for the current event, shared by the
 * sidebar (EventIndexView) and the overview so both update at the same moment.
 * tools === null means "no choice" (legacy event: show every tool).
 */
export const chosenToolsState = reactive({
  eventId: 0 as number,
  tools: null as EventToolId[] | null,
  loaded: false as boolean,
});

export function setChosenToolsState(eventId: number, tools: EventToolId[] | null): void {
  chosenToolsState.eventId = eventId;
  chosenToolsState.tools = tools ? [...tools] : null;
  chosenToolsState.loaded = true;
}

const PAID_PENDING_KEY = "snapshare.eventSetupDraft.v1.paidPending";

export interface PaidSetupPending {
  userId: number;
  plan: string;
  markedAt: number;
}

/** Marks the saved setup draft as waiting for a paid order of this user. */
export function markSetupDraftPendingPaid(userId: number, plan: string): void {
  if (!userId) return;
  safeSet(PAID_PENDING_KEY, JSON.stringify({ userId, plan, markedAt: Date.now() } as PaidSetupPending));
}

export function loadPaidSetupPending(): PaidSetupPending | null {
  const raw = safeGet(PAID_PENDING_KEY);
  if (!raw) return null;
  try {
    const parsed = JSON.parse(raw) as PaidSetupPending;
    if (!parsed || typeof parsed.userId !== "number") return null;
    return parsed;
  } catch {
    return null;
  }
}

export function clearPaidSetupPending(): void {
  safeRemove(PAID_PENDING_KEY);
}

export function isToolVisible(
  toolId: EventToolId,
  chosenTools: EventToolId[] | null
): boolean {
  if (!chosenTools) return true;
  return chosenTools.includes(toolId);
}

export function loadSetupDraft(): SetupDraft | null {
  const raw = safeGet(SETUP_DRAFT_KEY);
  if (!raw) return null;
  try {
    return JSON.parse(raw) as SetupDraft;
  } catch {
    return null;
  }
}

export function saveSetupDraft(draft: SetupDraft): void {
  safeSet(SETUP_DRAFT_KEY, JSON.stringify(draft));
}

export function clearSetupDraft(): void {
  safeRemove(SETUP_DRAFT_KEY);
}

export function buildWazeSearchUrl(venueName: string, venueAddress: string): string {
  const q = [venueName, venueAddress].filter(Boolean).join(", ").trim();
  if (!q) return "";
  return "https://waze.com/ul?q=" + encodeURIComponent(q);
}

export function buildGoogleMapsSearchUrl(venueName: string, venueAddress: string): string {
  const q = [venueName, venueAddress].filter(Boolean).join(", ").trim();
  if (!q) return "";
  return "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(q);
}

/**
 * Applies a setup draft that was left pending for a paid order, once the
 * payment created the event. Runs in the event shell, so it works no matter
 * where the host lands after /order/success.
 *
 * Rules: only when the draft was explicitly marked pending for a paid order by
 * the same user; only once; never overwrites an event that already has
 * details; keeps the draft (and the marker) if the save fails so a later
 * visit retries.
 */
let paidDraftApplyInFlight = false;

function eventHasDetails(event: Record<string, any>): boolean {
  const cfg = (event?.config || {}) as Record<string, unknown>;
  const filled = (v: unknown) => typeof v === "string" ? v.trim() !== "" : v != null;
  return (
    filled(event?.name) ||
    filled(event?.event_type) ||
    filled(cfg.venue_name) ||
    filled(cfg.venue_address) ||
    filled(cfg.guest_estimate) ||
    filled(cfg.planning_stage) ||
    serverChosenTools(cfg.chosen_tools) !== null
  );
}

export async function applyPendingPaidSetupDraft(store: {
  getters: Record<string, any>;
  dispatch: (type: string, payload?: unknown) => Promise<any>;
}): Promise<"applied" | "skipped" | "failed" | "none"> {
  const pending = loadPaidSetupPending();
  if (!pending) return "none";
  if (paidDraftApplyInFlight) return "skipped";
  const userId = Number(store.getters["user/getUser"]?.id || 0);
  if (!userId || userId !== pending.userId) return "skipped";
  const event = store.getters["event/getEvent"];
  if (!event?.id) return "skipped";
  const draft = loadSetupDraft();
  if (!draft) {
    clearPaidSetupPending();
    return "none";
  }
  if (eventHasDetails(event)) {
    // The event already has details (e.g. filled elsewhere): do not overwrite.
    clearPaidSetupPending();
    clearSetupDraft();
    return "skipped";
  }

  paidDraftApplyInFlight = true;
  try {
    const venueName = (draft.venueName || "").trim();
    const venueAddress = (draft.venueAddress || "").trim();
    const waze = buildWazeSearchUrl(venueName, venueAddress);
    const payload: Record<string, unknown> = {
      name: (draft.name || "").trim() || "האירוע שלי",
      event_type: draft.eventType,
      config: {
        venue_name: venueName,
        venue_address: venueAddress,
        ...(waze ? { waze_link: waze } : {}),
        chosen_tools: encodeChosenTools(draft.chosenTools || []),
        guest_estimate: draft.guestEstimate || "",
        planning_stage: draft.stage || "",
      },
    };
    if (draft.date) {
      const local = new Date(draft.date + "T" + (draft.time || "19:30") + ":00");
      if (!Number.isNaN(local.getTime()) && local.getTime() > Date.now()) {
        payload.starts_at = Time.toUTC(local);
      }
    }
    const res = await store.dispatch("event/update", payload);
    if (!res) return "failed";
    saveChosenTools(draft.chosenTools || [], Number(event.id));
    clearPaidSetupPending();
    clearSetupDraft();
    return "applied";
  } catch {
    return "failed";
  } finally {
    paidDraftApplyInFlight = false;
  }
}
