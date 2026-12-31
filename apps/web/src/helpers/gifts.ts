/** Couple gift-link settings (stage 1). Gifts are live only when the toggle is on and the URL is valid https. */

export const GIFT_LINK_MAX = 500;
export const GIFT_MODE_EXTERNAL = "external_link";

export function normalizeGiftLink(value: string | null | undefined): string {
  return String(value || "").trim();
}

export function giftLinkError(value: string | null | undefined): string {
  const link = normalizeGiftLink(value);
  if (!link) return "";
  if (link.length > GIFT_LINK_MAX) return "הקישור ארוך מדי (עד 500 תווים).";
  if (!/^https:\/\//i.test(link)) return "קישור המתנה חייב להתחיל ב-https://";
  try {
    const url = new URL(link);
    if (url.protocol !== "https:" || !url.hostname) return "קישור המתנה אינו כתובת תקינה.";
  } catch {
    return "קישור המתנה אינו כתובת תקינה.";
  }
  return "";
}

export function isValidGiftLink(value: string | null | undefined): boolean {
  const link = normalizeGiftLink(value);
  return link !== "" && giftLinkError(link) === "";
}

export function giftsAreActive(config: {
  gift_enabled?: unknown;
  gift_mode?: unknown;
  gift_link?: unknown;
} | null | undefined): boolean {
  if (!config) return false;
  const enabled = config.gift_enabled === true || config.gift_enabled === 1 || config.gift_enabled === "1" || config.gift_enabled === "true";
  const mode = String(config.gift_mode || GIFT_MODE_EXTERNAL);
  return enabled && mode === GIFT_MODE_EXTERNAL && isValidGiftLink(String(config.gift_link || ""));
}
