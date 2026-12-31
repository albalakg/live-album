export type TaskStatus = "todo" | "in_progress" | "done";
export type TaskPriority = "high" | "medium" | "low";
export type TaskView = "timeline" | "list" | "kanban" | "calendar";
export type CalendarViewMode = "day" | "week" | "month" | "year";
export type TaskKind = "task" | "meeting";
export type VendorLinkState = "linked" | "free" | "unlinked" | "removed";

export interface TaskChecklistItem {
  id?: number;
  text: string;
  is_done: boolean;
  sort?: number;
}

export interface TaskDependency {
  id: number;
  title: string;
  status: TaskStatus;
}

export interface TaskEventVendorRef {
  id: number;
  vendor_id: number | null;
  name: string;
  status: string;
  is_private: boolean;
  category_key: string | null;
}

export interface EventTask {
  id: number;
  title: string;
  category: string;
  kind?: TaskKind;
  status: TaskStatus;
  priority: TaskPriority;
  owner_user_id: number | null;
  owner_label: string | null;
  offset_value: number;
  offset_unit: "day" | "week" | "month";
  offset_dir: "before" | "on" | "after";
  relative_label: string;
  pinned_due_date: string | null;
  due_date: string | null;
  due_time?: string | null;
  duration_minutes?: number | null;
  location?: string | null;
  is_late: boolean;
  est_cost: number | null;
  actual_cost: number | null;
  vendor_category: string | null;
  vendor_name: string | null;
  event_vendor_id?: number | null;
  vendor_link_state?: VendorLinkState | null;
  event_vendor?: TaskEventVendorRef | null;
  payment_id?: number | null;
  payment_paid?: boolean | null;
  payment_label?: string | null;
  notes: string | null;
  reminder_days: number;
  source: "template" | "ai" | "manual";
  ai_reason: string | null;
  template_key: string | null;
  vendor_template_key?: string | null;
  template_item_id: number | null;
  completed_at: string | null;
  updated_at?: string | null;
  sort: number;
  checklist: TaskChecklistItem[];
  depends_on: TaskDependency[];
}

export interface TaskStats {
  total: number;
  done: number;
  open: number;
  late: number;
  next_7_days: number;
  est_cost_open: number;
}

export interface TaskVendorSummary {
  open_vendor_tasks: number;
  upcoming_payments_7d: number;
  unlinked_free_tasks: number;
  vendors_booked: number;
  vendors_total: number;
  next_meeting: {
    id: number;
    title: string;
    due_date: string | null;
    due_time: string | null;
    location: string | null;
    vendor_name: string | null;
    event_vendor_id: number | null;
  } | null;
}

export interface TasksStateResponse {
  event: {
    id: number;
    name: string;
    event_type: string | null;
    starts_at: string | null;
  };
  template: { id: number; name: string; version: number; event_type: string } | null;
  tasks: EventTask[];
  removed: { template_item_id: number; key?: string; title?: string; category?: string }[];
  stats: TaskStats;
  categories: string[];
}

export interface AiSuggestion {
  title: string;
  category: string;
  priority: TaskPriority;
  offset_value: number;
  offset_unit: string;
  offset_dir: string;
  reason: string;
  est_cost: number | null;
  vendor_category: string | null;
  checklist: string[];
}

export const CATEGORY_LABELS: Record<string, string> = {
  plan: "תכנון ותקציב",
  venue: "מקום",
  food: "אוכל ושתייה",
  media: "צילום והפקה",
  music: "מוזיקה ובידור",
  decor: "עיצוב",
  guests: "הזמנות ואורחים",
  ritual: "טקס",
  attire: "לבוש ויופי",
  logi: "לוגיסטיקה",
  content: "תוכן ונאומים",
  day: "יום האירוע",
  after: "אחרי האירוע",
};

export const STATUS_LABELS: Record<TaskStatus, string> = {
  todo: "לביצוע",
  in_progress: "בביצוע",
  done: "הושלם",
};

export const PRIORITY_LABELS: Record<TaskPriority, string> = {
  high: "גבוהה",
  medium: "בינונית",
  low: "נמוכה",
};
