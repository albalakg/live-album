/** Event AI assistant ("ליאור · מפיקת האירוע שלך") – shapes returned by /api/events/:id/assistant/*. */

export type AssistantPage = "overview" | "guests" | "tasks" | "budget" | "vendors" | "seating" | "messages" | "details" | "other";

export type InsightSeverity = "urgent" | "warn" | "info" | "ok";

export interface AssistantInsightAction {
  type: "navigate" | "ask";
  label: string;
  to?: string;
  prompt?: string;
}

export interface AssistantInsight {
  key: string;
  severity: InsightSeverity;
  icon: string;
  title: string;
  body: string;
  action: AssistantInsightAction;
  pages: string[];
  hash: string;
}

export interface AssistantThread {
  id: number;
  title: string;
  page_origin: string | null;
  message_count: number;
  last_message_at: string | null;
  preview: string | null;
}

export interface AssistantQuota {
  tier: "free" | "paid" | null;
  used_today: number;
  limit_day: number | null;
  used_month: number;
  limit_month: number | null;
  resets_day_at: string;
}

export interface ActionFieldOption {
  value: string;
  label: string;
}

export interface ActionField {
  key: string;
  label: string;
  value: string | number | null;
  input: "text" | "number" | "select" | "date" | "textarea" | "readonly";
  options?: ActionFieldOption[];
  display?: string | null;
}

export type ActionState = "pending" | "done" | "rejected" | "failed";

export interface ActionResult {
  resource?: "guests" | "tasks" | "budget" | "vendors" | "messaging" | "seating";
  guest?: Record<string, unknown> & { id: number };
  task?: { id: number | null; title: string; due_date: string | null };
  expense?: { id: number; title: string; planned: number | null };
  event_vendor?: { id: number | null; status: string };
  handoff?: { key: string; audience: string; text: string };
  navigate?: string;
  sent?: boolean;
}

export interface ActionBlock {
  type: "action";
  action_id: string;
  kind: string;
  state: ActionState;
  title: string;
  icon: string;
  confirm_label: string;
  done_text: string;
  note: string | null;
  fields: ActionField[];
  editable: string[];
  result: ActionResult | null;
}

export interface VendorCardData {
  id: number;
  name: string;
  category?: { key: string; name: string } | null;
  city?: string | null;
  region_name?: string | null;
  price_from?: number | null;
  price_on_request?: boolean;
  rating?: number | null;
  reviews?: number | null;
  match?: { total?: number; reasons?: string[] } | null;
  busy?: boolean;
  is_index_listing?: boolean;
  mine?: unknown;
}

export interface StatItem {
  label: string;
  value: string;
  tone: "ok" | "warn" | "muted";
}

export type MessageBlock =
  | ActionBlock
  | { type: "vendors"; items: VendorCardData[] }
  | { type: "stats"; items: StatItem[] }
  | { type: "chips"; items: string[] }
  | { type: "sources"; items: string[] }
  | { type: "link"; label: string; to: string };

export interface AssistantMessage {
  id: number;
  role: "user" | "assistant";
  content: string;
  blocks: MessageBlock[];
  free: boolean;
  created_at: string | null;
  /** client-only: optimistic message waiting for the server */
  pending?: boolean;
}

export interface BootstrapResponse {
  enabled: boolean;
  page: AssistantPage;
  insights: AssistantInsight[];
  threads: AssistantThread[];
  suggestions: string[];
  quota: AssistantQuota;
}

export interface ThreadResponse {
  thread: AssistantThread;
  messages: AssistantMessage[];
}

export interface TurnResponse extends ThreadResponse {
  quota: AssistantQuota;
}

export interface ConfirmResponse {
  action: ActionBlock;
  result: ActionResult;
  already: boolean;
}

/** Which dashboard page the host is on, from the route path. */
export function pageFromPath(path: string): AssistantPage {
  const seg = path.replace(/^\/event\/?/, "").split("/")[0] || "";
  if (!seg) return "overview";
  const known: AssistantPage[] = ["guests", "tasks", "budget", "vendors", "seating", "messages", "details"];
  return (known as string[]).includes(seg) ? (seg as AssistantPage) : "other";
}
