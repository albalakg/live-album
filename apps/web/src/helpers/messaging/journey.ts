/**
 * Guest messages v2 — the host-facing "journey" on top of the existing automations, queue and audience.
 * Human wording only (no Meta vocabulary); all numbers come from the API.
 */
import { AudienceGuest, Automation, Channel, GuestOverride, MessagingSend, Segment } from "./types";
import { SMS_CHANNEL_ENABLED } from "./channels";

export const TZ = "Asia/Jerusalem";

export interface JourneyDef {
  key: string;
  ico: string;
  name: string;
  phase: string;
  recommended: boolean;
  why?: string;
  hint?: string;
  rsvp?: boolean;
}

/** Keys match TemplateCatalog::automations(). */
export const JOURNEY: Record<string, JourneyDef> = {
  save_the_date: { key: "save_the_date", ico: "📅", name: "שמרו את התאריך", phase: "לפני האירוע", recommended: false, why: "כדאי רק כשהאירוע בעוד יותר מחודשיים" },
  rsvp_invite: { key: "rsvp_invite", ico: "💌", name: "הזמנה + אישור הגעה", phase: "אישורי הגעה", recommended: true, rsvp: true },
  rsvp_nudge: { key: "rsvp_nudge", ico: "🔔", name: "תזכורת למי שלא ענה", phase: "אישורי הגעה", recommended: true, hint: "מי שיענה עד אז לא יקבל אותה" },
  reminder_pre_event: { key: "reminder_pre_event", ico: "🚗", name: "יום לפני: ניווט וחניה", phase: "יום האירוע", recommended: true },
  table_assignment: { key: "table_assignment", ico: "🪑", name: "השולחן שלך + האלבום החי", phase: "יום האירוע", recommended: true, hint: "נשלח רק למי שכבר שובץ בסידור ההושבה" },
  live_album_cta: { key: "live_album_cta", ico: "📸", name: "באמצע הערב: העלו תמונות", phase: "יום האירוע", recommended: false, why: "הקישור לאלבום כבר נמצא בהודעת השולחן, כדי לחסוך הודעה במכסה", hint: "הקישור לאלבום כבר נמצא בהודעת השולחן" },
  thank_you_gallery: { key: "thank_you_gallery", ico: "💛", name: "תודה + כל התמונות", phase: "אחרי האירוע", recommended: true },
};

/** Extra messages the host can add (manual sends). */
export interface LibraryItem {
  key: string;
  ico: string;
  name: string;
  desc: string;
  audience: AudienceKey;
}

export const LIBRARY: LibraryItem[] = [
  { key: "gift_link", ico: "🎁", name: "קישור למתנה", desc: "Bit או PayBox, למי ששאל או לא יכול להגיע", audience: "declined" },
  { key: "schedule_change", ico: "⚡", name: "עדכון דחוף", desc: "שעה או מקום השתנו", audience: "coming" },
  { key: "live_album_cta", ico: "📸", name: "העלו תמונות לאלבום", desc: "קישור לאלבום החי", audience: "coming" },
  { key: "custom_manual", ico: "✍️", name: "הודעה חופשית", desc: "כל דבר אחר, בנוסח שלכם", audience: "all" },
];

export const PHASES = ["לפני האירוע", "אישורי הגעה", "יום האירוע", "אחרי האירוע"];

export const EVENT_TYPES: { key: string; ico: string; label: string; noun: string }[] = [
  { key: "wedding", ico: "💍", label: "חתונה", noun: "לחתונה" },
  { key: "barmitzvah", ico: "📜", label: "בר/בת מצווה", noun: "לבר/בת מצווה" },
  { key: "brit", ico: "🍼", label: "ברית / בריתה", noun: "לברית" },
  { key: "birthday", ico: "🎂", label: "יום הולדת", noun: "ליום ההולדת" },
  { key: "corporate", ico: "🏢", label: "אירוע חברה", noun: "לאירוע" },
  { key: "party", ico: "🎉", label: "מסיבה", noun: "למסיבה" },
];

