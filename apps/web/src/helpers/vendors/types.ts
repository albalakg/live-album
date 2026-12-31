export type VendorEventStatus = "saved" | "sent" | "quote" | "booked" | "declined";
export type PriceUnit = "event" | "head";

export type ListingSource = "self_registered" | "public_index";
export type ClaimRequestType = "claim" | "removal";

export interface ClaimRequestPayload {
  type: ClaimRequestType;
  contact_name: string;
  contact_email: string;
  contact_phone?: string | null;
  proof_url?: string | null;
  notes?: string | null;
}

export interface ClaimRequestResponse {
  id: number;
  type: ClaimRequestType;
  status: "pending" | "approved" | "rejected";
  duplicate: boolean;
}

export interface VendorCategoryRef {
  key: string;
  name: string;
  icon: string | null;
  color: string | null;
}

export interface VendorCategoryMeta extends VendorCategoryRef {
  id: number;
  price_unit: PriceUnit;
  uses_capacity: boolean;
}

export interface VendorContext {
  event_type: string;
  event_type_name: string;
  date: string | null;
  city: string | null;
  city_source: "prefs" | "venue" | null;
  region: string | null;
  region_name: string | null;
  guests: number | null;
  budget: number | null;
  vendors_allocation: number | null;
  styles: string[];
  shares: Record<string, number>;
  has_prefs: boolean;
}

export interface VendorMatchSummary {
  total: number;
  reasons: string[];
  estimate: number | null;
  allocation: number | null;
}

export interface VendorCardData {
  id: number;
  slug: string;
  name: string;
  tagline: string | null;
  category: VendorCategoryRef | null;
  city: string | null;
  region: string | null;
  region_name: string | null;
  price_from: number | null;
  price_on_request: boolean;
  price_unit: PriceUnit;
  tier: number | null;
  rating: number | null;
  reviews: number;
  verified: boolean;
  featured: boolean;
  is_demo: boolean;
  /** self_registered = the vendor joined SnapShare; public_index = unverified listing built from public information. */
  listing_source: ListingSource;
  is_index_listing: boolean;
  cover: string | null;
  match: VendorMatchSummary | null;
  busy: boolean;
  mine: { id: number; status: VendorEventStatus } | null;
}

export interface VendorPackage {
  id: number;
  name: string;
  price: number | null;
  price_on_request: boolean;
  unit: PriceUnit;
  features: string[];
}

export interface VendorReviewItem {
  id: number;
  rating: number;
  text: string | null;
  author: string;
  date: string | null;
}

export interface VendorDetail extends VendorCardData {
  bio: string | null;
  years_active: number | null;
  response_hours: number | null;
  capacity_min: number | null;
  capacity_max: number | null;
  phone: string | null;
  whatsapp: string | null;
  website: string | null;
  instagram: string | null;
  areas: { key: string; name: string | null }[];
  styles: { key: string; name: string }[];
  event_types: { key: string; name: string }[];
  packages: VendorPackage[];
  media: { path: string; caption: string | null }[];
  review_items: VendorReviewItem[];
}

export interface ScorePart {
  key: string;
  label: string;
  weight: number;
  /** 0..1 share of the weight this vendor earned. */
  value: number;
  note: string;
}

export interface VendorDetailResponse {
  context: VendorContext;
  vendor: VendorDetail;
  score: VendorMatchSummary & { eligible: boolean; parts: ScorePart[] };
  availability: { from: string; to: string; busy_days: string[]; event_date: string | null };
}

export interface VendorsMeta {
  event: { id: number; name: string; event_type: string; starts_at: string | null };
  context: VendorContext;
  categories: VendorCategoryMeta[];
  regions: { key: string; name: string; cities: string[] }[];
  styles: { key: string; name: string }[];
  event_types: { key: string; name: string }[];
  statuses: VendorEventStatus[];
  saved_count: number;
}

