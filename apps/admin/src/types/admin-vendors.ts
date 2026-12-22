import type { AdminAuditEntry, PageMeta } from "@/types/admin-api";

export type VendorStatus = "draft" | "pending" | "active" | "suspended" | "rejected";
export type VendorPriceUnit = "event" | "head";
/** self_registered = the business registered itself; public_index = unverified index listing built from public info. */
export type VendorListingSource = "self_registered" | "public_index";

export interface AdminVendorRow {
  id: number;
  name: string;
  category: { key: string; name: string } | null;
  city: string | null;
  region: string | null;
  region_name: string | null;
  status: VendorStatus;
  source: string | null;
  listing_source: VendorListingSource;
  is_demo: boolean;
  verified: boolean;
  price_from: number | null;
  price_on_request: boolean;
  price_unit: VendorPriceUnit;
  rating: number | null;
  reviews: number;
  phone: string | null;
  owner: { id: number; name: string; email: string } | null;
  submitted_at: string | null;
  created_at: string | null;
}

export interface AdminVendorPackage {
  id?: number;
  name: string;
  price: number | null;
  price_on_request: boolean;
  unit: VendorPriceUnit;
  features: string[];
}

export interface AdminVendorFull extends AdminVendorRow {
  tagline: string | null;
  bio: string | null;
  whatsapp: string | null;
  email: string | null;
  website: string | null;
  instagram: string | null;
  capacity_min: number | null;
  capacity_max: number | null;
  years_active: number | null;
  response_hours: number | null;
  rejection_reason: string | null;
  public_source_note: string | null;
  pending_claim_requests: number;
  areas: string[];
  styles: string[];
  event_types: string[];
  packages: AdminVendorPackage[];
  blocked_dates: string[];
  approved_at: string | null;
}

export interface AdminVendorList {
  items: AdminVendorRow[];
  meta: PageMeta;
  counts: Partial<Record<VendorStatus, number>>;
}

export interface AdminVendorDetail {
  vendor: AdminVendorFull;
  usage: { events: number; booked: number; inquiries: number };
  audit: AdminAuditEntry[];
}

export interface AdminVendorMeta {
  categories: { id: number; key: string; name: string; price_unit: VendorPriceUnit }[];
  regions: { key: string; name: string }[];
  styles: { key: string; name: string }[];
  event_types: { key: string; name: string }[];
  statuses: VendorStatus[];
}
