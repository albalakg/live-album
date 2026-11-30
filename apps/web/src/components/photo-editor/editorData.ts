/* SnapShare photo editor: static data (icons, tools, filters, fonts, colours, stickers, frames).
 * Ported from the approved mock (photo-editor-mock/js/data.js). */

export type EditorToolId =
  | "crop"
  | "rotate"
  | "filters"
  | "adjust"
  | "text"
  | "draw"
  | "stickers"
  | "frames";
export interface EditorToolDef {
  id: EditorToolId;
  name: string;
  icon: string;
  modal: boolean;
  key: string;
}
export interface FilterDef {
  id: string;
  name: string;
  f: string;
  tint?: [string, number, string];
}
export type AdjustId = "bright" | "contrast" | "sat" | "warmth" | "vignette";
export interface AdjustDef {
  id: AdjustId;
  name: string;
  icon: string;
  min: number;
  max: number;
}
export interface FontDef {
  id: string;
  name: string;
  css: string;
  w: number;
}
export type TextStyleId = "plain" | "solid" | "soft" | "outline";

/** Event details that frames and event stickers are drawn from. */
export interface EditorEventInfo {
  names: string;
  date: string;
  short: string;
  hashtag: string;
  type: string;
}

export const EDITOR_FONTS_URL =
  "https://fonts.googleapis.com/css2?family=Rubik:wght@400;500;600;700;800&family=Frank+Ruhl+Libre:wght@500;700&family=Amatic+SC:wght@700&family=Suez+One&family=Varela+Round&family=Karantina:wght@700&family=Secular+One&family=Bellefair&display=swap";

