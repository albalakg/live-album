/** Guest messages v2 — one shared reactive store for the stages and sheets of /event/messages. */
import { reactive } from "vue";
import { messagingApi } from "./api";
import { buildJourney, downloadBlob, JourneyItem, perGuest as calcPerGuest } from "./journey";
import { AttentionItem, AudienceGuest, AudienceResponse, Channel, AutoLogResponse, Automation, MessagingSend, MessagingSettings, MessagingTemplate, Overview } from "./types";
import { errStatus, msgError } from "./labels";

export interface GuestMessagesState {
  eventId: number;
  loading: boolean;
  locked: boolean;
  error: string;
  overview: Overview | null;
  automations: Automation[];
  eventDate: string | null;
  upcoming: MessagingSend[];
  history: MessagingSend[];
  audience: AudienceResponse | null;
  attention: AttentionItem[];
  autoLog: AutoLogResponse | null;
  templates: MessagingTemplate[];
}

export const gm = reactive<GuestMessagesState>({
  eventId: 0,
  loading: false,
  locked: false,
  error: "",
  overview: null,
  automations: [],
  eventDate: null,
  upcoming: [],
  history: [],
  audience: null,
  attention: [],
  autoLog: null,
  templates: [],
});

type Part = "overview" | "automations" | "queue" | "audience" | "attention" | "auto" | "templates";
const ALL: Part[] = ["overview", "automations", "queue", "audience", "attention", "auto", "templates"];

export async function refresh(parts: Part[] = ALL): Promise<void> {
  const id = gm.eventId;
  if (!id) return;
  const jobs: Promise<unknown>[] = [];
  if (parts.includes("overview")) jobs.push(messagingApi.overview(id).then((o) => (gm.overview = o)));
  if (parts.includes("automations"))
    jobs.push(
      messagingApi.automations(id).then((r) => {
        gm.automations = r.automations;
        gm.eventDate = r.event_date;
      })
    );
  if (parts.includes("queue")) {
    jobs.push(messagingApi.queue(id, "upcoming").then((s) => (gm.upcoming = s)));
    jobs.push(messagingApi.queue(id, "history").then((s) => (gm.history = s)));
  }
  if (parts.includes("audience")) jobs.push(messagingApi.audience(id).then((a) => (gm.audience = a)));
  if (parts.includes("attention")) jobs.push(messagingApi.attention(id).then((a) => (gm.attention = a)));
  if (parts.includes("auto")) jobs.push(messagingApi.autoUpdates(id).then((a) => (gm.autoLog = a)));
  if (parts.includes("templates")) jobs.push(messagingApi.templates(id).then((t) => (gm.templates = t)));
  await Promise.all(jobs);
}

export async function loadAll(eventId: number): Promise<void> {
  if (!eventId) return;
  if (gm.eventId !== eventId) {
    gm.overview = null;
    gm.audience = null;
    gm.automations = [];
    gm.upcoming = [];
    gm.history = [];
    gm.attention = [];
    gm.autoLog = null;
  }
  gm.eventId = eventId;
  gm.loading = true;
  gm.error = "";
  gm.locked = false;
  try {
    await refresh();
  } catch (e) {
    if (errStatus(e) === 403 || errStatus(e) === 404) gm.locked = true;
    else gm.error = msgError(e, "הטעינה נכשלה");
  } finally {
    gm.loading = false;
  }
}

let saveSeq = 0;

function copySettings(): MessagingSettings | null {
  return gm.overview ? { ...gm.overview.settings } : null;
}

/** Guests without a personal channel override follow the event default; keep that in sync without waiting for a refetch. */
function applyDefaultChannelLocally(ch: Channel): void {
  if (!gm.audience) return;
  gm.audience.default_channel = ch;
  gm.audience.guests.forEach((g) => {
    if (!g.override || !g.override.channel) g.channel = ch;
  });
}

/**
 * Write settings immediately in the UI, then persist in the background.
 * The previous version waited for PUT /settings and (for the default channel) GET /audience
 * before the "How to send" toggle moved, which made WhatsApp → SMS feel stuck.
 */