export function eventTypeKey(raw: string | null | undefined): string {
  const t = String(raw || "").toLowerCase().replace(/[\s_-]/g, "");
  if (t === "batmitzvah") return "barmitzvah";
  return EVENT_TYPES.some((e) => e.key === t) ? t : "wedding";
}

// ───────────── audience ─────────────

export type AudienceKey = "all" | "pending" | "coming" | "seated" | "declined" | "picked" | "group";

export const AUDIENCE_SEGMENTS: Record<"all" | "pending" | "coming" | "declined", Segment> = {
  all: { statuses: [0, 1, 3] },
  pending: { statuses: [0, 3] },
  coming: { statuses: [1] },
  declined: { statuses: [2] },
};

export const AUDIENCE_LABEL: Record<AudienceKey, string> = {
  all: "כל המוזמנים",
  pending: "רק מי שעוד לא ענה",
  coming: "רק מי שמגיע",
  seated: "מגיעים ששובצו לשולחן",
  declined: "מי שלא מגיע",
  picked: "אורחים שבחרתם",
  group: "לפי קבוצה",
};

const same = (a: number[] | undefined, b: number[]) => !!a && a.length === b.length && b.every((x) => a.includes(x));

export function audienceKey(seg: Segment | null | undefined, automationKey?: string): AudienceKey {
  const s = seg || {};
  if (s.guest_ids && s.guest_ids.length) return "picked";
  if ((s.sides && s.sides.length) || (s.group_ids && s.group_ids.length)) return "group";
  if (s.has_table) return "seated";
  if (automationKey === "rsvp_invite") return "all"; // "not answered yet" = everyone when the invitation goes out
  if (same(s.statuses, [1])) return "coming";
  if (same(s.statuses, [2])) return "declined";
  if (same(s.statuses, [0, 3]) || same(s.statuses, [0])) return "pending";
  return "all";
}

/** Guests a segment reaches right now (same rules as AudienceResolver, phone + opt-out included). */
export function matchGuests(guests: AudienceGuest[], seg: Segment | null | undefined): AudienceGuest[] {
  const s = seg || {};
  return guests.filter((g) => {
    if (!g.has_phone || g.opted_out) return false;
    if (s.guest_ids && s.guest_ids.length) return s.guest_ids.includes(g.id);
    if (s.exclude_guest_ids && s.exclude_guest_ids.includes(g.id)) return false;
    if (s.statuses && s.statuses.length && !s.statuses.includes(g.status)) return false;
    if (s.sides && s.sides.length && !s.sides.includes(g.side || "none")) return false;
    if (s.group_ids && s.group_ids.length && !(g.group_id && s.group_ids.includes(g.group_id))) return false;
    if (s.has_table === true && !g.table_label) return false;
    if (s.has_table === false && g.table_label) return false;
    return true;
  });
}

// ───────────── time ─────────────

export function relText(off: number): string {
  const map: Record<string, string> = {
    "-60": "חודשיים לפני האירוע",
    "-30": "חודש לפני האירוע",
    "-21": "3 שבועות לפני האירוע",
    "-14": "שבועיים לפני האירוע",
    "-7": "שבוע לפני האירוע",
    "-3": "3 ימים לפני האירוע",
    "-2": "יומיים לפני האירוע",
    "-1": "יום לפני האירוע",
    "0": "ביום האירוע",
    "1": "יום אחרי האירוע",
    "2": "יומיים אחרי האירוע",
  };
  return map[String(off)] || (off < 0 ? `${-off} ימים לפני האירוע` : `${off} ימים אחרי האירוע`);
}

export const OFFSETS: [number, string][] = [
  [-60, "חודשיים לפני"],
  [-30, "חודש לפני"],
  [-21, "3 שבועות לפני"],
  [-14, "שבועיים לפני"],
  [-7, "שבוע לפני"],
  [-1, "יום לפני"],
  [0, "ביום האירוע"],
  [1, "יום אחרי"],
];