const P = (d: string): string => `<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
export const ICONS: Record<string, string> = {
  close: P('<path d="M6 6l12 12M18 6L6 18"/>'),
  undo: P('<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>'),
  redo: P('<path d="M15 14l5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/>'),
  eye: P('<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>'),
  more: P('<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>'),
  check: P('<path d="M5 12.5l4.5 4.5L19 7.5"/>'),
  crop: P('<path d="M6 2.5V17a1 1 0 0 0 1 1h14.5"/><path d="M2.5 6H17a1 1 0 0 1 1 1v14.5"/>'),
  rotate: P('<path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3 3.5v4.5h4.5"/>'),
  filters: P('<circle cx="9" cy="9" r="5.5"/><circle cx="15" cy="9" r="5.5"/><circle cx="12" cy="15" r="5.5"/>'),
  adjust: P('<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2.2"/><circle cx="8" cy="17" r="2.2"/>'),
  text: P('<path d="M5 6.5V5h14v1.5M12 5v14M9 19h6"/>'),
  draw: P('<path d="M14.5 4.5l5 5L9 20H4v-5z"/><path d="M12.5 6.5l5 5"/>'),
  sticker: P('<path d="M20.5 12.5V7a3.5 3.5 0 0 0-3.5-3.5H7A3.5 3.5 0 0 0 3.5 7v10A3.5 3.5 0 0 0 7 20.5h5.5z"/><path d="M12.5 20.5a8 8 0 0 0 8-8h-4.5a3.5 3.5 0 0 0-3.5 3.5z"/><circle cx="9" cy="10" r=".9"/><circle cx="15" cy="10" r=".9"/>'),
  frame: P('<rect x="3.5" y="3.5" width="17" height="17" rx="2"/><rect x="7" y="7" width="10" height="8" rx="1"/><path d="M9 18h6"/>'),
  flip: P('<path d="M12 3v18" stroke-dasharray="2 2.5"/><path d="M9 6.5L3.5 17H9zM15 6.5l5.5 10.5H15z"/>'),
  rot90: P('<rect x="4" y="9" width="11" height="11" rx="1.5"/><path d="M10 4.5h3.5a6 6 0 0 1 6 6V13"/><path d="M17 11l2.5 2.5L22 11"/>'),
  trash: P('<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>'),
  copy: P('<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>'),
  front: P('<rect x="4" y="4" width="11" height="11" rx="1.5"/><rect x="9" y="9" width="11" height="11" rx="1.5" fill="currentColor" fill-opacity=".25"/>'),
  edit: P('<path d="M4 20h4L19 9l-4-4L4 16z"/>'),
  alignC: P('<path d="M4 6h16M7 10h10M4 14h16M7 18h10"/>'),
  alignR: P('<path d="M4 6h16M10 10h10M4 14h16M10 18h10"/>'),
  alignL: P('<path d="M4 6h16M4 10h10M4 14h16M4 18h10"/>'),
  brush: P('<path d="M9.5 14.5c-2.5 0-3.5 2-3.5 3.5S4.5 20.5 3.5 20.5c3 1.5 7.5.5 7.5-3.5z"/><path d="M10.5 13.5L20 4"/>'),
  marker: P('<path d="M15 4l5 5-8.5 8.5H7v-4.5z"/><path d="M7 17.5L4.5 20H9"/>'),
  eraser: P('<path d="M8.5 20H20M4.3 14.7l9.4-9.4a1.6 1.6 0 0 1 2.3 0l3.7 3.7a1.6 1.6 0 0 1 0 2.3L12 19.5H8.6L4.3 15.2a.4.4 0 0 1 0-.5z"/><path d="M8.5 10.5l6 6"/>'),
  image: P('<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-8.5 8.5"/>'),
  reset: P('<path d="M4 12a8 8 0 1 0 2.3-5.7"/><path d="M4 4v4.5h4.5"/>'),
  download: P('<path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/>'),
  upload: P('<path d="M12 20V9M7 13.5l5-5 5 5M5 4h14"/>'),
  sun: P('<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6l1.4 1.4M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4L6 18M18 6l1.4-1.4"/>'),
  contrast: P('<circle cx="12" cy="12" r="8.5"/><path d="M12 3.5v17a8.5 8.5 0 0 0 0-17z" fill="currentColor"/>'),
  drop: P('<path d="M12 3.5s6.5 7 6.5 11a6.5 6.5 0 0 1-13 0c0-4 6.5-11 6.5-11z"/>'),
  temp: P('<path d="M10 14.5V5a2 2 0 0 1 4 0v9.5a4 4 0 1 1-4 0z"/><path d="M12 9v7"/>'),
  vignette: P('<rect x="3.5" y="4.5" width="17" height="15" rx="3"/><ellipse cx="12" cy="12" rx="5" ry="4"/>'),
  plus: P('<path d="M12 5v14M5 12h14"/>'),
  styleA: '<svg class="ic" viewBox="0 0 24 24"><rect x="2.5" y="3.5" width="19" height="17" rx="4" fill="none" stroke="currentColor" stroke-width="1.8"/><text x="12" y="16.5" text-anchor="middle" font-size="11" font-weight="800" fill="currentColor" font-family="Rubik">A</text></svg>',
  camera: P('<path d="M4 8h3l1.5-2.5h7L17 8h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>'),
  zoomReset: P('<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5l5 5M8 10.5h5"/>'),
  keyboard: P('<rect x="2.5" y="6" width="19" height="12" rx="2"/><path d="M6 10h1M9.5 10h1M13 10h1M16.5 10h1M7 14h10"/>')
};

export const TOOLS: EditorToolDef[] = [
  { id: "crop", name: "חיתוך", icon: "crop", modal: true, key: "c" },
  { id: "rotate", name: "סיבוב", icon: "rotate", modal: true, key: "r" },
  { id: "filters", name: "פילטרים", icon: "filters", modal: true, key: "f" },
  { id: "adjust", name: "התאמות", icon: "adjust", modal: true, key: "a" },
  { id: "text", name: "טקסט", icon: "text", modal: false, key: "t" },
  { id: "draw", name: "ציור", icon: "draw", modal: false, key: "d" },
  { id: "stickers", name: "מדבקות", icon: "sticker", modal: false, key: "s" },
  { id: "frames", name: "מסגרות", icon: "frame", modal: true, key: "m" }
];

// CSS-filter presets (+ optional colour tint drawn with a blend mode)
export const FILTERS: FilterDef[] = [
  { id: "none", name: "מקור", f: "" },
  { id: "wedding", name: "חתונה", f: "brightness(1.06) contrast(0.94) saturate(0.92) sepia(0.12)", tint: ["#ffd2a6", 0.22, "soft-light"] },
  { id: "gold", name: "זהב", f: "sepia(0.28) saturate(1.35) contrast(1.06)", tint: ["#ffae42", 0.26, "soft-light"] },
  { id: "pastel", name: "פסטל", f: "brightness(1.1) saturate(0.72) contrast(0.86)", tint: ["#ffc2d6", 0.28, "soft-light"] },
  { id: "vivid", name: "חי", f: "saturate(1.55) contrast(1.12)" },
  { id: "vintage", name: "וינטג׳", f: "sepia(0.45) contrast(0.88) brightness(1.05) saturate(0.85)", tint: ["#3a2a1a", 0.22, "screen"] },
  { id: "film", name: "פילם", f: "contrast(1.08) saturate(0.82) sepia(0.12)", tint: ["#23344f", 0.3, "screen"] },
  { id: "cool", name: "קריר", f: "saturate(1.05) hue-rotate(-8deg) brightness(1.03)", tint: ["#6fa8ff", 0.26, "soft-light"] },
  { id: "dusk", name: "ערב", f: "brightness(0.93) contrast(1.18) saturate(1.2)", tint: ["#8a5cff", 0.24, "soft-light"] },
  { id: "bw", name: "שחור-לבן", f: "grayscale(1) contrast(1.12)" },
  { id: "noir", name: "נואר", f: "grayscale(1) contrast(1.5) brightness(0.9)" }
];

export const ADJUST: AdjustDef[] = [
  { id: "bright", name: "בהירות", icon: "sun", min: -100, max: 100 },
  { id: "contrast", name: "ניגודיות", icon: "contrast", min: -100, max: 100 },
  { id: "sat", name: "רוויה", icon: "drop", min: -100, max: 100 },
  { id: "warmth", name: "חמימות", icon: "temp", min: -100, max: 100 },
  { id: "vignette", name: "וינייטה", icon: "vignette", min: 0, max: 100 }
];

export const FONTS: FontDef[] = [
  { id: "rubik", name: "מודרני", css: '"Rubik", sans-serif', w: 700 },
  { id: "frank", name: "קלאסי", css: '"Frank Ruhl Libre", serif', w: 700 },
  { id: "amatic", name: "כתב יד", css: '"Amatic SC", cursive', w: 700 },
  { id: "suez", name: "בולט", css: '"Suez One", serif', w: 400 },
  { id: "varela", name: "עגול", css: '"Varela Round", sans-serif', w: 400 },
  { id: "karantina", name: "פוסטר", css: '"Karantina", sans-serif', w: 700 },
  { id: "secular", name: "כותרת", css: '"Secular One", sans-serif', w: 400 },
  { id: "bellefair", name: "אלגנטי", css: '"Bellefair", serif', w: 400 }
];

export const COLORS: string[] = ["#FFFFFF", "#111111", "#E8C77E", "#F68589", "#DC3E4E", "#FF8A3D", "#FFD93D", "#7BD88F", "#4DB8FF", "#9C84C8", "#F2C3CE"];
export const TEXT_STYLES: TextStyleId[] = ["plain", "solid", "soft", "outline"];
export const TEXT_STYLE_NAMES: Record<TextStyleId, string> = { plain: "רגיל", solid: "רקע מלא", soft: "רקע שקוף", outline: "קו מתאר" };


export const EMOJI: string[] = ["❤️", "😍", "🥂", "🎉", "💍", "✨", "🎈", "🎂", "💐", "🌸", "🔥", "🥳", "😂", "🍾", "📸", "👑", "💃", "🕺", "🤍", "💫"];
export const BADGES: { id: string; name: string }[] = [
  { id: "b-mazal", name: "מזל טוב" },
  { id: "b-std", name: "Save the date" },
  { id: "b-lechaim", name: "לחיים" },
  { id: "b-love", name: "אוהבים" },
  { id: "b-stamp", name: "חותמת" },
  { id: "b-hearts", name: "לבבות" },
  { id: "b-confetti", name: "קונפטי" },
  { id: "b-tag", name: "SnapShare" }
];

export const FRAMES: { id: string; name: string }[] = [
  { id: "none", name: "ללא" },
  { id: "ivory", name: "שנהב" },
  { id: "polaroid", name: "פולרואיד" },
  { id: "night", name: "לילה וזהב" },
  { id: "pastel", name: "פסטל" },
  { id: "festive", name: "חגיגה" },
  { id: "story", name: "סטורי" }
];


ICONS.resize =
  '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M10 20H4v-6M20 4l-6.5 6.5M4 20l6.5-6.5"/></svg>';

export const ALL_TOOL_IDS: EditorToolId[] = TOOLS.map((t) => t.id);
