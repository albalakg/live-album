/* SnapShare photo editor: pure canvas rendering shared by the preview and the export.
 * Ported from the approved mock (photo-editor-mock/js/render.js). No dependencies. */
import { MAX_EXPORT_DIMENSION } from "@/helpers/uploadValidation";
import {
  FILTERS,
  FONTS,
  type EditorEventInfo,
  type FontDef,
  type TextStyleId,
} from "./editorData";

type Ctx = CanvasRenderingContext2D;
type Paint = string | CanvasGradient;
type HeartSpec = [number, number, number, string, number];
interface TxtExtra {
  ls?: string;
  stroke?: [string, number];
  shadow?: [string, number, number?];
}

export interface Adjustments {
  bright: number;
  contrast: number;
  sat: number;
  warmth: number;
  vignette: number;
}
export interface CropRect {
  x: number;
  y: number;
  w: number;
  h: number;
}
export interface Geo {
  rot: number;
  flip: boolean;
  straight: number;
  crop: CropRect;
}
export interface Stroke {
  tool: "brush" | "marker" | "eraser";
  color: string;
  size: number;
  pts: [number, number][];
}
interface ObjBase {
  id: number;
  x: number;
  y: number;
  size: number;
  rot: number;
}
export interface TextObj extends ObjBase {
  type: "text";
  text: string;
  font: string;
  color: string;
  style: TextStyleId;
  align: "center" | "right" | "left";
}
export interface StickerObj extends ObjBase {
  type: "sticker";
  sid: string;
}
export type EditorObj = TextObj | StickerObj;
export interface EditorState extends Geo {
  ratio: string;
  filter: string;
  intensity: number;
  adj: Adjustments;
  frame: string;
  strokes: Stroke[];
  objs: EditorObj[];
}
export interface RenderOpts {
  useCrop?: boolean;
  plain?: boolean;
  filterId?: string;
  frame?: boolean;
}
export interface TextColors {
  fg: string;
  bg?: string;
  stroke?: string;
  shadow?: boolean;
}

let currentEvent: EditorEventInfo = {
  names: "",
  date: "",
  short: "",
  hashtag: "#SnapShare",
  type: "",
};
/** Frames and event stickers read the event's names and date from here. */
export function setEditorEvent(ev: EditorEventInfo): void {
  currentEvent = ev;
}
/** "נועה & דניאל" -> ["נועה", "& דניאל"] for the two-line stamp. */
function splitNames(names: string): [string, string] {
  const m = names.match(/^(.+?)\s*(&|\+|\sו)\s*(.+)$/);
  if (!m) return [names, ""];
  return [m[1].trim(), `${m[2].trim() === "ו" ? "ו" : "& "}${m[3].trim()}`];
}


// ---------- geometry ----------
export const gdims = (Wo: number, Ho: number, S: Geo): { Gw: number; Gh: number } => (S.rot % 180 ? { Gw: Ho, Gh: Wo } : { Gw: Wo, Gh: Ho });
export const coverScale = (w: number, h: number, deg: number): number => {
  const a = Math.abs(deg) * Math.PI / 180, c = Math.cos(a), s = Math.sin(a);
  return Math.max((w * c + h * s) / w, (w * s + h * c) / h);
};
export const outDims = (Wo: number, Ho: number, S: Geo): { w: number; h: number } => { const { Gw, Gh } = gdims(Wo, Ho, S); return { w: S.crop.w * Gw, h: S.crop.h * Gh }; };

