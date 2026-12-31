import axios from "axios";

type Envelope<T> = { data: T };
const unwrap = <T>(res: { data: Envelope<T> }): T => res.data.data;

export interface GiftHostSettings {
  payments_enabled: boolean;
  mode: "off" | "external_link" | "payments";
  gift_enabled: boolean;
  external_link: string | null;
  suggested_amounts: number[];
  min_amount: number;
  max_amount: number;
  fee_percent: number;
  fee_payer: "guest" | "couple";
  absolute_cap: number;
  currency: string;
  recipient: { provider: string; kyc_status: string; provider_recipient_id: string | null };
  warning: string | null;
}

export interface GiftPaymentRow {
  public_id: string;
  status: string;
  gift_amount: number;
  fee_amount: number;
  total_amount: number;
  currency: string;
  payer_name: string;
  payer_contact: string | null;
  blessing: string | null;
  thanks_sent: boolean;
  flagged: boolean;
  paid_at: string | null;
  created_at: string | null;
}

export interface GiftPublicSettings {
  event_name: string;
  slug: string;
  suggested_amounts: number[];
  min_amount: number;
  max_amount: number;
  fee_percent: number;
  fee_payer: "guest" | "couple";
  currency: string;
}

export interface GiftMockPage {
  page_id: string;
  event_name: string;
  payment: GiftPaymentRow;
}

export interface GiftPayStart {
  public_id: string;
  redirect_url: string;
}

export function shekels(agorot: number): string {
  return (agorot / 100).toLocaleString("he-IL", { minimumFractionDigits: 0, maximumFractionDigits: 2 });
}

export const giftsApi = {
  settings: (eventId: number) => axios.get(`/events/${eventId}/gifts/settings`).then((r) => unwrap<GiftHostSettings>(r)),
  saveSettings: (eventId: number, payload: Partial<GiftHostSettings> & { suggested_amounts?: number[] }) =>
    axios.put(`/events/${eventId}/gifts/settings`, payload).then((r) => unwrap<GiftHostSettings>(r)),
  onboard: (eventId: number) => axios.post(`/events/${eventId}/gifts/onboarding`).then((r) => unwrap<GiftHostSettings>(r)),
  refreshKyc: (eventId: number) => axios.post(`/events/${eventId}/gifts/kyc/refresh`).then((r) => unwrap<GiftHostSettings>(r)),
  list: (eventId: number) => axios.get(`/events/${eventId}/gifts/payments`).then((r) => unwrap<GiftPaymentRow[]>(r)),
  thanks: (eventId: number, publicId: string, thanks: boolean) =>
    axios.patch(`/events/${eventId}/gifts/payments/${publicId}/thanks`, { thanks_sent: thanks }).then((r) => unwrap<GiftPaymentRow>(r)),
  publicSettings: (slug: string) => axios.get(`/public/gifts/${slug}`).then((r) => unwrap<GiftPublicSettings>(r)),
  pay: (slug: string, payload: { gift_amount: number; payer_name: string; payer_contact?: string; blessing?: string }) =>
    axios.post(`/public/gifts/${slug}/pay`, payload).then((r) => unwrap<GiftPayStart>(r)),
  status: (publicId: string) => axios.get(`/public/gifts/payments/${publicId}`).then((r) => unwrap<GiftPaymentRow>(r)),
  mockPage: (pageId: string) => axios.get(`/public/gifts/mock/pages/${pageId}`).then((r) => unwrap<GiftMockPage>(r)),
  mockComplete: (pageId: string, outcome: string) =>
    axios.post(`/public/gifts/mock/pages/${pageId}/complete`, { outcome }).then((r) => unwrap<GiftPaymentRow>(r)),
};