export interface RecommendationSection {
  category: VendorCategoryMeta;
  allocation: number | null;
  share: number;
  total: number;
  vendors: VendorCardData[];
}

export interface RecommendationsResponse {
  context: VendorContext;
  stats: {
    budget: number | null;
    vendors_allocation: number | null;
    top_picks_estimate: number;
    categories_total: number;
    categories_with_saved: number;
    hidden_busy: number;
  };
  sections: RecommendationSection[];
}

export interface CatalogFilters {
  category: string;
  region: string;
  q: string;
  min_rating: number;
  max_price: number | null;
  tiers: number[];
  style: string;
  guests: number | null;
  hide_busy: boolean;
  sort: "match" | "rating" | "price_asc" | "price_desc";
  page: number;
}

export interface CatalogResponse {
  context: VendorContext;
  total: number;
  page: number;
  per_page: number;
  last_page: number;
  busy_count: number;
  vendors: VendorCardData[];
}

export interface AiSearchResponse {
  filters: {
    category: string | null;
    region: string | null;
    city: string | null;
    max_price: number | null;
    style: string | null;
    guests: number | null;
    min_rating: number | null;
  };
  source: "ai" | "rules";
  summary: string[];
}

export interface VendorTaskCounts {
  total: number;
  done: number;
  open: number;
  late: number;
}

export interface UnlinkedFreeTask {
  id: number;
  title: string;
  vendor_name: string;
  vendor_link_state: string;
  due_date: string | null;
  status: string;
}

export interface MyVendorItem {
  id: number;
  is_private?: boolean;
  name?: string;
  status: VendorEventStatus;
  est_price: number | null;
  agreed_price: number | null;
  estimate: number | null;
  notes: string | null;
  package: VendorPackage | null;
  budget_expense_id: number | null;
  booked_at: string | null;
  updated_at: string | null;
  task_counts?: VendorTaskCounts;
  auto_linked?: { count: number; task_ids: number[] };
  vendor: {
    id: number | null;
    name: string;
    city: string | null;
    phone?: string | null;
    status: string;
    price_on_request: boolean;
    is_demo: boolean;
    is_private?: boolean;
    listing_source?: ListingSource | "private";
    is_index_listing?: boolean;
    category: VendorCategoryRef | null;
  } | null;
}

export interface MyVendorsResponse {
  context: VendorContext;
  items: MyVendorItem[];
  unlinked_free_tasks?: UnlinkedFreeTask[];
  budget: {
    used: number;
    vendors_allocation: number | null;
    event_budget: number | null;
    categories: { category: VendorCategoryMeta; allocation: number | null; used: number; count: number }[];
    has_budget_feature: boolean;
  };
}

export interface CreateCustomVendorPayload {
  name: string;
  category_key?: string | null;
  phone?: string | null;
  city?: string | null;
  status?: VendorEventStatus;
  notes?: string | null;
}

export interface VendorPaymentRow {
  id: number;
  expense_id: number;
  label: string;
  amount: number;
  due_date: string | null;
  paid_at: string | null;
  method: string | null;
  task_id: number | null;
}

export interface VendorTasksResponse {
  mine: MyVendorItem;
  tasks: import("@/helpers/tasks/types").EventTask[];
  payments: VendorPaymentRow[];
}

export interface VendorTaskSuggestionItem {
  key: string;
  title: string;
  short_title: string;
  category: string;
  due_date: string;
  is_deposit: boolean;
  already_has_deposit_payment: boolean;
}

export interface VendorTaskSuggestionsResponse {
  status: VendorEventStatus;
  vendor_name: string;
  suggestions: VendorTaskSuggestionItem[];
  category_candidates: { id: number; title: string; due_date: string | null; category: string }[];
  open_tasks_to_review: { id: number; title: string; due_date: string | null; has_payment: boolean }[];
}

export interface InquiryResponse {
  inquiry: { id: number; status: string; created_at: string };
  mine: MyVendorItem;
  whatsapp_url: string | null;
  text: string;
}