function drawGeom(ctx: Ctx, src: CanvasImageSource, Wo: number, Ho: number, S: Geo, useCrop: boolean): void {
  const { Gw, Gh } = gdims(Wo, Ho, S);
  const c = useCrop ? S.crop : { x: 0, y: 0, w: 1, h: 1 };
  const TW = ctx.canvas.width, TH = ctx.canvas.height;
  ctx.save();
  ctx.scale(TW / (c.w * Gw), TH / (c.h * Gh));
  ctx.translate(-c.x * Gw, -c.y * Gh);
  ctx.translate(Gw / 2, Gh / 2);
  const m = S.flip ? -1 : 1;
  if (S.flip) ctx.scale(-1, 1);
  ctx.rotate(m * S.straight * Math.PI / 180);
  const k = coverScale(Gw, Gh, S.straight);
  ctx.scale(k, k);
  ctx.rotate(m * S.rot * Math.PI / 180);
  ctx.drawImage(src, -Wo / 2, -Ho / 2, Wo, Ho);
  ctx.restore();
}

export const adjustFilter = (a: Adjustments): string => {
  const p: string[] = [];
  if (a.bright) p.push(`brightness(${(1 + a.bright / 250).toFixed(3)})`);
  if (a.contrast) p.push(`contrast(${(1 + a.contrast / 200).toFixed(3)})`);
  if (a.sat) p.push(`saturate(${(1 + a.sat / 100).toFixed(3)})`);
  return p.join(" ");
};

function tint(ctx: Ctx, color: string, alpha: number, mode: string): void {
  const { width: W, height: H } = ctx.canvas;
  ctx.save(); ctx.globalCompositeOperation = mode; ctx.globalAlpha = alpha; ctx.fillStyle = color; ctx.fillRect(0, 0, W, H); ctx.restore();
}

/** Render the photo (geometry + look + frame) to fill ctx.canvas. */
export const renderPhoto = (ctx: Ctx, src: CanvasImageSource, Wo: number, Ho: number, S: EditorState, opt: RenderOpts = {}): void => {
  const { width: W, height: H } = ctx.canvas;
  const useCrop = opt.useCrop !== false;
  ctx.save();
  ctx.clearRect(0, 0, W, H);
  ctx.fillStyle = "#000"; ctx.fillRect(0, 0, W, H);
  const adj = opt.plain ? "" : adjustFilter(S.adj);
  ctx.filter = adj || "none";
  drawGeom(ctx, src, Wo, Ho, S, useCrop);
  if (!opt.plain) {
    const F = FILTERS.find((f) => f.id === (opt.filterId || S.filter)) || FILTERS[0];
    const t = opt.filterId ? 1 : S.intensity / 100;
    if (F.f && t > 0) { ctx.globalAlpha = t; ctx.filter = (adj + " " + F.f).trim(); drawGeom(ctx, src, Wo, Ho, S, useCrop); ctx.globalAlpha = 1; }
    ctx.filter = "none";
    if (F.tint && t > 0) tint(ctx, F.tint[0], F.tint[1] * t, F.tint[2]);
    const w = S.adj.warmth;
    if (w) tint(ctx, w > 0 ? "#ff9436" : "#3f87ff", Math.abs(w) / 100 * 0.42, "soft-light");
    const v = S.adj.vignette;
    if (v) {
      const g = ctx.createRadialGradient(W / 2, H / 2, Math.min(W, H) * 0.25, W / 2, H / 2, Math.hypot(W, H) / 2);
      g.addColorStop(0, "rgba(0,0,0,0)"); g.addColorStop(1, `rgba(0,0,0,${(v / 100 * 0.8).toFixed(3)})`);
      ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    }
    if (opt.frame !== false && S.frame && S.frame !== "none") drawFrame(ctx, S.frame, W, H);
  }
  ctx.restore();
};

