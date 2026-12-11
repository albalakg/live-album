import type { BudgetStateResponse } from "./types";

/**
 * "My templates": budgets the host saved to reuse in another event.
 * Stored in this browser only (localStorage). There is no server-side per-user template model yet.
 */
export const MY_TEMPLATES_KEY = "snapshare.budget.myTemplates";
const STARTED_KEY = "snapshare.budget.started.";

export interface MyTemplateExpense {
  title: string;
  category: string | null;
  planned: number;
  mode: "fixed" | "per_head";
  unit_price: number | null;
  qty: number | null;
  reserve: boolean;
  scale: boolean;
  note: string | null;
}

export interface MyTemplate {
  id: string;
  name: string;
  savedAt: string;
  eventType: string | null;
  guests: number;
  categories: { name: string; color: string }[];
  expenses: MyTemplateExpense[];
}

export function loadMyTemplates(): MyTemplate[] {
  try {
    const raw = JSON.parse(localStorage.getItem(MY_TEMPLATES_KEY) || "[]");
    return Array.isArray(raw) ? (raw as MyTemplate[]) : [];
  } catch {
    return [];
  }
}

export function storeMyTemplates(list: MyTemplate[]): boolean {
  try {
    localStorage.setItem(MY_TEMPLATES_KEY, JSON.stringify(list));
    return true;
  } catch {
    return false;
  }
}

/** Copy of the current budget (categories, amounts, guests) that does not change the budget itself. */
export function snapshotBudget(state: BudgetStateResponse, name: string): MyTemplate {
  const catName = new Map(state.categories.map((c) => [c.id, c.name]));
  const usedCats = state.categories.filter((c) => state.expenses.some((e) => e.category_id === c.id));
  return {
    id: "mt" + Date.now().toString(36),
    name: name.trim(),
    savedAt: new Date().toISOString().slice(0, 10),
    eventType: state.event.event_type,
    guests: Number(state.budget.forecast?.guests || state.stats.people_invited || 0),
    categories: usedCats.map((c) => ({ name: c.name, color: c.color })),
    expenses: state.expenses.map((e) => ({
      title: e.title,
      category: e.category_id != null ? catName.get(e.category_id) || null : null,
      planned: Math.round(Number(e.planned ?? e.agreed ?? e.quote ?? 0)),
      mode: e.mode,
      unit_price: e.unit_price,
      qty: e.qty,
      reserve: !!e.reserve,
      scale: !!e.scale,
      note: e.note,
    })),
  };
}

/** Once an event had a budget (or the host chose "start from scratch") the start screen stays away. */
export function wasStarted(eventId: number): boolean {
  try {
    return localStorage.getItem(STARTED_KEY + eventId) === "1";
  } catch {
    return false;
  }
}

export function markStarted(eventId: number): void {
  try {
    localStorage.setItem(STARTED_KEY + eventId, "1");
  } catch {
    /* private mode: the start screen simply shows again */
  }
}

/** After "start from scratch" the event's budget is fresh again, so the start screen may show. */
export function clearStarted(eventId: number): void {
  try {
    localStorage.removeItem(STARTED_KEY + eventId);
  } catch {
    /* private mode: nothing stored */
  }
}
