/** Client-side due helpers aligned with TaskDueDateService. */

export function formatDueHe(iso: string | null | undefined): string {
  if (!iso) return "";
  const d = new Date(iso + (iso.length <= 10 ? "T12:00:00" : ""));
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString("he-IL", { weekday: "short", day: "numeric", month: "short" });
}

export function dayDiff(a: Date, b: Date): number {
  const sod = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
  return Math.round((sod(a) - sod(b)) / 864e5);
}

export function shiftPreview(
  eventDateIso: string,
  offsetValue: number,
  offsetUnit: string,
  offsetDir: string
): Date {
  const base = new Date(eventDateIso + (eventDateIso.length <= 10 ? "T12:00:00" : ""));
  const d = new Date(base.getFullYear(), base.getMonth(), base.getDate());
  if (offsetDir === "on" || !offsetValue) return d;
  const sign = offsetDir === "before" ? -1 : 1;
  if (offsetUnit === "month") {
    const day = d.getDate();
    d.setDate(1);
    d.setMonth(d.getMonth() + sign * offsetValue);
    const max = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
    d.setDate(Math.min(day, max));
    return d;
  }
  d.setDate(d.getDate() + sign * offsetValue * (offsetUnit === "week" ? 7 : 1));
  return d;
}

export function toYmd(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}
