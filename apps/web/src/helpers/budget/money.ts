import type {
  BudgetExpense,
  BudgetPayment,
  BudgetStateResponse,
  ExpenseStatus,
} from "./types";

import { GIFT_PARTIC as GIFT_PARTIC_CONST } from "./constants";

export const MON = ["ינו׳", "פבר׳", "מרץ", "אפר׳", "מאי", "יוני", "יולי", "אוג׳", "ספט׳", "אוק׳", "נוב׳", "דצמ׳"];

export const GIFT_PARTIC = GIFT_PARTIC_CONST;

export type PayStatus = "paid" | "overdue" | "soon" | "up";

export const PAY_STATUS_LABELS: Record<PayStatus, string> = {
  paid: "שולם",
  overdue: "באיחור",
  soon: "בקרוב",
  up: "ממתין",
};

export function num(n: number): string {
  return Math.round(n).toLocaleString("he-IL");
}

/** Plain text: "12,000 ₪" (mock order). */
export function ils(n: number | null | undefined): string {
  const v = Math.round(Number(n) || 0);
  return `${v < 0 ? "−" : ""}${num(Math.abs(v))} ₪`;
}

export function ilsSigned(n: number): string {
  const v = Math.round(n);
  return `${v < 0 ? "−" : "+"}${num(Math.abs(v))} ₪`;
}

export function expectedOf(e: Pick<BudgetExpense, "agreed" | "quote" | "planned" | "expected">): number {
  if (e.expected != null && e.expected > 0) return Number(e.expected);
  return Number(e.agreed ?? e.quote ?? e.planned ?? 0);
}

export function paidOf(e: BudgetExpense): number {
  return e.payments.filter((p) => p.is_paid).reduce((a, p) => a + p.amount, 0) || Number(e.paid) || 0;
}

export function scheduledOf(e: BudgetExpense): number {
  return e.payments.reduce((a, p) => a + p.amount, 0);
}

export function dparse(iso: string): Date {
  return new Date(iso + "T12:00:00");
}

export function fdate(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = dparse(iso.slice(0, 10));
  return `${d.getDate()}.${d.getMonth() + 1}.${String(d.getFullYear()).slice(2)}`;
}

export function daysBetween(a: string, b: string): number {
  return Math.round((dparse(b.slice(0, 10)).getTime() - dparse(a.slice(0, 10)).getTime()) / 86400000);
}

export function todayIso(): string {
  return new Date().toISOString().slice(0, 10);
}

export function eventPassed(startsAt: string | null | undefined): boolean {
  if (!startsAt) return false;
  return daysBetween(todayIso(), startsAt.slice(0, 10)) < 0;
}

export function daysLabel(iso: string): string {
  const d = daysBetween(todayIso(), iso.slice(0, 10));
  if (d === 0) return "היום";
  if (d === 1) return "מחר";
  if (d > 0) return `בעוד ${d} ימים`;
  return `לפני ${-d} ימים`;
}

export function payStatus(p: BudgetPayment): PayStatus {
  if (p.is_paid) return "paid";
  if (p.is_late) return "overdue";
  if (!p.due_date) return "up";
  const d = daysBetween(todayIso(), p.due_date);
  if (d < 0) return "overdue";
  if (d <= 14) return "soon";
  return "up";
}

export interface BudgetTotals {
  planned: number;
  expected: number;
  paid: number;
  reserve: number;
  remaining: number;
  agreed: number;
  quotedOnly: number;
  ideas: number;
}

export function totals(state: BudgetStateResponse): BudgetTotals {
  const t: BudgetTotals = {
    planned: 0,
    expected: 0,
    paid: 0,
    reserve: 0,
    remaining: 0,
    agreed: 0,
    quotedOnly: 0,
    ideas: 0,
  };
  for (const e of state.expenses) {
    if (e.reserve) {
      t.reserve += Number(e.planned || 0);
      continue;
    }
    t.planned += Number(e.planned || 0);
    t.expected += expectedOf(e);
    t.paid += paidOf(e);
    if (e.agreed != null) t.agreed += e.agreed;
    else if (e.quote != null) t.quotedOnly += e.quote;
    else t.ideas += Number(e.planned || 0);
  }
  t.remaining = Math.max(0, t.expected - t.paid);
  return t;
}

export interface CatBreakdownRow {
  id: number | "none";
  name: string;
  color: string;
  planned: number;
  expected: number;
  paid: number;
  agreedUnpaid: number;
  open: number;
  reserve: boolean;
  items: BudgetExpense[];
}

export function categoryBreakdownFull(state: BudgetStateResponse): CatBreakdownRow[] {
  const map = new Map<number | "none", CatBreakdownRow>();
  for (const c of state.categories) {
    map.set(c.id, {
      id: c.id,
      name: c.name,
      color: c.color,
      planned: 0,
      expected: 0,
      paid: 0,
      agreedUnpaid: 0,
      open: 0,
      reserve: false,
      items: [],
    });
  }
  for (const e of state.expenses) {
    const key = e.category_id ?? "none";
    if (!map.has(key)) {
      map.set(key, {
        id: key,
        name: "ללא קטגוריה",
        color: "#5e564e",
        planned: 0,
        expected: 0,
        paid: 0,
        agreedUnpaid: 0,
        open: 0,
        reserve: false,
        items: [],
      });
    }
    const row = map.get(key)!;
    row.items.push(e);
    row.planned += Number(e.planned || 0);
    if (e.reserve) {
      row.reserve = true;
      continue;
    }
    const x = expectedOf(e);
    const p = paidOf(e);
    row.expected += x;
    row.paid += p;
    if (e.agreed != null) row.agreedUnpaid += Math.max(0, x - p);
    else row.open += x;
  }
  return Array.from(map.values()).filter((r) => r.items.length > 0 || r.planned > 0);
}