// ---------- helpers ----------
export function rr(ctx: Ctx, x: number, y: number, w: number, h: number, r: number, keepPath?: boolean): void {
  r = Math.min(r, w / 2, h / 2);
  if (!keepPath) ctx.beginPath();
  ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath();
}
export function heart(ctx: Ctx, x: number, y: number, s: number, color: string, rot = 0): void {
  ctx.save(); ctx.translate(x, y); ctx.rotate(rot); ctx.scale(s / 32, s / 32); ctx.fillStyle = color;
  ctx.beginPath(); ctx.moveTo(0, 10); ctx.bezierCurveTo(-26, -6, -12, -26, 0, -12); ctx.bezierCurveTo(12, -26, 26, -6, 0, 10); ctx.fill(); ctx.restore();
}
function star4(ctx: Ctx, x: number, y: number, s: number, color: string): void {
  ctx.save(); ctx.translate(x, y); ctx.fillStyle = color; ctx.beginPath();
  ctx.moveTo(0, -s); ctx.quadraticCurveTo(0, 0, s, 0); ctx.quadraticCurveTo(0, 0, 0, s); ctx.quadraticCurveTo(0, 0, -s, 0); ctx.quadraticCurveTo(0, 0, 0, -s); ctx.fill(); ctx.restore();
}
function rng(seed: number): () => number { let s = seed >>> 0; return () => ((s = (s * 1664525 + 1013904223) >>> 0) / 4294967296); }
function txt(ctx: Ctx, str: string, x: number, y: number, font: string, color: Paint, align: CanvasTextAlign = "center", extra?: TxtExtra): void {
  ctx.save(); ctx.font = font; ctx.direction = "rtl"; ctx.textAlign = align; ctx.textBaseline = "middle";
  if (extra && extra.ls) (ctx as Ctx & { letterSpacing: string }).letterSpacing = extra.ls;
  if (extra && extra.stroke) { ctx.lineJoin = "round"; ctx.lineWidth = extra.stroke[1]; ctx.strokeStyle = extra.stroke[0]; ctx.strokeText(str, x, y); }
  if (extra && extra.shadow) { ctx.shadowColor = extra.shadow[0]; ctx.shadowBlur = extra.shadow[1]; ctx.shadowOffsetY = extra.shadow[2] || 0; }
  ctx.fillStyle = color; ctx.fillText(str, x, y); ctx.restore();
}
function ring(ctx: Ctx, W: number, H: number, t: number, fill: Paint, radius = 0): void {
  ctx.save(); ctx.beginPath(); ctx.rect(0, 0, W, H);
  if (radius) { rr(ctx, t, t, W - 2 * t, H - 2 * t, radius, true); } else ctx.rect(t, t, W - 2 * t, H - 2 * t);
  ctx.fillStyle = fill; ctx.fill("evenodd"); ctx.restore();
}

