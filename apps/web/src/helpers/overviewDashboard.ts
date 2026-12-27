/**
 * Overview v2 helpers: countdown parts, the five most relevant open tasks, due hints and Hebrew dates.
 * Pure functions (no framework imports) so they stay easy to reason about.
 */
import type { EventTask } from "@/helpers/tasks/types";
import { parseOverviewInstant } from "@/helpers/overviewTiming";

export interface CountdownParts {
  days: number;
  hours: number;
  minutes: number;
  seconds: number;
  totalMs: number;
}

export function countdownParts(targetMs: number, nowMs: number): CountdownParts {
  const totalMs = Math.max(0, targetMs - nowMs);
  const s = Math.floor(totalMs / 1000);
  return {
    days: Math.floor(s / 86400),
    hours: Math.floor((s % 86400) / 3600),
    minutes: Math.floor((s % 3600) / 60),
    seconds: s % 60,
    totalMs,
  };
}

export function pad2(n: number): string {
  return String(Math.max(0, n)).padStart(2, "0");
}

/** Local midnight of a YYYY-MM-DD due date (due dates are calendar days, not instants). */
function dueDayMs(due: string | null | undefined): number | null {
  if (!due) return null;
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(due));
  if (!m) return null;
  return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])).getTime();
}

function startOfDay(ms: number): number {
  const d = new Date(ms);
  return new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
}

export function daysUntilDue(task: EventTask, nowMs: number): number | null {
  const due = dueDayMs(task.due_date);
  if (due == null) return null;
  return Math.round((due - startOfDay(nowMs)) / 86400000);
}

export function isTaskLate(task: EventTask, nowMs: number): boolean {
  if (task.status === "done") return false;
  if (task.is_late) return true;
  const d = daysUntilDue(task, nowMs);
  return d != null && d < 0;
}

const PRIORITY_RANK: Record<string, number> = { high: 0, medium: 1, low: 2 };

/**
 * Open tasks only. Order: late first, then nearest due date, high priority first on ties,
 * tasks without a due date last.
 */
export function sortRelevantTasks(tasks: EventTask[], nowMs: number): EventTask[] {
  return tasks
    .filter((t) => t.status !== "done")
    .map((t, i) => ({ t, i }))
    .sort((a, b) => {
      const la = isTaskLate(a.t, nowMs) ? 0 : 1;
      const lb = isTaskLate(b.t, nowMs) ? 0 : 1;
      if (la !== lb) return la - lb;
      const da = dueDayMs(a.t.due_date);
      const db = dueDayMs(b.t.due_date);
      if (da == null && db != null) return 1;
      if (db == null && da != null) return -1;
      if (da != null && db != null && da !== db) return da - db;
      const pa = PRIORITY_RANK[a.t.priority] ?? 1;
      const pb = PRIORITY_RANK[b.t.priority] ?? 1;
      if (pa !== pb) return pa - pb;
      const sa = Number(a.t.sort ?? 0);
      const sb = Number(b.t.sort ?? 0);
      if (sa !== sb) return sa - sb;
      return a.i - b.i;
    })
    .map((x) => x.t);
}

export function pickRelevantTasks(tasks: EventTask[], nowMs: number, limit = 5): EventTask[] {
  return sortRelevantTasks(tasks, nowMs).slice(0, limit);
}

export type DueTone = "late" | "soon" | "later";

export interface DueHint {
  text: string;
  tone: DueTone;
}

function daysWord(n: number): string {
  if (n === 1) return "יום";
  if (n === 2) return "יומיים";
  return `${n} ימים`;
}

/** "באיחור 3 ימים", "היום", "מחר", "בעוד יומיים", "בעוד 12 ימים", "בעוד 3 שבועות", "בעוד חודשיים"… */
export function dueHint(task: EventTask, nowMs: number): DueHint {
  const d = daysUntilDue(task, nowMs);
  if (d == null) {
    return { text: task.relative_label || "ללא מועד", tone: "later" };
  }
  if (d < 0 || task.is_late) {
    const late = Math.max(1, -d);
    return { text: late === 1 ? "באיחור יום" : `באיחור ${daysWord(late)}`, tone: "late" };
  }
  if (d === 0) return { text: "היום", tone: "soon" };
  if (d === 1) return { text: "מחר", tone: "soon" };
  if (d <= 7) return { text: `בעוד ${daysWord(d)}`, tone: "soon" };
  if (d < 30) {
    const w = Math.round(d / 7);
    if (w <= 1) return { text: "בעוד שבוע", tone: "later" };
    if (w === 2) return { text: "בעוד שבועיים", tone: "later" };
    return { text: `בעוד ${w} שבועות`, tone: "later" };
  }
  const mo = Math.round(d / 30);
  if (mo <= 1) return { text: "בעוד חודש", tone: "later" };
  if (mo === 2) return { text: "בעוד חודשיים", tone: "later" };
  return { text: `בעוד ${mo} חודשים`, tone: "later" };
}

/** "יום חמישי, 4 במרץ 2027 · 19:30" */
export function formatEventDateHe(startsAt: string | null | undefined): string {
  const ms = parseOverviewInstant(startsAt);
  if (ms == null) return "";
  const d = new Date(ms);
  const date = d.toLocaleDateString("he-IL", {
    weekday: "long",
    day: "numeric",
    month: "long",
    year: "numeric",
  });
  const time = `${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
  return `${date} · ${time}`;
}

export function formatTimeHe(startsAt: string | null | undefined): string {
  const ms = parseOverviewInstant(startsAt);
  if (ms == null) return "";
  const d = new Date(ms);
  return `${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
}

export function formatIls(n: number | null | undefined): string {
  const v = Math.round(Number(n) || 0);
  return `₪${v.toLocaleString("he-IL")}`;
}

export function pct(part: number, total: number): number {
  if (!total || total <= 0) return 0;
  return Math.max(0, Math.min(100, Math.round((part / total) * 100)));
}
