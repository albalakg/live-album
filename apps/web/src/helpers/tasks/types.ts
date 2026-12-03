export type TaskStatus = "todo" | "in_progress" | "done";
export type TaskPriority = "high" | "medium" | "low";
export type TaskView = "timeline" | "list" | "kanban" | "calendar";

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

export interface EventTask {
  id: number;
  title: string;
  category: string;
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
  is_late: boolean;
  est_cost: number | null;
  actual_cost: number | null;
  vendor_category: string | null;
  vendor_name: string | null;
  notes: string | null;
  reminder_days: number;
  source: "template" | "ai" | "manual";
  ai_reason: string | null;
  template_key: string | null;
  template_item_id: number | null;
  completed_at: string | null;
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