function parts(d: Date) {
  const f = new Intl.DateTimeFormat("en-GB", { timeZone: TZ, day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit", hour12: false, weekday: "short" });
  const o: Record<string, string> = {};
  f.formatToParts(d).forEach((p) => (o[p.type] = p.value));
  return o;
}

export function weekday(d: Date): string {
  return d.toLocaleDateString("he-IL", { weekday: "long", timeZone: TZ });
}

export function ddmm(d: Date): string {
  const p = parts(d);
  return `${p.day}.${p.month}`;
}

export function ddmmyyyy(d: Date): string {
  const p = parts(d);
  return `${p.day}.${p.month}.${p.year}`;
}

export function hhmm(d: Date): string {
  const p = parts(d);
  return `${p.hour === "24" ? "00" : p.hour}:${p.minute}`;
}

/** Israel wall-clock (y, m 1-12, d, h, mi) → the matching UTC instant (DST-safe). */
export function israelWall(y: number, mo: number, d: number, h: number, mi: number): Date {
  const base = new Date(Date.UTC(y, mo - 1, d, 12, 0, 0));
  for (let shift = -4; shift <= 4; shift++) {
    const cand = new Date(Date.UTC(base.getUTCFullYear(), base.getUTCMonth(), base.getUTCDate(), h - shift, mi, 0));
    const q = parts(cand);
    if (+q.hour % 24 === h && +q.minute === mi && +q.day === base.getUTCDate()) return cand;
  }
  return new Date(Date.UTC(base.getUTCFullYear(), base.getUTCMonth(), base.getUTCDate(), h - 2, mi));
}

/** Event date + offset days at HH:MM (Israel time) → Date. */
export function runDate(eventIso: string | null, off: number, time: string): Date | null {
  if (!eventIso) return null;
  const p = parts(new Date(eventIso));
  const [h, m] = time.split(":").map(Number);
  return israelWall(+p.year, +p.month, +p.day + off, h, m);
}

/** "YYYY-MM-DDTHH:mm" from <input type="datetime-local">, read as Israel time. */
export function fromIsraelInput(v: string): Date {
  const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(v || "");
  if (!m) return new Date(v);
  return israelWall(+m[1], +m[2], +m[3], +m[4], +m[5]);
}

/** "שבועיים לפני האירוע · יום חמישי 01.04 ב-18:30" (the first part bold in the UI). */
export function whenParts(at: Date | null, off: number | null): { rel: string; rest: string } {
  const rel = off === null ? "" : relText(off);
  if (!at) return { rel: rel || "מועד לא נקבע", rest: "" };
  return { rel, rest: `${weekday(at)} ${ddmm(at)} ב-${hhmm(at)}` };
}

export function daysUntil(at: Date | string | null): number | null {
  if (!at) return null;
  const t = typeof at === "string" ? Date.parse(at) : at.getTime();
  return Math.ceil((t - Date.now()) / 86400000);
}

export function agoText(iso: string | null | undefined): string {
  if (!iso) return "";
  const diff = Date.now() - Date.parse(iso);
  const m = Math.round(diff / 60000);
  if (m < 2) return "עכשיו";
  if (m < 60) return `לפני ${m} דקות`;
  const h = Math.round(m / 60);
  if (h < 24) return h === 1 ? "לפני שעה" : `לפני ${h} שעות`;
  const d = Math.round(h / 24);
  if (d === 1) return "אתמול";
  if (d === 2) return "לפני יומיים";
  return `לפני ${d} ימים`;
}

// ───────────── variables (friendly tokens in the editor) ─────────────

export const FRIENDLY_VARS: [string, string][] = [
  ["first_name", "שם"],
  ["full_name", "שם מלא"],
  ["couple_names", "בעלי השמחה"],
  ["event_title", "שם האירוע"],
  ["event_day", "יום"],
  ["event_date", "תאריך"],
  ["event_time", "שעה"],
  ["venue_name", "מקום"],
  ["venue_address", "כתובת"],
  ["waze_link", "Waze"],
  ["hub_link", "דף האירוע"],
  ["rsvp_link", "קישור אישי"],
  ["album_link", "אלבום"],
  ["table_label", "שולחן"],
  ["table_link", "השולחן שלי"],
  ["party_size", "כמה מגיעים"],
  ["gift_link", "קישור למתנה"],
];

export const EDITOR_CHIPS = ["שם", "תאריך", "שעה", "מקום", "שולחן"];
export const GIFT_EDITOR_CHIP = "קישור למתנה";

export function toFriendly(body: string): string {
  let out = body || "";
  FRIENDLY_VARS.forEach(([k, l]) => (out = out.replace(new RegExp(`\\{\\{\\s*${k}\\s*\\}\\}`, "g"), `{${l}}`)));
  return out;
}

export function fromFriendly(body: string): string {
  let out = body || "";
  // longest labels first so {שם מלא} is not caught by {שם}
  FRIENDLY_VARS.slice().sort((a, b) => b[1].length - a[1].length).forEach(([k, l]) => (out = out.split(`{${l}}`).join(`{{${k}}}`)));
  return out;
}

/** Preview: {{var}} → value; returns segments so the UI can highlight values. */
export function fillSegments(text: string, vars: Record<string, string>): { t: string; v: boolean }[] {
  const out: { t: string; v: boolean }[] = [];
  const re = /\{\{\s*([a-z_]+)\s*\}\}/g;
  let last = 0;
  let m: RegExpExecArray | null;
  while ((m = re.exec(text || ""))) {
    if (m.index > last) out.push({ t: text.slice(last, m.index), v: false });
    const key = m[1];
    out.push({ t: vars[key] || FRIENDLY_VARS.find(([k]) => k === key)?.[1] || key, v: true });
    last = m.index + m[0].length;
  }
  if (last < (text || "").length) out.push({ t: text.slice(last), v: false });
  return out;
}

// ───────────── channel + overrides ─────────────

export function channelLabel(c: Channel | null | undefined): string {
  if (!SMS_CHANNEL_ENABLED) return "וואטסאפ";
  return c === "sms" ? "SMS" : "וואטסאפ";
}

export function overrideLabel(o: GuestOverride): string {
  const parts: string[] = [];
  if (o.channel && SMS_CHANNEL_ENABLED) parts.push(o.channel === "sms" ? "SMS" : "וואטסאפ");
  if (o.rules === "always") parts.push("בלי שמירת שבת");
  if (o.rules === "strict") parts.push("לא בשבת ובלילה");
  return parts.join(" · ");
}

// ───────────── journey items ─────────────

export interface JourneyItem {
  def: JourneyDef;
  automation: Automation;
  send: MessagingSend | null;
  state: "sent" | "on" | "off";
  at: Date | null;
  audience: AudienceKey;
  reach: number;
  next: boolean;
}

export function buildJourney(automations: Automation[], sends: MessagingSend[], guests: AudienceGuest[], eventIso: string | null): JourneyItem[] {
  const byId = new Map(sends.map((s) => [s.id, s]));
  const items: JourneyItem[] = automations
    .filter((a) => JOURNEY[a.key])
    .map((a) => {
      const send = a.send_id ? byId.get(a.send_id) || null : null;
      const sent = !!send && ["sent", "partial", "sending"].includes(send.status);
      const at = send?.scheduled_at ? new Date(send.scheduled_at) : a.next_run_at ? new Date(a.next_run_at) : runDate(eventIso, a.offset_days, a.send_time);
      return {
        def: JOURNEY[a.key],
        automation: a,
        send,
        state: sent ? "sent" : a.enabled ? "on" : "off",
        at,
        audience: audienceKey(a.segment, a.key),
        reach: matchGuests(guests, a.key === "rsvp_invite" ? { statuses: [0, 1, 2, 3] } : a.segment).length,
        next: false,
      } as JourneyItem;
    })
    .sort((x, y) => x.automation.offset_days - y.automation.offset_days || x.automation.send_time.localeCompare(y.automation.send_time));
  const upcoming = items.filter((i) => i.state === "on" && i.at && i.at.getTime() > Date.now());
  if (upcoming.length) upcoming.sort((a, b) => (a.at?.getTime() || 0) - (b.at?.getTime() || 0))[0].next = true;
  return items;
}

/** Messages a guest gets: base = everyone in the plan, withNudge = also needs the reminder (Gal: offer top-up, never drop). */
export function perGuest(items: { audience: AudienceKey; on: boolean }[]): { base: number; withNudge: number } {
  const on = items.filter((i) => i.on);
  const base = on.filter((i) => i.audience !== "pending").length;
  return { base, withNudge: base + on.filter((i) => i.audience === "pending").length };
}

export function initials(name: string): string {
  return (name || "")
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0])
    .join("");
}