// ---------- frames (event-branded, drawn inside the output) ----------
export const drawFrame = (ctx: Ctx, id: string, W: number, H: number): void => {
  const u = Math.min(W, H) / 100;
  const E = currentEvent;
  ctx.save();
  if (id === "ivory") {
    ring(ctx, W, H, 3.4 * u, "#FBF7EF");
    ctx.strokeStyle = "#A9823F"; ctx.lineWidth = Math.max(1, 0.35 * u); ctx.strokeRect(4.6 * u, 4.6 * u, W - 9.2 * u, H - 9.2 * u);
    const bw = 52 * u, bh = 14 * u, bx = (W - bw) / 2, by = H - bh - 7 * u;
    ctx.fillStyle = "rgba(251,247,239,.94)"; rr(ctx, bx, by, bw, bh, 1.2 * u); ctx.fill();
    ctx.strokeStyle = "#A9823F"; ctx.lineWidth = Math.max(1, 0.25 * u); rr(ctx, bx + u, by + u, bw - 2 * u, bh - 2 * u, 0.8 * u); ctx.stroke();
    txt(ctx, E.names, W / 2, by + bh * 0.42, `700 ${5.2 * u}px "Frank Ruhl Libre"`, "#2B2119");
    txt(ctx, E.date, W / 2, by + bh * 0.77, `500 ${2.4 * u}px Rubik`, "#A9823F", "center", { ls: `${0.4 * u}px` });
  } else if (id === "polaroid") {
    const s = 4 * u, b = 19 * u;
    ctx.fillStyle = "#FFFEFA"; ctx.beginPath(); ctx.rect(0, 0, W, H); ctx.rect(s, s, W - 2 * s, H - s - b); ctx.fill("evenodd");
    ctx.fillStyle = "rgba(0,0,0,.08)"; ctx.fillRect(s, H - b, W - 2 * s, 0.3 * u);
    txt(ctx, E.names, W / 2, H - b * 0.6, `700 ${9.5 * u}px "Amatic SC"`, "#2B2119");
    txt(ctx, E.date, W / 2, H - b * 0.22, `500 ${2.6 * u}px Rubik`, "#8A7D70", "center", { ls: `${0.3 * u}px` });
  } else if (id === "night") {
    const g = ctx.createLinearGradient(0, H * 0.58, 0, H);
    g.addColorStop(0, "rgba(14,13,11,0)"); g.addColorStop(1, "rgba(14,13,11,.92)"); ctx.fillStyle = g; ctx.fillRect(0, H * 0.58, W, H * 0.42);
    ctx.strokeStyle = "#C9A45C"; ctx.lineWidth = Math.max(1, 0.4 * u); ctx.strokeRect(3 * u, 3 * u, W - 6 * u, H - 6 * u);
    ctx.lineWidth = Math.max(1, 0.18 * u); ctx.strokeRect(4.3 * u, 4.3 * u, W - 8.6 * u, H - 8.6 * u);
    txt(ctx, E.names, W / 2, H - 17 * u, `700 ${7 * u}px "Frank Ruhl Libre"`, "#E8C77E", "center", { shadow: ["rgba(0,0,0,.5)", 2 * u] });
    ctx.strokeStyle = "#C9A45C"; ctx.lineWidth = Math.max(1, 0.25 * u);
    ctx.beginPath(); ctx.moveTo(W / 2 - 16 * u, H - 11 * u); ctx.lineTo(W / 2 - 3 * u, H - 11 * u); ctx.moveTo(W / 2 + 3 * u, H - 11 * u); ctx.lineTo(W / 2 + 16 * u, H - 11 * u); ctx.stroke();
    star4(ctx, W / 2, H - 11 * u, 1.3 * u, "#E8C77E");
    txt(ctx, E.date, W / 2, H - 7.4 * u, `500 ${2.6 * u}px Rubik`, "#E8C77E", "center", { ls: `${0.5 * u}px` });
  } else if (id === "pastel") {
    const g = ctx.createLinearGradient(0, 0, W, H); g.addColorStop(0, "#EADFF6"); g.addColorStop(1, "#F8D3DD");
    ring(ctx, W, H, 4.5 * u, g, 6 * u);
    ([[7, 7, 4, "#F68589", -0.3], [12, 4.6, 2.4, "#9C84C8", 0.3], [W / u - 7, H / u - 7, 4.4, "#F68589", 0.2], [W / u - 12.5, H / u - 4.6, 2.6, "#9C84C8", -0.2]] as HeartSpec[])
      .forEach(([x, y, s, c, r]) => heart(ctx, x * u, y * u, s * u, c, r));
    ctx.font = `400 ${3.8 * u}px "Varela Round"`; ctx.direction = "rtl";
    const tw = ctx.measureText(E.names).width + 7 * u, th = 7.4 * u;
    ctx.fillStyle = "#fff"; ctx.shadowColor = "rgba(74,62,92,.18)"; ctx.shadowBlur = 2 * u; rr(ctx, (W - tw) / 2, H - th - 1 * u, tw, th, th / 2); ctx.fill(); ctx.shadowBlur = 0;
    txt(ctx, E.names, W / 2, H - th / 2 - 1 * u, `400 ${3.8 * u}px "Varela Round"`, "#4A3E5C");
  } else if (id === "festive") {
    const r = rng(7), cols = ["#FF6A3D", "#2FB4FF", "#FFD23F", "#FF4FA3", "#7BD88F", "#9C84C8"];
    for (let i = 0; i < 90; i++) {
      const top = i % 2 === 0, x = r() * W, y = top ? r() * 9 * u : H - r() * 7 * u;
      if (!top && x > W * 0.12 && x < W * 0.88 && y < H - 2.5 * u) continue;
      ctx.save(); ctx.translate(x, y); ctx.rotate(r() * 6); ctx.fillStyle = cols[i % cols.length];
      if (i % 3 === 0) { ctx.beginPath(); ctx.arc(0, 0, 0.9 * u, 0, 7); ctx.fill(); } else ctx.fillRect(-1.2 * u, -0.45 * u, 2.4 * u, 0.9 * u);
      ctx.restore();
    }
    const g = ctx.createLinearGradient(0, H * 0.7, 0, H); g.addColorStop(0, "rgba(28,39,87,0)"); g.addColorStop(1, "rgba(28,39,87,.55)");
    ctx.fillStyle = g; ctx.fillRect(0, H * 0.7, W, H * 0.3);
    txt(ctx, "מזל טוב!", W / 2, H - 15 * u, `400 ${12 * u}px "Suez One"`, "#FFD23F", "center", { stroke: ["#1C2757", 1.6 * u] });
    txt(ctx, E.names + "  •  " + E.short, W / 2, H - 6 * u, `700 ${3 * u}px Rubik`, "#fff", "center", { shadow: ["rgba(0,0,0,.5)", u] });
  } else if (id === "story") {
    let g = ctx.createLinearGradient(0, 0, 0, H * 0.2); g.addColorStop(0, "rgba(0,0,0,.5)"); g.addColorStop(1, "rgba(0,0,0,0)"); ctx.fillStyle = g; ctx.fillRect(0, 0, W, H * 0.2);
    g = ctx.createLinearGradient(0, H * 0.7, 0, H); g.addColorStop(0, "rgba(0,0,0,0)"); g.addColorStop(1, "rgba(0,0,0,.6)"); ctx.fillStyle = g; ctx.fillRect(0, H * 0.7, W, H * 0.3);
    ctx.font = `700 ${3.2 * u}px Rubik`; const lw = ctx.measureText("SnapShare").width + 9 * u, lh = 6.6 * u, lx = W - lw - 4 * u, ly = 4 * u;
    ctx.fillStyle = "rgba(255,255,255,.18)"; rr(ctx, lx, ly, lw, lh, lh / 2); ctx.fill();
    ctx.fillStyle = "#F68589"; ctx.beginPath(); ctx.arc(lx + lw - lh / 2, ly + lh / 2, 1.9 * u, 0, 7); ctx.fill();
    txt(ctx, "SnapShare", lx + lw - lh + 0.2 * u, ly + lh / 2, `700 ${3.2 * u}px Rubik`, "#fff", "right");
    txt(ctx, E.names, W / 2, H - 13 * u, `800 ${6 * u}px Rubik`, "#fff", "center", { shadow: ["rgba(0,0,0,.4)", 1.5 * u] });
    txt(ctx, E.hashtag + "  ·  " + E.date, W / 2, H - 6.8 * u, `500 ${2.8 * u}px Rubik`, "rgba(255,255,255,.85)");
  }
  ctx.restore();
};