/** Legacy simple breakdown for any remaining callers. */
export function categoryBreakdown(state: BudgetStateResponse) {
  return categoryBreakdownFull(state)
    .filter((r) => !r.reserve && (r.expected > 0 || r.paid > 0))
    .map((r) => ({ name: r.name, color: r.color, expected: r.expected, paid: r.paid }));
}

export function allPayments(state: BudgetStateResponse) {
  const out: { expense: BudgetExpense; payment: BudgetPayment }[] = [];
  for (const e of state.expenses) {
    for (const p of e.payments) out.push({ expense: e, payment: p });
  }
  return out;
}

export function upcomingPayments(state: BudgetStateResponse, limit = 5) {
  return allPayments(state)
    .filter((x) => !x.payment.is_paid)
    .sort((a, b) => (a.payment.due_date || "9999").localeCompare(b.payment.due_date || "9999"))
    .slice(0, limit);
}

export interface CashflowMonth {
  key: string;
  paid: number;
  overdue: number;
  up: number;
}

export function cashflowMonths(state: BudgetStateResponse): CashflowMonth[] {
  const months: Record<string, CashflowMonth> = {};
  for (const { payment: p } of allPayments(state)) {
    const iso = (p.paid_at || p.due_date || "").slice(0, 7);
    if (!iso || iso.length < 7) continue;
    const m = months[iso] || (months[iso] = { key: iso, paid: 0, overdue: 0, up: 0 });
    const s = payStatus(p);
    if (s === "paid") m.paid += p.amount;
    else if (s === "overdue") m.overdue += p.amount;
    else m.up += p.amount;
  }
  const keys = Object.keys(months).sort();
  if (!keys.length) return [];
  const list: string[] = [];
  let y = +keys[0].slice(0, 4);
  let mo = +keys[0].slice(5);
  const last = keys[keys.length - 1];
  while (`${y}-${String(mo).padStart(2, "0")}` <= last) {
    list.push(`${y}-${String(mo).padStart(2, "0")}`);
    mo++;
    if (mo > 12) {
      mo = 1;
      y++;
    }
  }
  return list.map((k) => months[k] || { key: k, paid: 0, overdue: 0, up: 0 });
}

export interface ForecastModelBase {
  fixed: number;
  unit: number;
  avgHeads: number;
  wAvg: number;
  reserve: number;
  minB: number;
}

export function fcModel(state: BudgetStateResponse, avgHeads = 2, wAvg = 1000): ForecastModelBase {
  let fixed = 0;
  let unit = 0;
  for (const e of state.expenses) {
    if (e.reserve) continue;
    if (e.mode === "per_head" && e.scale && e.unit_price != null) {
      unit += e.unit_price;
    } else if (!(e.mode === "per_head" && e.scale)) {
      fixed += expectedOf(e);
    }
  }
  return {
    fixed,
    unit,
    avgHeads,
    wAvg,
    reserve: totals(state).reserve,
    minB: state.budget.min_billed ?? 0,
  };
}

export function fcNet(
  m: ForecastModelBase,
  guests: number,
  gift: number,
  partic: number
): { inc: number; cost: number; net: number } {
  const parties = Math.max(guests / Math.max(m.avgHeads, 0.5), 0.01);
  const inc = parties * gift * (partic / 100);
  const cost = m.fixed + m.unit * Math.max(guests, m.minB);
  return { inc, cost, net: inc - cost };
}

/** Keep older forecastModel API used by previous UI. */
export function forecastModel(
  state: BudgetStateResponse,
  opts: { guests: number; avgGift: number; participationPct: number }
) {
  const m = fcModel(state);
  const r = fcNet(m, opts.guests, opts.avgGift, opts.participationPct);
  const couples = opts.guests / 2;
  const giftNeeded =
    couples > 0
      ? Math.ceil(r.cost / couples / (opts.participationPct / 100) / 50) * 50
      : 0;
  let guestsNeeded = 0;
  for (let g = 40; g <= 600; g++) {
    if (fcNet(m, g, opts.avgGift, opts.participationPct).net >= 0) {
      guestsNeeded = g;
      break;
    }
  }
  return {
    cost: r.cost,
    income: r.inc,
    balance: r.net,
    giftNeeded,
    guestsNeeded,
    heads: Math.max(opts.guests, m.minB),
    fixed: m.fixed,
    perHead: m.unit,
  };
}

export function statusChipClass(status: ExpenseStatus | PayStatus | string): string {
  return `st st-${status}`;
}

export function guestsExpected(state: BudgetStateResponse): number {
  return (
    state.guest_stats?.people_confirmed ||
    state.stats.people_confirmed ||
    state.guest_stats?.people_invited ||
    state.stats.people_invited ||
    150
  );
}