export async function saveSettings(patch: Partial<MessagingSettings>): Promise<void> {
  const seq = ++saveSeq;
  const prevSettings = copySettings();
  const prevAudience = "default_channel" in patch || "guest_overrides" in patch
    ? (gm.audience ? { default_channel: gm.audience.default_channel, guests: gm.audience.guests.map((g) => ({ ...g })) } : null)
    : null;
  if (gm.overview) gm.overview.settings = { ...gm.overview.settings, ...patch };
  if (patch.default_channel) applyDefaultChannelLocally(patch.default_channel);
  try {
    const s = await messagingApi.saveSettings(gm.eventId, patch);
    if (seq !== saveSeq) return;
    if (gm.overview) gm.overview.settings = { ...gm.overview.settings, ...s };
    if ("guest_overrides" in patch || "default_channel" in patch) {
      void refresh(["audience"]).then(() => undefined, () => undefined);
    }
  } catch (e) {
    if (seq === saveSeq) {
      if (gm.overview && prevSettings) gm.overview.settings = prevSettings;
      if (prevAudience && gm.audience) {
        gm.audience.default_channel = prevAudience.default_channel;
        gm.audience.guests = prevAudience.guests;
      }
    }
    throw e;
  }
}

export function sendById(id: number | null | undefined): MessagingSend | null {
  if (!id) return null;
  return gm.upcoming.find((s) => s.id === id) || gm.history.find((s) => s.id === id) || null;
}

export function allSends(): MessagingSend[] {
  const seen = new Set<number>();
  return [...gm.upcoming, ...gm.history].filter((s) => (seen.has(s.id) ? false : (seen.add(s.id), true)));
}

// ───────────── derived (used by several stages) ─────────────

export function eventIso(): string | null {
  return gm.eventDate || gm.overview?.event.starts_at || null;
}

export function journeyItems(): JourneyItem[] {
  return buildJourney(gm.automations, allSends(), gm.audience?.guests || [], eventIso());
}

export function quotaItems(items: JourneyItem[] = journeyItems()) {
  return items.map((i) => ({ audience: i.audience, on: i.state !== "off", name: i.def.name }));
}

export function perGuestLimit(): number {
  return gm.overview?.quota.per_guest || gm.audience?.per_guest || 0;
}

export function quotaMissing(items: JourneyItem[] = journeyItems()): number {
  return Math.max(0, calcPerGuest(quotaItems(items)).withNudge - perGuestLimit());
}

export function guests(): AudienceGuest[] {
  return gm.audience?.guests || [];
}

export function pendingGuests(): AudienceGuest[] {
  return guests().filter((g) => (g.status === 0 || g.status === 3) && g.has_phone && !g.opted_out);
}

export function guestChannel(g: AudienceGuest): Channel {
  return g.channel || gm.overview?.settings.default_channel || "whatsapp";
}

export function groupName(id: number | null): string {
  if (!id) return "";
  return gm.audience?.groups.find((x) => x.id === id)?.name || "";
}

/** Event-level sample variables for previews; first_name swapped per previewed guest. */
export function sampleVars(firstName?: string): Record<string, string> {
  const v: Record<string, string> = { ...(gm.overview?.event.vars || {}) };
  Object.entries(gm.overview?.settings.variables || {}).forEach(([k, val]) => {
    if (k === "gift_link" && !gm.overview?.event.vars?.gift_link) return;
    if (val) v[k] = val;
  });
  if (firstName) {
    v.first_name = firstName;
    v.full_name = firstName;
  }
  return v;
}

export async function downloadCatererFile(eventId: number, name: string): Promise<void> {
  const blob = await messagingApi.catererExport(eventId);
  downloadBlob(blob, `menus-${(name || "event").trim().replace(/[\s/\\:*?"<>|]+/g, "-")}.csv`);
}

export type PendingState = "read" | "unread" | "failed" | "none";

/** Where the last message to a not-yet-answered guest stands. */
export function pendingState(g: AudienceGuest): PendingState {
  if (g.last_status === "failed") return "failed";
  if (g.last_status === "read" || g.last_read_at) return "read";
  if (g.last_status === "sent" || g.last_status === "delivered") return "unread";
  return "none";
}

export type PendingFilter = "all" | "read" | "unread" | "failed";

/** Not-answered guests, the ones most worth a nudge first: read and silent, then not delivered, then unopened. */
export function pendingSorted(filter: PendingFilter = "all"): AudienceGuest[] {
  const rank: Record<PendingState, number> = { read: 0, failed: 1, unread: 2, none: 3 };
  return pendingGuests()
    .filter((g) => filter === "all" || pendingState(g) === filter)
    .sort((a, b) => rank[pendingState(a)] - rank[pendingState(b)] || String(a.last_read_at || "").localeCompare(String(b.last_read_at || "")) || a.full_name.localeCompare(b.full_name, "he"));
}

export function pendingCounts(): Record<PendingFilter, number> {
  const all = pendingGuests();
  return {
    all: all.length,
    read: all.filter((g) => pendingState(g) === "read").length,
    unread: all.filter((g) => pendingState(g) === "unread").length,
    failed: all.filter((g) => pendingState(g) === "failed").length,
  };
}