// ---------- stickers -> PNG images (rendered once, used by DOM + export) ----------
export const makeStickerCanvas = (id: string): HTMLCanvasElement => {
  const c = document.createElement("canvas"), ctx = c.getContext("2d") as Ctx;
  const E = currentEvent;
  if (!id.startsWith("b-")) {
    c.width = c.height = 220; ctx.font = '170px "Noto Color Emoji","Apple Color Emoji","Segoe UI Emoji",sans-serif';
    ctx.textAlign = "center"; ctx.textBaseline = "middle"; ctx.fillText(id, 110, 122); return c;
  }
  if (id === "b-mazal") {
    c.width = 820; c.height = 300;
    const g = ctx.createLinearGradient(0, 60, 0, 240); g.addColorStop(0, "#FFF1C1"); g.addColorStop(0.5, "#E8C77E"); g.addColorStop(1, "#A9823F");
    txt(ctx, "מזל טוב!", 410, 160, '400 170px "Suez One"', g, "center", { stroke: ["#fff", 22] });
    ctx.shadowColor = "rgba(0,0,0,.25)"; ctx.shadowBlur = 12;
    star4(ctx, 70, 70, 34, "#E8C77E"); star4(ctx, 760, 230, 28, "#E8C77E"); star4(ctx, 740, 52, 18, "#fff"); star4(ctx, 96, 250, 16, "#fff");
  } else if (id === "b-std") {
    c.width = 720; c.height = 330;
    ctx.fillStyle = "#1E1813"; rr(ctx, 10, 10, 700, 310, 46); ctx.fill();
    ctx.strokeStyle = "#C9A45C"; ctx.lineWidth = 4; rr(ctx, 30, 30, 660, 270, 32); ctx.stroke();
    txt(ctx, "Save the date", 360, 130, '400 104px "Bellefair"', "#E8C77E", "center");
    txt(ctx, E.date, 360, 232, "600 54px Rubik", "#fff", "center", { ls: "8px" });
  } else if (id === "b-lechaim") {
    c.width = 620; c.height = 240;
    ctx.fillStyle = "#F68589"; rr(ctx, 10, 20, 600, 200, 100); ctx.fill();
    ctx.font = '700 118px Rubik'; txt(ctx, "לחיים!", 360, 124, "800 118px Rubik", "#fff", "center");
    ctx.font = '120px "Noto Color Emoji","Apple Color Emoji",sans-serif'; ctx.textAlign = "center"; ctx.textBaseline = "middle"; ctx.fillText("🥂", 120, 126);
  } else if (id === "b-love") {
    c.width = 760; c.height = 300;
    txt(ctx, "אוהבים אתכם", 380, 150, '700 190px "Amatic SC"', "#fff", "center", { shadow: ["rgba(0,0,0,.45)", 18, 4] });
    heart(ctx, 690, 70, 70, "#F68589", 0.25); heart(ctx, 60, 230, 44, "#DC3E4E", -0.3);
  } else if (id === "b-stamp") {
    c.width = c.height = 520;
    ctx.fillStyle = "rgba(251,247,239,.95)"; ctx.beginPath(); ctx.arc(260, 260, 248, 0, 7); ctx.fill();
    ctx.strokeStyle = "#A9823F"; ctx.lineWidth = 6; ctx.beginPath(); ctx.arc(260, 260, 226, 0, 7); ctx.stroke();
    ctx.lineWidth = 2; ctx.beginPath(); ctx.arc(260, 260, 212, 0, 7); ctx.stroke();
    txt(ctx, E.type, 260, 160, "600 44px Rubik", "#A9823F", "center", { ls: "6px" });
    const [n1, n2] = splitNames(E.names);
    const nf = (s: string) => `700 ${s.length > 9 ? Math.max(44, Math.round(84 * 9 / s.length)) : 84}px "Frank Ruhl Libre"`;
    if (n2) { txt(ctx, n1, 260, 236, nf(n1), "#2B2119"); txt(ctx, n2, 260, 316, nf(n2), "#2B2119"); }
    else txt(ctx, n1, 260, 276, nf(n1), "#2B2119");
    txt(ctx, E.date, 260, 388, "500 36px Rubik", "#A9823F", "center", { ls: "4px" });
  } else if (id === "b-hearts") {
    c.width = 520; c.height = 440;
    ([[260, 250, 300, "#F68589", 0], [120, 120, 130, "#DC3E4E", -0.35], [420, 110, 110, "#F2C3CE", 0.3], [440, 360, 90, "#DC3E4E", 0.2], [80, 370, 80, "#F2C3CE", -0.2]] as HeartSpec[])
      .forEach(([x, y, s, col, r]) => { ctx.shadowColor = "rgba(0,0,0,.2)"; ctx.shadowBlur = 10; heart(ctx, x, y, s, col, r); });
  } else if (id === "b-confetti") {
    c.width = c.height = 520; const r = rng(42), cols = ["#FF6A3D", "#2FB4FF", "#FFD23F", "#FF4FA3", "#7BD88F", "#E8C77E"];
    for (let i = 0; i < 120; i++) {
      const a = r() * Math.PI * 2, d = Math.sqrt(r()) * 240, x = 260 + Math.cos(a) * d, y = 260 + Math.sin(a) * d;
      ctx.save(); ctx.translate(x, y); ctx.rotate(r() * 6); ctx.fillStyle = cols[i % cols.length];
      if (i % 4 === 0) { ctx.beginPath(); ctx.arc(0, 0, 9, 0, 7); ctx.fill(); } else if (i % 4 === 1) { ctx.lineWidth = 6; ctx.strokeStyle = ctx.fillStyle; ctx.beginPath(); ctx.arc(0, 0, 14, 0, 2.2); ctx.stroke(); } else ctx.fillRect(-14, -5, 28, 10);
      ctx.restore();
    }
  } else if (id === "b-tag") {
    c.width = 640; c.height = 200;
    ctx.fillStyle = "#fff"; ctx.shadowColor = "rgba(0,0,0,.25)"; ctx.shadowBlur = 16; rr(ctx, 16, 20, 608, 160, 80); ctx.fill(); ctx.shadowBlur = 0;
    ctx.fillStyle = "#F68589"; ctx.beginPath(); ctx.arc(108, 100, 56, 0, 7); ctx.fill();
    ctx.strokeStyle = "#fff"; ctx.lineWidth = 8; ctx.beginPath(); ctx.arc(108, 104, 20, 0, 7); ctx.stroke(); ctx.fillStyle = "#fff"; ctx.fillRect(88, 70, 40, 10);
    txt(ctx, "#SnapShare", 390, 104, "800 76px Rubik", "#1E1813", "center");
  }
  return c;
};

