export type AdminEnvironment = "local" | "prod";

export type UserStatus = "active" | "pending" | "disabled" | "other";
export type EventStatus =
  | "inactive"
  | "active"
  | "pending"
  | "in_progress"
  | "ready"
  | "closed"
  | "blocked"
  | "other";
export type PlanSlug = "trial" | "classic" | "premium" | "other";

export interface ApiEnvelope<T> {
  message: string;
  status: boolean;
  data: T;
}

export interface PageMeta {
  page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface Paged<T> {
  items: T[];
  meta: PageMeta;
}

export interface AdminPlan {
  id: number;
  slug: PlanSlug;
  name: string;
  files_allowed: number;
  events_allowed: number;
  storage_days: number;
  price: number;
}

export interface AdminUser {
  id: number;
  first_name: string;
  last_name: string;
  email: string;
  role: "admin" | "user";
  status: UserStatus;
  status_code: number;
  auth_provider: string;
  google_only: boolean;
  events_count: number;
  plan: AdminPlan | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface AdminEvent {
  id: number;
  name: string;
  path: string;
  event_type: string | null;
  status: EventStatus;
  status_code: number;
  archived: boolean;
  protected: boolean;
  owner: { id: number; name: string; email: string };
  plan: AdminPlan | null;
  order: {
    id: number;
    order_number: string;
    status: "paid" | "not_paid";
    price: number;
    paid_at: string | null;
  } | null;
  starts_at: string | null;
  finished_at: string | null;
  expires_at: string | null;
  files: { total: number; images: number; videos: number; limit: number | null };
  seating_addon: boolean;
  messaging_pro: boolean;
  created_at: string | null;
  last_upload_at?: string | null;
}

export interface AdminAuditEntry {
  id: number;
  action: string;
  target_type: "user" | "event" | "vendor";
  target_id: number | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
  client_environment: AdminEnvironment | null;
  server_environment: string | null;
  admin: { id: number; name?: string; email?: string };
  created_at: string | null;
}

export interface AdminEventFeatures {
  seating: {
    addon_unlocked: boolean;
    paid_purchase_id: number | null;
    feature_enabled: boolean;
    paywall_enabled: boolean;
    effective: boolean;
  };
  messaging: { pro_addon: boolean; feature_enabled: boolean };
}

export interface AdminEventDetail {
  event: AdminEvent;
  features: AdminEventFeatures;
  audit: AdminAuditEntry[];
}

export interface AdminUserDetail {
  user: AdminUser;
  events: AdminEvent[];
  audit: AdminAuditEntry[];
}

export interface AdminMe {
  id: number;
  first_name: string;
  last_name: string;
  email: string;
  role: "admin";
  server_environment: string;
  protected_event_ids: number[];
}

export interface DashboardStats {
  users: {
    total: number;
    active: number;
    pending: number;
    disabled: number;
    admins: number;
    new_7d: number;
    new_30d: number;
  };
  events: {
    total: number;
    by_status: Partial<Record<EventStatus, number>>;
    live_now: number;
    upcoming_30d: number;
  };
  files: { total: number; images: number; videos: number };
  orders: { paid_30d: number; revenue_30d: number };
  recent_admin_actions: AdminAuditEntry[];
  server: { environment: string; time: string };
}

export interface ResetLinkResult {
  url: string;
  expires_at: string;
  emailed: boolean;
  google_only: boolean;
}

export interface UserEditPayload {
  first_name: string;
  last_name: string;
  email: string;
}
