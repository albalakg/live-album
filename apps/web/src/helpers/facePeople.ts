export type FaceBox = {
  left: number;
  top: number;
  width: number;
  height: number;
};

export type FaceClarityTier = "high" | "mid" | "low";

/** Hebrew photo count with correct singular / dual forms. */
export function photoCountLabel(count: number | null | undefined): string {
  const n = Number(count) || 0;
  if (n <= 0) return "אין תמונות";
  if (n === 1) return "תמונה אחת";
  if (n === 2) return "שתי תמונות";
  return `${n} תמונות`;
}

/** Clarity score (1–10) → tier used for colors and labels. */
export function clarityTier(score: number | null | undefined): FaceClarityTier {
  const s = Number(score) || 0;
  if (s >= 8) return "high";
  if (s >= 5) return "mid";
  return "low";
}

export function clarityLabel(score: number | null | undefined): string {
  const tier = clarityTier(score);
  if (tier === "high") return "פנים ברורות";
  if (tier === "mid") return "פנים סבירות";
  return "פנים לא ברורות";
}

/**
 * Square head crop (in % of a square frame) for an image of natural size w×h
 * and a Rekognition face box (0–1). Pads the face so hair and chin fit.
 */
export function faceCropStyle(
  box: FaceBox,
  w: number,
  h: number,
  padding = 1.5
): Record<string, string> {
  const fw = box.width * w;
  const fh = box.height * h;
  const cx = (box.left + box.width / 2) * w;
  // Rekognition boxes run brow-to-chin; nudge up so the hair is in frame.
  const cy = (box.top + box.height / 2) * h - fh * 0.08;
  const side = Math.max(1, Math.min(Math.max(fw, fh) * padding, w, h));
  const x0 = Math.min(Math.max(cx - side / 2, 0), w - side);
  const y0 = Math.min(Math.max(cy - side / 2, 0), h - side);
  const pct = (v: number) => `${((v / side) * 100).toFixed(3)}%`;
  return {
    width: pct(w),
    height: pct(h),
    left: pct(-x0),
    top: pct(-y0),
  };
}