// ---------- text objects ----------
export const textColors = (o: TextObj): TextColors => {
  const dark = (hex: string): boolean => { const n = parseInt(hex.slice(1), 16); return (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) < 150; };
  const on = dark(o.color) ? "#FFFFFF" : "#111111";
  if (o.style === "solid") return { fg: on, bg: o.color };
  if (o.style === "soft") return { fg: o.color, bg: "rgba(0,0,0,.5)" };
  if (o.style === "outline") return { fg: o.color, stroke: on };
  return { fg: o.color, shadow: true };
};
export const fontOf = (o: { font: string }): FontDef => FONTS.find((f) => f.id === o.font) || FONTS[0];

export const drawText = (ctx: Ctx, o: TextObj, W: number, H: number): void => {
  const f = fontOf(o), px = o.size * W, lines = (o.text || "").split("\n");
  const lh = px * 1.25, padX = px * 0.45, padY = px * 0.18;
  ctx.save(); ctx.translate(o.x * W, o.y * H); ctx.rotate(o.rot * Math.PI / 180);
  ctx.font = `${f.w} ${px}px ${f.css}`; ctx.direction = "rtl"; ctx.textBaseline = "middle";
  const widths = lines.map((l) => ctx.measureText(l).width), bw = Math.max(...widths, px * 0.3) + padX * 2, bh = lines.length * lh + padY * 2;
  const C = textColors(o);
  if (C.bg) { ctx.fillStyle = C.bg; rr(ctx, -bw / 2, -bh / 2, bw, bh, px * 0.35); ctx.fill(); }
  lines.forEach((l, i) => {
    const y = -bh / 2 + padY + lh * (i + 0.5);
    let x = 0; ctx.textAlign = "center";
    if (o.align === "right") { x = bw / 2 - padX; ctx.textAlign = "right"; } else if (o.align === "left") { x = -bw / 2 + padX; ctx.textAlign = "left"; }
    if (C.stroke) { ctx.lineJoin = "round"; ctx.lineWidth = px * 0.14; ctx.strokeStyle = C.stroke; ctx.strokeText(l, x, y); }
    if (C.shadow) { ctx.shadowColor = "rgba(0,0,0,.45)"; ctx.shadowBlur = px * 0.25; ctx.shadowOffsetY = px * 0.04; }
    ctx.fillStyle = C.fg; ctx.fillText(l, x, y); ctx.shadowColor = "transparent";
  });
  ctx.restore();
};

