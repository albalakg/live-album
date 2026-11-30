/* Builds the names/date/type that frames and event stickers are drawn from,
 * using the event details the owner already filled in (event_configs.couple_names, starts_at). */
import { ALL_TOOL_IDS, type EditorEventInfo, type EditorToolId } from "./editorData";

const TYPE_LABEL: Record<string, string> = {
  wedding: "חתונה",
  barmitzvah: "בר מצווה",
  batmitzvah: "בת מצווה",
  birthday: "יום הולדת",
  brit: "ברית",
  corporate: "אירוע",
  party: "מסיבה",
  festival: "פסטיבל",
};

interface EventLike {
  name?: string | null;
  starts_at?: string | null;
  event_type?: string | null;
  config?: {
    couple_names?: string | null;
    photo_editor_options?: unknown;
  } | null;
}

function datePartsJerusalem(iso: string): { d: string; m: string; y: string } | null {
  const t = Date.parse(iso.includes("T") || iso.endsWith("Z") ? iso : iso.replace(" ", "T") + "Z");
  if (Number.isNaN(t)) return null;
  try {
    const parts = new Intl.DateTimeFormat("en-GB", { timeZone: "Asia/Jerusalem", day: "2-digit", month: "2-digit", year: "numeric" }).formatToParts(new Date(t));
    const get = (k: string) => parts.find((p) => p.type === k)?.value || "";
    return { d: get("day"), m: get("month"), y: get("year") };
  } catch (e) {
    const dt = new Date(t);
    return { d: String(dt.getDate()).padStart(2, "0"), m: String(dt.getMonth() + 1).padStart(2, "0"), y: String(dt.getFullYear()) };
  }
}

export function buildEditorEvent(event: EventLike | null | undefined): EditorEventInfo {
  const names = String(event?.config?.couple_names || event?.name || "").trim() || "SnapShare";
  const parts = event?.starts_at ? datePartsJerusalem(String(event.starts_at)) : null;
  const date = parts ? `${parts.d}.${parts.m}.${parts.y}` : "";
  const short = parts ? `${parts.d}.${parts.m}.${parts.y.slice(-2)}` : "";
  const hashtag = "#" + names.replace(/\s*&\s*/g, "_ו").replace(/\s+/g, "_").replace(/[^\u0590-\u05FFA-Za-z0-9_]/g, "");
  const rawType = String(event?.event_type || "").toLowerCase().replace(/[\s_-]/g, "");
  const looksLikeCouple = /&|\sו\S/.test(names);
  const type = TYPE_LABEL[rawType] || (looksLikeCouple ? "חתונה" : "מזל טוב");
  return { names, date, short, hashtag, type };
}

/** Tools the event owner turned off (event_configs.photo_editor_options.disabled_tools). */
export function disabledEditorTools(event: EventLike | null | undefined): EditorToolId[] {
  let raw: unknown = event?.config?.photo_editor_options;
  if (typeof raw === "string") {
    try {
      raw = JSON.parse(raw);
    } catch (e) {
      raw = null;
    }
  }
  const list = raw && typeof raw === "object" ? (raw as { disabled_tools?: unknown }).disabled_tools : null;
  if (!Array.isArray(list)) return [];
  return ALL_TOOL_IDS.filter((id) => list.includes(id));
}
