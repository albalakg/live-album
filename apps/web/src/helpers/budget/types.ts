export type BudgetTab = "overview" | "expenses" | "vendors" | "income" | "forecast" | "templates";
export type ExpenseStatus = "idea" | "quoted" | "booked" | "paid";
export type ExpenseMode = "fixed" | "per_head";
export type GiftStatus = "received" | "check_pending" | "expected" | "none";
export type GiftKind = "check" | "bit" | "paybox" | "cash" | "transfer" | "bank" | "card";

export const STATUS_LABELS: Record<ExpenseStatus, string> = {
  idea: "רעיון",
  quoted: "הצעה",
  booked: "סגור",
  paid: "שולם",
};

export const KIND_LABELS: Record<string, string> = {
  check: "צ׳ק",
  bit: "Bit",
  paybox: "PayBox",
  cash: "מזומן",
  transfer: "העברה",
  bank: "העברה בנקאית",
  card: "כרטיס אשראי",
};

export const GIFT_STATUS_LABELS: Record<GiftStatus, string> = {
  received: "התקבל",
  check_pending: "צ׳ק להפקדה",
  expected: "צפוי",
  none: "לא נמסר",
};

export interface BudgetPayment {
  id: number;
  expense_id: number;
  label: string;
  amount: number;
  due_date: string | null;
  paid_at: string | null;
  method: string | null;
  task_id: number | null;
  is_paid: boolean;
  is_late: boolean;
  sort: number;
}

export interface BudgetQuote {
  id: number;
  expense_id: number;
  vendor_name: string;
  amount: number;
  includes: string | null;
  picked: boolean;
  sort: number;
}

export interface BudgetExpense {
  id: number;
  category_id: number | null;
  title: string;
  vendor_name: string | null;
  vendor_ref: string | null;
  mode: ExpenseMode;
  unit_price: number | null;
  qty: number | null;
  planned: number | null;
  quote: number | null;
  agreed: number | null;
  expected: number;
  paid: number;
  remaining: number;
  status: ExpenseStatus;
  note: string | null;
  reserve: boolean;
  scale: boolean;
  sort: number;
  payments: BudgetPayment[];
  quotes: BudgetQuote[];
}

export interface BudgetCategory {
  id: number;
  name: string;
  color: string;
  sort: number;
}

export interface BudgetGift {
  id: number;
  event_guest_id: number;
  guest_name?: string | null;
  group_id?: number | null;
  party_size?: number | null;
  kind: string;
  status: GiftStatus;
  amount: number;
  date: string | null;
  note: string | null;
}

export interface BudgetGroupAvg {
  event_guest_group_id: number;
  name: string;
  side: string | null;
  color: string | null;
  avg_per_couple: number;
}

export interface BudgetStats {
  budget_total: number;
  expected_cost: number;
  paid: number;
  remaining: number;
  gifts_received: number;
  gifts_expected: number;
  balance_expected: number;
  overdue_payments: number;
  people_invited: number;
  people_confirmed: number;
}

export interface BudgetTemplateItem {
  id: number;
  key: string;
  title: string;
  basis: "head" | "fixed" | "pct";
  low: number;
  mid: number;
  high: number;
  sources: string[];
  category: string;
  notes: string | null;
  sort: number;
}

export interface BudgetTemplate {
  id: number;
  event_type: string;
  mock_key: string | null;
  name: string;
  version: number;
  default_guests: number;
  icon: string | null;
  guest_note: string | null;
  totals: unknown[];
  items: BudgetTemplateItem[];
}

export interface BudgetTemplatesCatalog {
  sources: { id: string; label: string; url: string }[];
  region_factors: Record<string, { label: string; factor: number }>;
  templates: BudgetTemplate[];
}

export interface EventBudgetRow {
  id: number;
  event_id: number;
  total: number;
  currency: string;
  template_key: string | null;
  reserve_pct: number | null;
  guaranteed: number | null;
  min_billed: number | null;
  forecast: {
    guests?: number;
    avg_gift?: number;
    participation_pct?: number;
    preset?: string;
  };
}

export interface BudgetStateResponse {
  event: {
    id: number;
    name: string;
    event_type: string | null;
    starts_at: string | null;
  };
  budget: EventBudgetRow;
  categories: BudgetCategory[];
  expenses: BudgetExpense[];
  gifts: BudgetGift[];
  group_avgs: BudgetGroupAvg[];
  guest_stats: Record<string, number>;
  stats: BudgetStats;
  show_income: boolean;
  templates: BudgetTemplatesCatalog;
}
