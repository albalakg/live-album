import Time from "@/helpers/time";

/** Human date for profile ticket fields, e.g. 14.12.2026. */
export function formatProfileDate(value: string | null | undefined): string {
  if (!value) return "";
  const extracted = Time.extractDate(value);
  if (extracted) return extracted.replace(/\//g, ".");
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) return "";
  const day = String(parsed.getDate()).padStart(2, "0");
  const month = String(parsed.getMonth() + 1).padStart(2, "0");
  return `${day}.${month}.${parsed.getFullYear()}`;
}

export function formatEventChipDate(value: string | null | undefined): string {
  if (!value) return "";
  if (/^\d{2}\/\d{2}\/\d{4}$/.test(value)) return value.replace(/\//g, ".");
  return formatProfileDate(value);
}
