import axios from "axios";
import type { VendorCategoryMeta } from "./types";

export type VendorApplicationStatus = "draft" | "pending" | "active" | "suspended" | "rejected";

export interface VendorApplicationItem {
  id: number;
  name: string;
  category: string | null;
  status: VendorApplicationStatus;
  rejection_reason: string | null;
  submitted_at: string | null;
}

export interface VendorApplyMeta {
  signup_enabled: boolean;
  items: VendorApplicationItem[];
  categories: VendorCategoryMeta[];
  regions: { key: string; name: string; cities: string[] }[];
  styles: { key: string; name: string }[];
  event_types: { key: string; name: string }[];
}

function unwrap<T>(res: { data: { data?: T; status?: boolean } }): T {
  return (res.data?.data ?? res.data) as T;
}

export const vendorApplicationsApi = {
  dashboard: () => axios.get("vendors/applications").then((r) => unwrap<VendorApplyMeta>(r)),
  apply: (payload: Record<string, unknown>) =>
    axios.post("vendors/applications", payload).then((r) => unwrap<{ id: number; status: VendorApplicationStatus }>(r)),
};
