import axios from "axios";
import type {
  AiSearchResponse,
  CatalogFilters,
  CatalogResponse,
  ClaimRequestPayload,
  ClaimRequestResponse,
  CreateCustomVendorPayload,
  InquiryResponse,
  MyVendorItem,
  MyVendorsResponse,
  RecommendationsResponse,
  VendorContext,
  VendorDetailResponse,
  VendorsMeta,
  VendorTaskSuggestionsResponse,
  VendorTasksResponse,
} from "./types";

function unwrap<T>(res: { data: { data?: T; status?: boolean } }): T {
  return (res.data?.data ?? res.data) as T;
}

const base = (eventId: number) => "events/" + eventId + "/vendors";

export function catalogParams(f: Partial<CatalogFilters>): Record<string, string | number> {
  const p: Record<string, string | number> = {};
  if (f.category && f.category !== "all") p.category = f.category;
  if (f.region && f.region !== "all") p.region = f.region;
  if (f.q) p.q = f.q;
  if (f.min_rating) p.min_rating = f.min_rating;
  if (f.max_price) p.max_price = f.max_price;
  if (f.tiers && f.tiers.length) p.tiers = f.tiers.join(",");
  if (f.style) p.style = f.style;
  if (f.guests) p.guests = f.guests;
  if (f.hide_busy) p.hide_busy = 1;
  if (f.sort && f.sort !== "match") p.sort = f.sort;
  if (f.page && f.page > 1) p.page = f.page;
  return p;
}

export const vendorsApi = {
  meta: (eventId: number) => axios.get(base(eventId) + "/meta").then((r) => unwrap<VendorsMeta>(r)),
  savePrefs: (eventId: number, payload: Record<string, unknown>) =>
    axios.put(base(eventId) + "/prefs", payload).then((r) => unwrap<VendorContext>(r)),
  recommendations: (eventId: number) =>
    axios.get(base(eventId) + "/recommendations").then((r) => unwrap<RecommendationsResponse>(r)),
  catalog: (eventId: number, filters: Partial<CatalogFilters>) =>
    axios
      .get(base(eventId) + "/catalog", { params: catalogParams(filters) })
      .then((r) => unwrap<CatalogResponse>(r)),
  aiSearch: (eventId: number, text: string) =>
    axios.post(base(eventId) + "/search/ai", { text }).then((r) => unwrap<AiSearchResponse>(r)),
  vendor: (eventId: number, vendorId: number) =>
    axios.get(base(eventId) + "/catalog/" + vendorId).then((r) => unwrap<VendorDetailResponse>(r)),
  explain: (eventId: number, vendorId: number) =>
    axios
      .get(base(eventId) + "/catalog/" + vendorId + "/explain")
      .then((r) => unwrap<{ text: string; source: "ai" | "rules" }>(r)),
  inquire: (eventId: number, vendorId: number, payload: Record<string, unknown>) =>
    axios
      .post(base(eventId) + "/catalog/" + vendorId + "/inquiries", payload)
      .then((r) => unwrap<InquiryResponse>(r)),
  mine: (eventId: number) => axios.get(base(eventId) + "/mine").then((r) => unwrap<MyVendorsResponse>(r)),
  save: (eventId: number, vendorId: number, status?: string) =>
    axios
      .post(base(eventId) + "/mine", { vendor_id: vendorId, ...(status ? { status } : {}) })
      .then((r) => unwrap<MyVendorItem>(r)),
  createCustom: (eventId: number, payload: CreateCustomVendorPayload) =>
    axios.post(base(eventId) + "/mine/custom", payload).then((r) => unwrap<MyVendorItem>(r)),
  update: (eventId: number, id: number, payload: Record<string, unknown>) =>
    axios.patch(base(eventId) + "/mine/" + id, payload).then((r) => unwrap<MyVendorItem>(r)),
  remove: (eventId: number, id: number) =>
    axios
      .delete(base(eventId) + "/mine/" + id)
      .then((r) => unwrap<{ deleted: boolean; id: number; preserved_tasks?: number }>(r)),
  vendorTasks: (eventId: number, id: number) =>
    axios.get(base(eventId) + "/mine/" + id + "/tasks").then((r) => unwrap<VendorTasksResponse>(r)),
  linkTasks: (eventId: number, id: number, payload: { task_ids?: number[]; unlink_task_ids?: number[] }) =>
    axios
      .post(base(eventId) + "/mine/" + id + "/link-tasks", payload)
      .then((r) => unwrap<{ linked_task_ids: number[]; unlinked_task_ids: number[]; mine: MyVendorItem }>(r)),
  taskSuggestions: (eventId: number, id: number) =>
    axios
      .get(base(eventId) + "/mine/" + id + "/task-suggestions")
      .then((r) => unwrap<VendorTaskSuggestionsResponse>(r)),
  applyTaskSuggestions: (
    eventId: number,
    id: number,
    payload: { create_keys?: string[]; link_task_ids?: number[]; detach_task_ids?: number[] }
  ) =>
    axios
      .post(base(eventId) + "/mine/" + id + "/task-suggestions", payload)
      .then((r) => unwrap<{ created: unknown[]; linked_task_ids: number[]; detached_task_ids: number[] }>(r)),
  claimRequest: (vendorId: number, payload: ClaimRequestPayload) =>
    axios.post("vendors/" + vendorId + "/claim-request", payload).then((r) => unwrap<ClaimRequestResponse>(r)),
  linkBudget: (eventId: number, id: number) =>
    axios
      .post(base(eventId) + "/mine/" + id + "/budget")
      .then((r) => unwrap<{ mine: MyVendorItem; expense_id: number; created: boolean }>(r)),
};