export const drawSticker = (ctx: Ctx, o: StickerObj, img: HTMLCanvasElement | undefined, W: number, H: number): void => {
  if (!img) return;
  const w = o.size * W, h = w * img.height / img.width;
  ctx.save(); ctx.translate(o.x * W, o.y * H); ctx.rotate(o.rot * Math.PI / 180); ctx.drawImage(img, -w / 2, -h / 2, w, h); ctx.restore();
};

// ---------- strokes ----------
export const drawStrokes = (ctx: Ctx, strokes: Stroke[], W: number, H: number, live?: Stroke | null): void => {
  ctx.clearRect(0, 0, W, H);
  const all = live ? strokes.concat([live]) : strokes;
  for (const s of all) {
    if (!s.pts.length) continue;
    ctx.save();
    const lw = s.size * W * (s.tool === "marker" ? 2.4 : 1);
    ctx.lineWidth = lw; ctx.lineCap = s.tool === "marker" ? "square" : "round"; ctx.lineJoin = "round";
    ctx.globalCompositeOperation = s.tool === "eraser" ? "destination-out" : "source-over";
    ctx.strokeStyle = s.tool === "eraser" ? "#000" : s.color;
    if (s.tool === "marker") ctx.globalAlpha = 0.42;
    if (s.tool === "brush") { ctx.shadowColor = s.color; ctx.shadowBlur = lw * 0.15; }
    const p = s.pts.map(([x, y]) => [x * W, y * H]);
    ctx.beginPath(); ctx.moveTo(p[0][0], p[0][1]);
    if (p.length === 1) ctx.lineTo(p[0][0] + 0.01, p[0][1]);
    for (let i = 1; i < p.length - 1; i++) { const mx = (p[i][0] + p[i + 1][0]) / 2, my = (p[i][1] + p[i + 1][1]) / 2; ctx.quadraticCurveTo(p[i][0], p[i][1], mx, my); }
    if (p.length > 1) ctx.lineTo(p[p.length - 1][0], p[p.length - 1][1]);
    ctx.stroke(); ctx.restore();
  }
};

// ---------- export: flatten everything at original resolution ----------

export const exportCanvas = (img: CanvasImageSource, Wo: number, Ho: number, S: EditorState, stickerImgs: Record<string, HTMLCanvasElement>): HTMLCanvasElement => {
  const d = outDims(Wo, Ho, S);
  const k = Math.min(1, MAX_EXPORT_DIMENSION / Math.max(d.w, d.h));
  const W = Math.round(d.w * k), H = Math.round(d.h * k);
  const c = document.createElement("canvas"); c.width = W; c.height = H; const ctx = c.getContext("2d") as Ctx;
  renderPhoto(ctx, img, Wo, Ho, S, {});
  const ink = document.createElement("canvas"); ink.width = W; ink.height = H; drawStrokes(ink.getContext("2d") as Ctx, S.strokes, W, H);
  ctx.drawImage(ink, 0, 0);
  for (const o of S.objs) { if (o.type === "text") drawText(ctx, o, W, H); else drawSticker(ctx, o, stickerImgs[o.sid], W, H); }
  return c;
};