/** Dark avatar colours only (white initials stay readable). */
const AVA = ["#3f6fa8", "#a84a76", "#6655b0", "#b8434e", "#94622a", "#2f7a66", "#7a5c48", "#a3476f"];
export function avatarColor(seed: number | string): string {
  const n = typeof seed === "number" ? seed : String(seed).split("").reduce((a, c) => a + c.charCodeAt(0), 0);
  return AVA[Math.abs(n) % AVA.length];
}

export const SIDE_LABEL: Record<string, string> = { bride: "צד הכלה", groom: "צד החתן", shared: "משותף", none: "" };

export function missingTitleFor(n: number): string {
  return n === 1 ? "חסרה הודעה אחת" : `חסרות ${n} הודעות`;
}

// ───────────── RSVP wording ─────────────

export const STATUS_WORD: Record<number, string> = { 0: "לא ענו", 1: "מגיעים", 2: "לא מגיעים", 3: "אולי", 4: "בוטל" };
export const STATUS_MARK: Record<number, string> = { 1: "מגיע/ה", 2: "לא מגיע/ה", 3: "אולי" };

export interface Snap {
  status: number;
  party_size: number;
  meal: string | null;
  allergies: string | null;
}

/** "מגיעים, 2 אנשים (היה 4)" / "לא מגיעים" / "מגיעים, 2 · צמחוני" */
export function changeText(before: Snap | null, after: Snap | null): string {
  if (!after) return "";
  if (after.status !== 1) return STATUS_WORD[after.status] || "";
  let t = "מגיעים";
  if (after.party_size) t += after.party_size === 1 ? ", אדם אחד" : `, ${after.party_size} אנשים`;
  if (before && before.status === 1 && before.party_size && before.party_size !== after.party_size) t += ` (היה ${before.party_size})`;
  if (after.meal && after.meal !== before?.meal) t += ` · ${after.meal}`;
  if (after.allergies && after.allergies !== before?.allergies) t += ` · ${after.allergies}`;
  return t;
}

