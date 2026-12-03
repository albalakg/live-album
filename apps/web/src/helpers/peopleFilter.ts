/**
 * People filter inside "אלבום האירוע › תמונות וקבצים" (replaces the separate people page).
 * Pure helpers: data comes from GET events/{id}/people + GET events/{id}/people/asset-map.
 */
import type { FaceBox } from "@/helpers/facePeople";

export type FilterPerson = {
  id: number;
  name: string;
  display_name?: string | null;
  avatar?: string | null;
  avatar_box?: FaceBox | null;
  quality_score?: number | null;
  is_clear?: boolean;
  photo_count: number;
  is_hidden?: boolean;
};

export type PeopleMatchMode = "any" | "all";
export type PeopleSpecial = "none" | null;

/** asset id → person ids */
export type AssetPeopleMap = Record<number, number[]>;

export type FaceRecognitionStatus = "disabled" | "indexing" | "ready" | "failed" | string;

/** No display name set → shown as "אדם N" in a dashed ring, with a "תנו שם" nudge. */
export function isUnnamed(p: FilterPerson): boolean {
  return !p.display_name || !String(p.display_name).trim();
}

/** Low clarity (blurry background faces): organizer-only, listed apart in the full list. */
export function isUnclear(p: FilterPerson): boolean {
  return p.is_clear === false;
}

export function normalizeAssetMap(raw: unknown): AssetPeopleMap {
  const out: AssetPeopleMap = {};
  if (!raw || typeof raw !== "object") return out;
  Object.entries(raw as Record<string, unknown>).forEach(([k, v]) => {
    const id = Number(k);
    if (!Number.isFinite(id) || !Array.isArray(v)) return;
    out[id] = v.map(Number).filter((n) => Number.isFinite(n));
  });
  return out;
}

/** Per-person file counts, limited to assets the organizer can see in the library. */
export function countByPerson(map: AssetPeopleMap, assetIds: number[]): Record<number, number> {
  const counts: Record<number, number> = {};
  for (const id of assetIds) {
    const ps = map[id];
    if (!ps) continue;
    for (const p of ps) counts[p] = (counts[p] || 0) + 1;
  }
  return counts;
}

export function assetMatches(
  personIds: number[] | undefined,
  selected: number[],
  mode: PeopleMatchMode,
  special: PeopleSpecial
): boolean {
  const ps = personIds || [];
  if (special === "none") return ps.length === 0;
  if (!selected.length) return true;
  return mode === "all"
    ? selected.every((id) => ps.includes(id))
    : selected.some((id) => ps.includes(id));
}

/** Named first, then unnamed; each by file count (desc). Unclear faces are excluded from the row. */
export function stripOrder(people: FilterPerson[], counts: Record<number, number>): FilterPerson[] {
  const byCount = (a: FilterPerson, b: FilterPerson) =>
    (counts[b.id] || 0) - (counts[a.id] || 0) || (b.quality_score || 0) - (a.quality_score || 0);
  const clear = people.filter((p) => !isUnclear(p));
  return [
    ...clear.filter((p) => !isUnnamed(p)).sort(byCount),
    ...clear.filter((p) => isUnnamed(p)).sort(byCount),
  ];
}

/** "דנה", "דנה ויוסי", "דנה, יוסי ומיכל" */
export function joinHebrewNames(names: string[]): string {
  if (names.length <= 1) return names[0] || "";
  if (names.length === 2) return `${names[0]} ו${names[1]}`;
  return `${names.slice(0, -1).join(", ")} ו${names[names.length - 1]}`;
}

export function filesLabel(n: number): string {
  if (n <= 0) return "אין קבצים";
  if (n === 1) return "קובץ אחד";
  if (n === 2) return "שני קבצים";
  return `${n} קבצים`;
}

/** Stable pastel pair (dark letter on light tile) for people with no avatar photo. */
const PASTELS: Array<[string, string]> = [
  ["#f3dfc2", "#4a3512"],
  ["#d9ece8", "#0f3b37"],
  ["#f6d9dc", "#6e1f29"],
  ["#e1dcf3", "#33265e"],
  ["#dde8d2", "#2b4116"],
  ["#ffe7c2", "#5e3a07"],
];
export function pastelFor(id: number): [string, string] {
  return PASTELS[Math.abs(id) % PASTELS.length];
}

/** Parse ?person=1,2 */
export function parsePersonQuery(raw: unknown): number[] {
  const s = Array.isArray(raw) ? raw.join(",") : String(raw ?? "");
  return s
    .split(",")
    .map((x) => Number(x.trim()))
    .filter((n) => Number.isInteger(n) && n > 0);
}
