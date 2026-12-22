import type { PageMeta } from "@/types/admin-api";
import type { VendorListingSource, VendorStatus } from "@/types/admin-vendors";

export type ClaimRequestType = "claim" | "removal";
export type ClaimRequestStatus = "pending" | "approved" | "rejected";

export interface AdminClaimRequest {
  id: number;
  type: ClaimRequestType;
  status: ClaimRequestStatus;
  contact_name: string;
  contact_email: string;
  contact_phone: string | null;
  proof_url: string | null;
  notes: string | null;
  submitted_by: { id: number; name: string; email: string } | null;
  ip_address: string | null;
  vendor: {
    id: number;
    name: string;
    status: VendorStatus;
    listing_source: VendorListingSource | null;
    category: { key: string; name: string } | null;
    city: string | null;
    website: string | null;
    instagram: string | null;
    public_source_note: string | null;
  } | null;
  reviewed_at: string | null;
  created_at: string | null;
}

export interface AdminClaimRequestList {
  items: AdminClaimRequest[];
  meta: PageMeta;
  counts: Partial<Record<ClaimRequestStatus, number>>;
}