/** Suggestion {status, party_size, meal} → short label for the "לסמן ..." button. */
export function suggestionLabel(s: Record<string, string | number> | null): string {
  if (!s) return "";
  const parts: string[] = [];
  if (s.status !== undefined) parts.push(STATUS_MARK[Number(s.status)] || "");
  if (s.party_size) parts.push(`${s.party_size} אנשים`);
  if (s.meal) parts.push(String(s.meal));
  return parts.filter(Boolean).join(", ");
}

const ORD = ["", "הראשונה", "השנייה", "השלישית", "הרביעית", "החמישית", "השישית", "השביעית", "השמינית"];
export function ordinal(n: number): string {
  return ORD[n] || `מספר ${n}`;
}

export function downloadBlob(blob: Blob, name: string): void {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 2000);
}

export const HE_MONTH_SHORT = ["ינו׳", "פבר׳", "מרץ", "אפר׳", "מאי", "יוני", "יולי", "אוג׳", "ספט׳", "אוק׳", "נוב׳", "דצמ׳"];
export function calParts(d: Date): { month: string; day: string } {
  const p = new Intl.DateTimeFormat("en-GB", { timeZone: TZ, day: "numeric", month: "numeric" }).formatToParts(d);
  const o: Record<string, string> = {};
  p.forEach((x) => (o[x.type] = x.value));
  return { month: HE_MONTH_SHORT[+o.month - 1], day: o.day };
}
