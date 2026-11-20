/** Relative luminance (ITU-R BT.601). Wizard palette `b` values are dark browns for light pages. */
export function isHexDark(hex: string): boolean {
  const m = /^#?([0-9a-f]{6})$/i.exec(String(hex).trim());
  if (!m) return false;
  const n = parseInt(m[1], 16);
  const r = (n >> 16) & 255;
  const g = (n >> 8) & 255;
  const b = n & 255;
  return (r * 299 + g * 587 + b * 114) / 1000 < 150;
}

/** Light ink on dark surfaces, dark ink on light/mid surfaces (CTA + nav active chips). */
export function contrastInk(bg: string): string {
  return isHexDark(bg) ? "#F7F1E8" : "#14110F";
}

/**
 * Default CTA / nav-active chip backgrounds per template (mirrors themes/*.css).
 * Used so overrides can always pair --*-ink with a contrasting foreground.
 */
export const TEMPLATE_CHIP_BG: Record<string, { cta: string; navOn: string }> = {
  "wedding-1": { cta: "#3A2A22", navOn: "#3A2A22" },
  "wedding-2": { cta: "#C9A36A", navOn: "#C9A36A" },
  "barmitzvah-1": { cta: "#1F7A72", navOn: "#1F7A72" },
  "barmitzvah-2": { cta: "#D4AF37", navOn: "#D4AF37" },
  "birthday-1": { cta: "#E15A6A", navOn: "#E15A6A" },
  "birthday-2": { cta: "#8B3A4A", navOn: "#8B3A4A" },
  "brit-1": { cta: "#2C3828", navOn: "#2C3828" },
  "brit-2": { cta: "#5A3228", navOn: "#5A3228" },
  "corporate-1": { cta: "#1A2830", navOn: "#1A2830" },
  "corporate-2": { cta: "#D4AF37", navOn: "#D4AF37" },
  "party-1": { cta: "#FF2E9A", navOn: "#FF2E9A" },
  "party-2": { cta: "#D06018", navOn: "#D06018" },
  "festival-1": { cta: "#FF8A3A", navOn: "#FF8A3A" },
  "festival-2": { cta: "#2A1C14", navOn: "#2A1C14" },
};
