/* SnapShare photo editor engine: UI state, panels and gestures.
 * Ported from the approved mock (photo-editor-mock/js/app.js, rail variant B).
 * The Vue shell (PhotoEditorModal.vue) renders the static skeleton; this module
 * wires it up inside that root element and removes every listener on destroy(). */
import {
  ADJUST,
  BADGES,
  COLORS,
  EMOJI,
  FILTERS,
  FONTS,
  FRAMES,
  ICONS,
  TEXT_STYLES,
  TEXT_STYLE_NAMES,
  TOOLS,
  type AdjustDef,
  type AdjustId,
  type EditorEventInfo,
  type EditorToolDef,
  type EditorToolId,
  type TextStyleId,
} from "./editorData";
import {
  drawStrokes,
  exportCanvas,
  fontOf,
  gdims,
  makeStickerCanvas,
  renderPhoto,
  setEditorEvent,
  textColors,
  type EditorObj,
  type EditorState,
  type StickerObj,
  type Stroke,
  type TextObj,
} from "./editorRender";

export interface PhotoEditorOptions {
  file: File;
  event: EditorEventInfo;
  disabledTools?: EditorToolId[];
  onCancel: () => void;
  onConfirm: (file: File) => void;
}
export interface PhotoEditorHandle {
  destroy: () => void;
  /** Test/screenshot hooks (same names as the mock's window.ED). */
  api: Record<string, unknown>;
}

type El = HTMLElement;
interface Pt {
  x: number;
  y: number;
}
type TextAlign = TextObj["align"];
interface TextDefaults {
  font: string;
  color: string;
  style: TextStyleId;
  align: TextAlign;
}
type Gesture =
  | { type: "none" }
  | { type: "stroke" }
  | { type: "scale"; id: number; c: Pt; d0: number; a0: number; s0: number; r0: number }
  | { type: "drag"; id: number; sx: number; sy: number; ox: number; oy: number; moved: boolean; wasSel: boolean }
  | { type: "empty"; sx: number; sy: number; vx: number; vy: number; moved: boolean }
  | {
      type: "pinch";
      target: number | null;
      d0: number;
      a0: number;
      m0: Pt;
      z0: number;
      vx0: number;
      vy0: number;
      sr: DOMRect;
      s0: number;
      r0: number;
      ox: number;
      oy: number;
    };
interface TickOpts {
  min: number;
  max: number;
  step: number;
  val: number;
  ppu: number;
  minor: number;
  major: number;
  def?: number;
  fillFrom?: number;
  snap?: boolean;
  fmt?: (v: number) => string;
  onInput: (v: number) => void;
  onChange?: (v: number) => void;
}

const clamp = (v: number, a: number, b: number): number => Math.max(a, Math.min(b, v));
const tgt = (e: Event): Element => (e.target instanceof Element ? e.target : document.body);

export function createPhotoEditor(app: El, opts: PhotoEditorOptions): PhotoEditorHandle {
  const $ = <T extends Element = El>(s: string, el: ParentNode = app): T => el.querySelector(s) as T;
  const disabled = new Set<EditorToolId>(opts.disabledTools || []);
  const tools: EditorToolDef[] = TOOLS.filter((t) => !disabled.has(t.id));
  const toolDef = (id: string | null): EditorToolDef | undefined => TOOLS.find((t) => t.id === id);

  // ---------- listener bookkeeping (so the editor can be opened and closed many times) ----------
  const offs: (() => void)[] = [];
  function on<K extends string>(target: EventTarget, type: K, fn: (e: never) => void, o?: AddEventListenerOptions | boolean): void {
    const h = fn as unknown as EventListener;
    target.addEventListener(type, h, o);
    offs.push(() => target.removeEventListener(type, h, o));
  }
  const observers: ResizeObserver[] = [];
  const timers: number[] = [];
  const blobUrls: string[] = [];

  const stage = $("#pe-stage"), photo = $("#pe-photo"), cv = $<HTMLCanvasElement>("#pe-cv"), ink = $<HTMLCanvasElement>("#pe-ink"), objsEl = $("#pe-objs");
  const cropUI = $("#pe-cropUI"), cropRect = $("#pe-cropRect"), tpBody = $("#pe-tpBody"), tpTitle = $("#pe-tpTitle"), tpOk = $("#pe-tpOk"), tpCancel = $("#pe-tpCancel");
  const btnUndo = $<HTMLButtonElement>("#pe-btnUndo"), btnRedo = $<HTMLButtonElement>("#pe-btnRedo"), trash = $("#pe-trash"), objbar = $("#pe-objbar"), zoomChip = $("#pe-zoomChip"), toastEl = $("#pe-toast");
  const sideSize = $("#pe-sideSize"), rail = $("#pe-rail"), guideV = $("#pe-guideV"), guideH = $("#pe-guideH");
  const isDesk = (): boolean => matchMedia("(min-width: 900px) and (min-height: 560px)").matches;

  // static icons (RTL: undo points right)
  $("#pe-btnClose").innerHTML = ICONS.close; btnUndo.innerHTML = ICONS.redo; btnRedo.innerHTML = ICONS.undo;
  $("#pe-btnCompare").innerHTML = ICONS.eye; $("#pe-btnMore").innerHTML = ICONS.more; trash.innerHTML = ICONS.trash;
  zoomChip.innerHTML = ICONS.zoomReset + "<span></span>";
  // Rail variant B: one horizontally scrolling row of big tiles (tools the event owner turned off are left out).
  app.dataset.rail = "b";
  rail.innerHTML = tools.map((t) => `<button type="button" data-tool="${t.id}" title="${t.name} (${t.key.toUpperCase()})">${ICONS[t.icon]}<span>${t.name}</span><em class="kbd">${t.key}</em></button>`).join("");
  function updRailFade(): void { const max = rail.scrollWidth - rail.clientWidth, x = Math.abs(rail.scrollLeft); rail.classList.toggle("at-end", max <= 2 || x >= max - 2); rail.classList.toggle("at-start", x <= 2); }
  on(rail, "scroll", updRailFade, { passive: true });

  // ---------------- state ----------------
  const DEF = (): EditorState => ({ rot: 0, flip: false, straight: 0, crop: { x: 0, y: 0, w: 1, h: 1 }, ratio: "free", filter: "none", intensity: 100,
    adj: { bright: 0, contrast: 0, sat: 0, warmth: 0, vignette: 0 }, frame: "none", strokes: [], objs: [] });
  let S: EditorState = DEF();
  let img: CanvasImageSource | null = null, Wo = 1, Ho = 1;
  let prev: HTMLCanvasElement = document.createElement("canvas"), thumbSrc: HTMLCanvasElement = document.createElement("canvas");
  let hist: string[] = [], hi = -1, tool: EditorToolId | null = null, session: string | null = null, sel: number | null = null, editing: number | null = null, nextId = 1;
  let view = { z: 1, x: 0, y: 0 }, box = { w: 0, h: 0, left: 0, top: 0 };
  const stickerImgs: Record<string, HTMLCanvasElement> = {}, stickerURLs: Record<string, string> = {};
  const drawOpt: { tool: Stroke["tool"]; color: string; size: number } = { tool: "brush", color: "#FFFFFF", size: 0.012 };
  const textDef: TextDefaults = { font: "rubik", color: "#FFFFFF", style: "plain", align: "center" };
  let adjActive: AdjustId = "bright", stkTab: "event" | "emoji" = "event", liveStroke: Stroke | null = null;
  let destroyed = false;

  const snap = (): string => JSON.stringify(S);
  const getObj = (id: number | null): EditorObj | undefined => (id == null ? undefined : S.objs.find((o) => o.id === id));
  const selObj = (): EditorObj | undefined => getObj(sel);
  const selText = (): TextObj | null => { const o = selObj(); return o && o.type === "text" ? o : null; };
  const objEl = (id: number): El | null => objsEl.querySelector(`.obj[data-id="${id}"]`);
  const cropMode = (): boolean => tool === "crop" || tool === "rotate";

  function commit(): void {
    const s = snap(); if (hist[hi] === s) return;
    hist = hist.slice(0, hi + 1); hist.push(s); if (hist.length > 80) hist.shift(); hi = hist.length - 1; updHist();
  }
  function restore(s: string): void { S = JSON.parse(s); sel = null; editing = null; nextId = Math.max(nextId, ...S.objs.map((o) => o.id + 1), 1); rebuildObjs(); layout(); if (tool) buildPanel(); }
  function undo(): void { if (session) return; if (editing != null) stopEdit(); if (hi > 0) { hi--; restore(hist[hi]); updHist(); toast("בוטל"); } }
  function redo(): void { if (session) return; if (hi < hist.length - 1) { hi++; restore(hist[hi]); updHist(); } }
  function updHist(): void { btnUndo.disabled = !!session || hi <= 0; btnRedo.disabled = !!session || hi >= hist.length - 1; }

  let toastT = 0;
  function toast(msg: string, ms = 1600): void { toastEl.textContent = msg; toastEl.hidden = false; clearTimeout(toastT); toastT = window.setTimeout(() => (toastEl.hidden = true), ms); }

  // ---------------- image ----------------
  async function decode(file: File): Promise<{ src: CanvasImageSource; w: number; h: number; url: string }> {
    const url = URL.createObjectURL(file); blobUrls.push(url);
    if (typeof createImageBitmap === "function") {
      try {
        const bmp = await createImageBitmap(file); // default imageOrientation is "from-image" (EXIF applied)
        return { src: bmp, w: bmp.width, h: bmp.height, url };
      } catch (e) { /* fall back to <img> (it applies EXIF orientation too) */ }
    }
    const im = await new Promise<HTMLImageElement>((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = url; });
    return { src: im, w: im.naturalWidth, h: im.naturalHeight, url };
  }
  async function loadImage(file: File, keepEdits?: boolean): Promise<void> {
    const d = await decode(file);
    if (destroyed) return;
    img = d.src; Wo = d.w; Ho = d.h;
    const mk = (maxSide: number): HTMLCanvasElement => { const k = Math.min(1, maxSide / Math.max(Wo, Ho)); const c = document.createElement("canvas"); c.width = Math.round(Wo * k); c.height = Math.round(Ho * k); (c.getContext("2d") as CanvasRenderingContext2D).drawImage(d.src, 0, 0, c.width, c.height); return c; };
    prev = mk(1800); thumbSrc = mk(260);
    $<HTMLImageElement>("#pe-orig").src = d.url;
    const keep = keepEdits ? S : null; S = DEF();
    if (keep) { S.filter = keep.filter; S.intensity = keep.intensity; S.adj = keep.adj; S.frame = keep.frame; S.objs = keep.objs; S.strokes = keep.strokes; }
    rebuildObjs(); layout(); commit(); if (tool) buildPanel();
  }

  // ---------------- layout & render ----------------
  function layout(): void {
    const sw = stage.clientWidth, sh = stage.clientHeight; if (!sw || !sh || !img) return;
    const { Gw, Gh } = gdims(Wo, Ho, S);
    const crop = cropMode(), ar = crop ? Gw / Gh : (S.crop.w * Gw) / (S.crop.h * Gh);
    const desk = isDesk(), land = innerWidth > innerHeight, padX = crop ? 30 : desk ? 40 : land ? 12 : 0, padY = crop ? 30 : desk ? 32 : 8;
    let w = sw - 2 * padX, h = sh - 2 * padY; if (w / h > ar) w = h * ar; else h = w / ar;
    box = { w, h, left: (sw - w) / 2, top: (sh - h) / 2 };
    photo.style.width = w + "px"; photo.style.height = h + "px";
    const dpr = Math.min(window.devicePixelRatio || 1, 2.5);
    [cv, ink].forEach((c) => { c.width = Math.round(w * dpr); c.height = Math.round(h * dpr); });
    clampView(); applyView(); render(); renderInk(); layoutObjs(); layoutCrop(); updObjbar();
  }
  function applyView(): void {
    photo.style.transform = `translate(${box.left + view.x}px, ${box.top + view.y}px) scale(${view.z})`;
    zoomChip.hidden = view.z <= 1.01; $("span", zoomChip).textContent = Math.round(view.z * 100) + "%";
  }
  function clampView(): void {
    if (view.z <= 1.001) { view = { z: 1, x: 0, y: 0 }; return; }
    view.x = clamp(view.x, box.w * (1 - view.z) - 40, 40); view.y = clamp(view.y, box.h * (1 - view.z) - 40, 40);
  }
  function resetView(): void { view = { z: 1, x: 0, y: 0 }; applyView(); }
  let rq = 0;
  function requestRender(): void { if (rq) return; rq = requestAnimationFrame(() => { rq = 0; render(); }); }
  function render(): void { if (!img) return; renderPhoto(cv.getContext("2d") as CanvasRenderingContext2D, prev, Wo, Ho, S, { useCrop: !cropMode(), frame: !cropMode() }); }
  function renderInk(): void { drawStrokes(ink.getContext("2d") as CanvasRenderingContext2D, S.strokes, ink.width, ink.height, liveStroke); }

  // ---------------- objects (text + stickers) ----------------
  function makeObjEl(o: EditorObj): El {
    const el = document.createElement("div"); el.className = "obj obj-" + o.type; el.dataset.id = String(o.id);
    if (o.type === "text") { const t = document.createElement("div"); t.className = "t"; t.textContent = o.text; t.dir = "auto"; el.appendChild(t); }
    else { const im = new Image(); im.src = stickerURLs[o.sid] || ""; im.alt = ""; el.appendChild(im); }
    el.insertAdjacentHTML("beforeend", `<span class="selbox"></span><span class="hd del" data-act="del" title="מחיקה"><i>${ICONS.close}</i></span><span class="hd sc" data-act="sc" title="גודל וסיבוב"><i>${ICONS.resize}</i></span>`);
    return el;
  }
  function styleObj(o: EditorObj, el: El | null = objEl(o.id)): void {
    if (!el) return;
    el.style.left = o.x * box.w + "px"; el.style.top = o.y * box.h + "px";
    el.style.transform = `translate(-50%,-50%) rotate(${o.rot}deg)`;
    el.classList.toggle("sel", o.id === sel); el.classList.toggle("editing", o.id === editing);
    const first = el.firstChild as El;
    if (o.type === "text") {
      const f = fontOf(o), C = textColors(o);
      Object.assign(first.style, { fontFamily: f.css, fontWeight: String(f.w), fontSize: o.size * box.w + "px", textAlign: o.align, color: C.fg, background: C.bg || "transparent" });
      first.classList.toggle("shadow", !!C.shadow); first.classList.toggle("outline", !!C.stroke); first.style.setProperty("--stroke", C.stroke || "transparent");
    } else first.style.width = o.size * box.w + "px";
  }
  function rebuildObjs(): void { objsEl.innerHTML = ""; S.objs.forEach((o) => objsEl.appendChild(makeObjEl(o))); layoutObjs(); }
  function layoutObjs(): void { S.objs.forEach((o) => styleObj(o)); }
  function select(id: number | null): void {
    if (sel === id) return; const prevSel = sel; sel = id;
    [prevSel, id].forEach((k) => { const o = getObj(k); if (o) styleObj(o); });
    updObjbar(); if (isDesk() && !tool && id != null) buildPanel(); if (tool === "text") buildPanel();
  }
  function deselect(): void { if (editing != null) stopEdit(); select(null); if (isDesk() && !tool) buildPanel(); }
  function deleteObj(id: number, silent?: boolean): void {
    const i = S.objs.findIndex((o) => o.id === id); if (i < 0) return;
    if (editing === id) editing = null;
    S.objs.splice(i, 1); objEl(id)?.remove(); if (sel === id) sel = null; updObjbar(); if (!silent) { commit(); toast("נמחק · אפשר לבטל"); }
    if (tool === "text" && !silent) buildPanel(); if (isDesk() && !tool) buildPanel();
  }
  function addObj<T extends EditorObj>(o: T): T { o.id = nextId++; S.objs.push(o); objsEl.appendChild(makeObjEl(o)); styleObj(o); select(o.id); return o; }
  function duplicate(id: number): void { const o = getObj(id); if (!o) return; const c: EditorObj = JSON.parse(JSON.stringify(o)); c.x = clamp(o.x + 0.05, 0.05, 0.95); c.y = clamp(o.y + 0.05, 0.05, 0.95); addObj(c); commit(); }
  function toFront(id: number): void { const i = S.objs.findIndex((o) => o.id === id); if (i < 0) return; S.objs.push(S.objs.splice(i, 1)[0]); const el = objEl(id); if (el) objsEl.appendChild(el); commit(); toast("הועבר לחזית"); }

  function addSticker(sid: string): StickerObj {
    const badge = sid.startsWith("b-");
    const n = S.objs.length % 5, o = addObj<StickerObj>({ id: 0, type: "sticker", sid, x: 0.5 + (n - 2) * 0.03, y: 0.45 + (n - 2) * 0.03, size: badge ? 0.5 : 0.22, rot: badge ? -4 : 0 });
    commit(); return o;
  }
  function addText(text?: string): TextObj {
    const o = addObj<TextObj>({ id: 0, type: "text", text: text || "", x: 0.5, y: 0.4, size: 0.085, rot: 0, ...textDef });
    if (!text) startEdit(o.id); else commit();
    return o;
  }
  function startEdit(id: number | null): void {
    const o = getObj(id); if (!o || o.type !== "text") return;
    if (editing != null && editing !== o.id) stopEdit();
    editing = o.id; sel = o.id; const el = objEl(o.id); if (!el) return; const t = el.firstChild as El;
    t.setAttribute("contenteditable", "plaintext-only"); if (t.contentEditable !== "plaintext-only") t.setAttribute("contenteditable", "true");
    t.oninput = () => { o.text = t.innerText.replace(/\n$/, ""); };
    styleObj(o); layoutObjs();
    if (tool !== "text") openTool("text");
    t.focus({ preventScroll: true });
    const r = document.createRange(); r.selectNodeContents(t); const s = getSelection(); if (s) { s.removeAllRanges(); s.addRange(r); }
    sideSize.hidden = false; updSideSize(); updObjbar();
  }
  function stopEdit(): void {
    const id = editing; if (id == null) return; editing = null;
    const o = getObj(id), el = objEl(id); sideSize.hidden = true;
    if (!o || o.type !== "text") return;
    if (el) { const t = el.firstChild as El; o.text = t.innerText.replace(/\n$/, ""); t.removeAttribute("contenteditable"); t.oninput = null; t.blur(); }
    getSelection()?.removeAllRanges();
    if (!o.text.trim()) { deleteObj(id, true); } else { styleObj(o); commit(); }
    updObjbar();
  }

  const drag = { active: false };
  function updObjbar(): void {
    const o = selObj(); const show = !!o && editing == null && !tool && !isDesk() && !drag.active;
    objbar.hidden = !show; if (!show || !o) return;
    objbar.innerHTML = (o.type === "text" ? `<button type="button" data-ob="edit">${ICONS.edit}עריכה</button>` : "") +
      `<button type="button" data-ob="dup">${ICONS.copy}שכפול</button><button type="button" data-ob="front">${ICONS.front}לחזית</button><button type="button" data-ob="del" class="danger">${ICONS.trash}מחיקה</button>`;
  }
  on(objbar, "click", (e: MouseEvent) => {
    const b = tgt(e).closest<El>("[data-ob]"); if (!b || sel == null) return; const a = b.dataset.ob;
    if (a === "edit") startEdit(sel); else if (a === "dup") duplicate(sel); else if (a === "front") toFront(sel); else if (a === "del") deleteObj(sel);
  });

  // side size slider (text)
  function updSideSize(): void { const o = selObj(); if (!o) return; const f = clamp((o.size - 0.03) / 0.2, 0, 1); $(".ss-knob", sideSize).style.top = (1 - f) * 100 + "%"; }
  on(sideSize, "pointerdown", (e: PointerEvent) => {
    e.preventDefault(); e.stopPropagation(); sideSize.setPointerCapture(e.pointerId);
    const tr = $(".ss-track", sideSize).getBoundingClientRect();
    const mv = (ev: PointerEvent): void => { const o = selObj(); if (!o) return; const f = clamp(1 - (ev.clientY - tr.top) / tr.height, 0, 1); o.size = 0.03 + f * 0.2; styleObj(o); updSideSize(); };
    mv(e); const up = (): void => { sideSize.removeEventListener("pointermove", mv); sideSize.removeEventListener("pointerup", up); };
    sideSize.addEventListener("pointermove", mv); sideSize.addEventListener("pointerup", up);
  });

  // ---------------- gestures on the stage ----------------
  const ptrs = new Map<number, Pt>(); let g: Gesture | null = null; let lastTap = { t: 0, x: 0, y: 0 };
  const dist = (a: Pt, b: Pt): number => Math.hypot(a.x - b.x, a.y - b.y), ang = (a: Pt, b: Pt): number => Math.atan2(b.y - a.y, b.x - a.x), mid = (a: Pt, b: Pt): Pt => ({ x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 });
  const ptList = (): Pt[] => { const l: Pt[] = []; ptrs.forEach((p) => l.push(p)); return l; };
  function photoNorm(cx: number, cy: number): [number, number] { const r = cv.getBoundingClientRect(); return [(cx - r.left) / r.width, (cy - r.top) / r.height]; }
  function objCenter(el: Element): Pt { const r = el.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; }

  on(stage, "pointerdown", (e: PointerEvent) => {
    if (e.button > 0) return;
    const t = tgt(e);
    if (t.closest(".objbar,.zoom-chip,.side-size,.crop-rect,.toast")) return;
    if (t.closest(".t[contenteditable]")) return; // caret placement while editing
    ptrs.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (ptrs.size === 2) { startPinch(); return; }
    if (ptrs.size > 2 || cropMode()) return;
    e.preventDefault();
    if (tool === "draw") { const [x, y] = photoNorm(e.clientX, e.clientY); liveStroke = { tool: drawOpt.tool, color: drawOpt.color, size: drawOpt.size, pts: [[x, y]] }; g = { type: "stroke" }; renderInk(); return; }
    const oel = t.closest<El>(".obj");
    if (oel) {
      const id = Number(oel.dataset.id), o = getObj(id), act = t.closest<El>("[data-act]")?.dataset.act;
      if (!o) return;
      if (act === "del") { ptrs.delete(e.pointerId); deleteObj(id); return; }
      if (editing != null && editing !== id) stopEdit();
      const wasSel = sel === id; select(id);
      if (act === "sc") { const c = objCenter(oel); g = { type: "scale", id, c, d0: Math.hypot(e.clientX - c.x, e.clientY - c.y), a0: Math.atan2(e.clientY - c.y, e.clientX - c.x), s0: o.size, r0: o.rot }; return; }
      g = { type: "drag", id, sx: e.clientX, sy: e.clientY, ox: o.x, oy: o.y, moved: false, wasSel }; return;
    }
    if (editing != null) { stopEdit(); if (tool === "text" && !isDesk()) closeTool(true); g = { type: "none" }; return; }
    g = { type: "empty", sx: e.clientX, sy: e.clientY, vx: view.x, vy: view.y, moved: false };
  });
  // Stop the browser's own gesture recogniser (fling / double-tap zoom / synthetic click) for drags that start on the photo.
  on(stage, "touchstart", (e: TouchEvent) => { if (!tgt(e).closest(".objbar,.zoom-chip,.toast,.t[contenteditable]")) e.preventDefault(); }, { passive: false });
  const snapAngle = (r: number): number => { const m = ((r % 360) + 360) % 360; for (const t of [0, 90, 180, 270, 360]) if (Math.abs(m - t) < 4) return r - m + t; return r; };
  on(window, "pointermove", (e: PointerEvent) => {
    if (!ptrs.has(e.pointerId)) return; ptrs.set(e.pointerId, { x: e.clientX, y: e.clientY }); if (!g) return;
    if (g.type === "pinch") { updPinch(); return; }
    if (g.type === "stroke") { if (!liveStroke) return; const [x, y] = photoNorm(e.clientX, e.clientY), p = liveStroke.pts, l = p[p.length - 1]; if (Math.hypot(x - l[0], y - l[1]) > 0.002) { p.push([x, y]); renderInk(); } return; }
    if (g.type === "drag") {
      const dx = e.clientX - g.sx, dy = e.clientY - g.sy;
      const o = getObj(g.id); if (!o) return;
      if (!g.moved && Math.hypot(dx, dy) < 5) return;
      if (!g.moved) { g.moved = true; drag.active = true; trash.hidden = false; objbar.hidden = true; objEl(g.id)?.classList.add("dragging"); if (editing === g.id) stopEdit(); }
      let nx = g.ox + dx / (box.w * view.z), ny = g.oy + dy / (box.h * view.z);
      const snapX = Math.abs(nx - 0.5) < 0.015, snapY = Math.abs(ny - 0.5) < 0.015;
      if (snapX) nx = 0.5;
      if (snapY) ny = 0.5;
      guideV.classList.toggle("on", snapX); guideH.classList.toggle("on", snapY);
      if (snapX) guideV.style.left = box.left + view.x + box.w * view.z / 2 + "px";
      if (snapY) guideH.style.top = box.top + view.y + box.h * view.z / 2 + "px";
      o.x = clamp(nx, -0.2, 1.2); o.y = clamp(ny, -0.2, 1.2); styleObj(o);
      const tr = trash.getBoundingClientRect(), hot = Math.hypot(e.clientX - (tr.left + tr.width / 2), e.clientY - (tr.top + tr.height / 2)) < 52;
      trash.classList.toggle("hot", hot); const el = objEl(g.id); if (el) el.style.opacity = hot ? "0.45" : "";
      return;
    }
    if (g.type === "scale") {
      const o = getObj(g.id); if (!o) return; const d = Math.hypot(e.clientX - g.c.x, e.clientY - g.c.y), a = Math.atan2(e.clientY - g.c.y, e.clientX - g.c.x);
      o.size = clamp(g.s0 * d / Math.max(g.d0, 1), 0.02, 2.5); o.rot = snapAngle(g.r0 + (a - g.a0) * 180 / Math.PI); styleObj(o); return;
    }
    if (g.type === "empty") {
      const dx = e.clientX - g.sx, dy = e.clientY - g.sy;
      if (Math.hypot(dx, dy) > 6) g.moved = true;
      if (view.z > 1) { view.x = g.vx + dx; view.y = g.vy + dy; clampView(); applyView(); }
    }
  });
  function endPointer(e: PointerEvent): void {
    if (!ptrs.has(e.pointerId)) return; ptrs.delete(e.pointerId);
    if (!g) return;
    if (g.type === "pinch") { if (ptrs.size === 0) { if (g.target != null) commit(); g = null; } return; }
    if (g.type === "stroke") { if (liveStroke) { S.strokes.push(liveStroke); liveStroke = null; renderInk(); commit(); } g = null; return; }
    if (g.type === "drag") {
      const el = objEl(g.id);
      if (g.moved) {
        drag.active = false; trash.hidden = true; el?.classList.remove("dragging"); if (el) el.style.opacity = "";
        guideV.classList.remove("on"); guideH.classList.remove("on");
        if (trash.classList.contains("hot")) { trash.classList.remove("hot"); deleteObj(g.id); } else commit();
      } else if (g.wasSel && getObj(g.id)?.type === "text") startEdit(g.id);
      updObjbar(); g = null; return;
    }
    if (g.type === "scale") { commit(); g = null; return; }
    if (g.type === "empty") {
      if (!g.moved) {
        const now = Date.now();
        if (now - lastTap.t < 320 && Math.hypot(e.clientX - lastTap.x, e.clientY - lastTap.y) < 30) { if (view.z > 1) { resetView(); toast("זום אופס"); } else zoomAt(e.clientX, e.clientY, 2.2); lastTap.t = 0; }
        else { lastTap = { t: now, x: e.clientX, y: e.clientY }; if (sel != null) deselect(); }
      }
      g = null; return;
    }
    g = null;
  }
  on(window, "pointerup", endPointer); on(window, "pointercancel", endPointer);

  function startPinch(): void {
    const [a, b] = ptList();
    if (g && g.type === "stroke") { liveStroke = null; renderInk(); }
    if (g && g.type === "drag") { drag.active = false; trash.hidden = true; trash.classList.remove("hot"); const el = objEl(g.id); if (el) { el.style.opacity = ""; el.classList.remove("dragging"); } }
    const target = !cropMode() && tool !== "draw" ? selObj() : undefined;
    const sr = stage.getBoundingClientRect();
    g = { type: "pinch", target: target ? target.id : null, d0: dist(a, b), a0: ang(a, b), m0: mid(a, b), z0: view.z, vx0: view.x, vy0: view.y, sr,
      s0: target ? target.size : 0, r0: target ? target.rot : 0, ox: target ? target.x : 0, oy: target ? target.y : 0 };
  }
  function updPinch(): void {
    const [a, b] = ptList(); if (!b || !g || g.type !== "pinch") return;
    const d = dist(a, b), m = mid(a, b);
    if (g.target != null) {
      const o = getObj(g.target); if (!o) return;
      o.size = clamp(g.s0 * d / g.d0, 0.02, 2.5); o.rot = snapAngle(g.r0 + (ang(a, b) - g.a0) * 180 / Math.PI);
      o.x = g.ox + (m.x - g.m0.x) / (box.w * view.z); o.y = g.oy + (m.y - g.m0.y) / (box.h * view.z); styleObj(o); if (editing != null) updSideSize(); return;
    }
    if (cropMode()) return;
    const z = clamp(g.z0 * d / g.d0, 1, 6);
    const lx = (g.m0.x - g.sr.left - box.left - g.vx0) / g.z0, ly = (g.m0.y - g.sr.top - box.top - g.vy0) / g.z0;
    view = { z, x: m.x - g.sr.left - box.left - lx * z, y: m.y - g.sr.top - box.top - ly * z }; clampView(); applyView();
  }
  function zoomAt(cx: number, cy: number, z: number): void {
    const sr = stage.getBoundingClientRect(); const lx = (cx - sr.left - box.left - view.x) / view.z, ly = (cy - sr.top - box.top - view.y) / view.z;
    view = { z, x: cx - sr.left - box.left - lx * z, y: cy - sr.top - box.top - ly * z }; clampView(); applyView();
  }
  on(zoomChip, "click", () => resetView());
  let wheelT = 0;
  on(stage, "wheel", (e: WheelEvent) => {
    e.preventDefault(); if (cropMode()) return;
    const o = selObj();
    if (o && !e.ctrlKey) { o.size = clamp(o.size * Math.exp(-e.deltaY * 0.0015), 0.02, 2.5); styleObj(o); clearTimeout(wheelT); wheelT = window.setTimeout(commit, 300); return; }
    zoomAt(e.clientX, e.clientY, clamp(view.z * Math.exp(-e.deltaY * 0.0018), 1, 6));
  }, { passive: false });

  // ---------------- crop ----------------
  function layoutCrop(): void {
    cropUI.hidden = !cropMode(); if (!cropMode()) return;
    const c = S.crop; Object.assign(cropRect.style, { left: c.x * 100 + "%", top: c.y * 100 + "%", width: c.w * 100 + "%", height: c.h * 100 + "%" });
    cropRect.classList.toggle("locked", S.ratio !== "free");
  }
  function ratioValue(r: string): number | null { const { Gw, Gh } = gdims(Wo, Ho, S); if (r === "free") return null; if (r === "orig") return Gw / Gh; const [a, b] = r.split(":").map(Number); return a / b; }
  function fitRatio(r: string): void {
    const R0 = ratioValue(r); const { Gw, Gh } = gdims(Wo, Ho, S);
    if (!R0) { S.crop = { x: 0, y: 0, w: 1, h: 1 }; return; }
    let w = 1, h = (Gw / R0) / Gh; if (h > 1) { h = 1; w = (Gh * R0) / Gw; }
    S.crop = { x: (1 - w) / 2, y: (1 - h) / 2, w, h };
  }
  on(cropRect, "pointerdown", (e: PointerEvent) => {
    e.preventDefault(); e.stopPropagation();
    const hnd = tgt(e).closest<El>(".h")?.dataset.h || "move", r = photo.getBoundingClientRect(), c0 = { ...S.crop };
    const { Gw, Gh } = gdims(Wo, Ho, S), RR = ratioValue(S.ratio), MIN = 0.1;
    const mv = (ev: PointerEvent): void => {
      const px = clamp((ev.clientX - r.left) / r.width, 0, 1), py = clamp((ev.clientY - r.top) / r.height, 0, 1);
      let c = { ...c0 };
      if (hnd === "move") { c.x = clamp(c0.x + (ev.clientX - e.clientX) / r.width, 0, 1 - c0.w); c.y = clamp(c0.y + (ev.clientY - e.clientY) / r.height, 0, 1 - c0.h); }
      else if (hnd.length === 2) {
        const ax = hnd.includes("w") ? c0.x + c0.w : c0.x, ay = hnd.includes("n") ? c0.y + c0.h : c0.y, sx = hnd.includes("w") ? -1 : 1, sy = hnd.includes("n") ? -1 : 1;
        let w = Math.max(MIN, (px - ax) * sx), h = Math.max(MIN, (py - ay) * sy);
        const maxW = sx > 0 ? 1 - ax : ax, maxH = sy > 0 ? 1 - ay : ay;
        if (RR) { let wp = w * Gw, hp = h * Gh; if (wp / hp > RR) hp = wp / RR; else wp = hp * RR; w = wp / Gw; h = hp / Gh;
          const k = Math.min(1, maxW / w, maxH / h); w *= k; h *= k; }
        else { w = Math.min(w, maxW); h = Math.min(h, maxH); }
        c = { x: sx > 0 ? ax : ax - w, y: sy > 0 ? ay : ay - h, w, h };
      } else {
        if (hnd === "n") { const b = c0.y + c0.h; c.y = clamp(py, 0, b - MIN); c.h = b - c.y; }
        if (hnd === "s") { c.h = clamp(py - c0.y, MIN, 1 - c0.y); }
        if (hnd === "w") { const rt = c0.x + c0.w; c.x = clamp(px, 0, rt - MIN); c.w = rt - c.x; }
        if (hnd === "e") { c.w = clamp(px - c0.x, MIN, 1 - c0.x); }
      }
      S.crop = c; layoutCrop();
    };
    const pid = e.pointerId, mvp = (ev: PointerEvent): void => { if (ev.pointerId === pid) mv(ev); };
    const up = (ev: PointerEvent): void => { if (ev.pointerId !== pid) return; window.removeEventListener("pointermove", mvp); window.removeEventListener("pointerup", up); window.removeEventListener("pointercancel", up); };
    window.addEventListener("pointermove", mvp); window.addEventListener("pointerup", up); window.addEventListener("pointercancel", up);
  });
  function rotate90(): void { S.rot = (S.rot + 270) % 360; fitRatio(S.ratio); layout(); }
  function flipH(): void { S.flip = !S.flip; S.crop.x = 1 - S.crop.x - S.crop.w; layout(); }

  // ---------------- tick slider ----------------
  function tick(o: TickOpts): El {
    const el = document.createElement("div"); el.className = "tick"; el.tabIndex = 0; el.setAttribute("role", "slider");
    el.setAttribute("aria-valuemin", String(o.min)); el.setAttribute("aria-valuemax", String(o.max));
    el.innerHTML = `<div class="tv"></div><div class="tw"><div class="ruler"></div><div class="fill"></div><div class="zero-mark"></div><div class="needle"></div></div>`;
    const ppu = o.ppu, ruler = $(".ruler", el), fill = $(".fill", el), zm = $(".zero-mark", el), tv = $(".tv", el);
    const def = o.def ?? 0, fillFrom = o.fillFrom ?? def; let v = o.val;
    ruler.style.width = (o.max - o.min) * ppu + 1.5 + "px";
    ruler.style.setProperty("--minor", o.minor * ppu + "px"); ruler.style.setProperty("--major", o.major * ppu + "px");
    function upd(): void {
      const W = el.clientWidth || 300, cx = W / 2;
      ruler.style.left = cx - (v - o.min) * ppu + "px";
      zm.style.left = cx + (def - v) * ppu + "px"; zm.style.display = def > o.min && def < o.max ? "" : "none";
      const fx = cx + (fillFrom - v) * ppu; fill.style.left = Math.min(fx, cx) + "px"; fill.style.width = Math.abs(fx - cx) + "px";
      tv.textContent = o.fmt ? o.fmt(v) : (v > 0 && o.min < 0 ? "+" : "") + Math.round(v); tv.classList.toggle("zero", v === def);
      el.setAttribute("aria-valuenow", String(v));
    }
    const set = (nv: number, fire = true): void => { nv = clamp(Math.round(nv / o.step) * o.step, o.min, o.max); if (Math.abs(nv - def) < o.step * 2.5 && Math.abs(nv - def) > 0 && o.snap !== false) nv = def; if (nv === v) return; v = nv; upd(); if (fire) o.onInput(v); };
    let st: { x: number; v: number } | null = null, lastT = 0;
    el.addEventListener("pointerdown", (e) => {
      e.preventDefault(); e.stopPropagation(); el.setPointerCapture(e.pointerId); el.focus({ preventScroll: true });
      const now = Date.now(); if (now - lastT < 300) { set(def); if (o.onChange) o.onChange(v); lastT = 0; return; } lastT = now;
      st = { x: e.clientX, v };
    });
    el.addEventListener("touchstart", (e) => e.preventDefault(), { passive: false });
    el.addEventListener("pointermove", (e) => { if (!st) return; set(st.v - (e.clientX - st.x) / ppu); });
    const end = (): void => { if (st) { st = null; if (o.onChange) o.onChange(v); } };
    el.addEventListener("pointerup", end); el.addEventListener("pointercancel", end);
    el.addEventListener("keydown", (e) => { if (e.key === "ArrowLeft" || e.key === "ArrowDown") { set(v - o.step * (e.shiftKey ? 10 : 1)); e.preventDefault(); e.stopPropagation(); } if (e.key === "ArrowRight" || e.key === "ArrowUp") { set(v + o.step * (e.shiftKey ? 10 : 1)); e.preventDefault(); e.stopPropagation(); } });
    requestAnimationFrame(upd); const ro = new ResizeObserver(upd); ro.observe(el); observers.push(ro);
    return el;
  }

  // ---------------- tools & panels ----------------
  function openTool(id: EditorToolId): void {
    if (tool === id || disabled.has(id)) return;
    if (tool) closeTool(true);
    const T = toolDef(id); if (!T) return; tool = id;
    app.dataset.tool = id; app.classList.add("tool-on"); app.classList.toggle("live", !T.modal);
    app.classList.toggle("crop-mode", cropMode()); app.classList.toggle("draw-mode", id === "draw");
    if (T.modal) session = snap();
    tpTitle.textContent = T.name; tpOk.innerHTML = T.modal ? `${ICONS.check}אישור` : `${ICONS.check}סיום`;
    if (cropMode()) { resetView(); if (sel != null) deselect(); }
    if (id === "draw" && sel != null) deselect();
    if (id !== "text" && editing != null) stopEdit();
    markRail(); buildPanel(); layout(); updHist(); updObjbar();
    if (id === "text") { const o = selText(); if (o) { if (editing !== o.id) startEdit(o.id); } else addText(); }
  }
  function closeTool(apply: boolean): void {
    if (!tool) return; const T = toolDef(tool);
    if (editing != null) stopEdit();
    if (T && T.modal) { if (!apply && session) { S = JSON.parse(session); rebuildObjs(); } session = null; if (apply) commit(); }
    tool = null; app.dataset.tool = ""; app.classList.remove("tool-on", "live", "crop-mode", "draw-mode");
    markRail(); buildPanel(); layout(); updHist(); updObjbar();
  }
  function markRail(): void { rail.querySelectorAll<El>("button[data-tool]").forEach((b) => { const onNow = b.dataset.tool === tool; b.classList.toggle("on", onNow); b.setAttribute("aria-pressed", String(onNow)); }); }
  on(rail, "click", (e: MouseEvent) => { const b = tgt(e).closest<El>("button[data-tool]"); if (!b) return; const id = b.dataset.tool as EditorToolId; if (tool === id && isDesk()) return; openTool(id); });
  on(tpOk, "click", () => closeTool(true));
  on(tpCancel, "click", () => closeTool(false));
  on(tpBody, "pointerdown", (e: PointerEvent) => { if (editing != null && tgt(e).closest("button")) e.preventDefault(); });
  on(tpBody, "mousedown", (e: MouseEvent) => { if (editing != null && tgt(e).closest("button")) e.preventDefault(); });

  const colorRow = (cur: string, attr: string): string => `<div class="hscroll colors">${COLORS.map((c) => `<button type="button" class="cdot ${c === cur ? "on" : ""}" style="background:${c}" data-${attr}="${c}" aria-label="צבע ${c}" aria-pressed="${c === cur}"></button>`).join("")}<label class="cdot custom ${COLORS.includes(cur) ? "" : "on"}" title="צבע מותאם"><input type="color" data-${attr}-custom value="${cur.length === 7 ? cur : "#ffffff"}" aria-label="צבע מותאם"></label></div>`;

  function buildPanel(): void {
    const desk = isDesk(); let h = "";
    const t = tool;
    if (!t) {
      if (!desk) { tpBody.innerHTML = ""; return; }
      const o = selObj();
      if (o) {
        h = `<b class="ph">${o.type === "text" ? "טקסט נבחר" : "מדבקה נבחרה"}</b><div class="intro-grid">
          ${o.type === "text" && !disabled.has("text") ? `<button type="button" data-ob2="edit">${ICONS.edit}עריכת טקסט<small>או לחיצה על הטקסט</small></button>` : ""}
          <button type="button" data-ob2="dup">${ICONS.copy}שכפול<small>Ctrl+D</small></button><button type="button" data-ob2="front">${ICONS.front}העברה לחזית</button>
          <button type="button" data-ob2="del">${ICONS.trash}מחיקה<small>Delete</small></button></div>
          <div class="kbds">גרירה להזזה · הידית בפינה לגודל וסיבוב · גלגלת לשינוי גודל</div>`;
      } else {
        h = `<b class="ph">מה עושים עם התמונה?</b><div class="intro-grid">${tools.map((x) => `<button type="button" data-open="${x.id}">${ICONS[x.icon]}${x.name}<small>מקש ${x.key.toUpperCase()}</small></button>`).join("")}</div>
          <div class="kbds"><b class="kbds-h">קיצורי מקלדת</b><br><kbd>Ctrl</kbd>+<kbd>Z</kbd> ביטול · <kbd>Ctrl</kbd>+<kbd>Shift</kbd>+<kbd>Z</kbd> חזרה<br><kbd>Delete</kbd> מחיקת פריט · <kbd>Esc</kbd> ביטול כלי · <kbd>Enter</kbd> אישור<br>החזיקו <kbd>\\</kbd> לראות את המקור · גלגלת = זום</div>`;
      }
      tpBody.innerHTML = h; return;
    }
    if (t === "crop") {
      const ratios = [["free", "חופשי"], ["orig", "מקורי"], ["1:1", "1:1"], ["4:5", "4:5"], ["9:16", "9:16"], ["16:9", "16:9"]];
      h = `<b class="ph">חיתוך</b><div class="hscroll">${ratios.map(([k, n]) => `<button type="button" class="chip ${S.ratio === k ? "on" : ""}" data-ratio="${k}" aria-pressed="${S.ratio === k}">${k.includes(":") ? `<i class="rb" style="aspect-ratio:${k.replace(":", "/")};${+k.split(":")[0] < +k.split(":")[1] ? "width:11px;height:auto" : "height:11px;width:auto"}"></i>` : ""}${n}</button>`).join("")}
        <button type="button" class="chip" data-act="reset">${ICONS.reset}איפוס</button></div>
        <div class="row"><button type="button" class="sq" data-act="rot90" title="סיבוב 90°" aria-label="סיבוב 90 מעלות">${ICONS.rot90}</button><div data-slot></div><button type="button" class="sq" data-act="flip" title="היפוך" aria-label="היפוך">${ICONS.flip}</button></div>`;
    } else if (t === "rotate") {
      h = `<b class="ph">סיבוב ויישור</b><div class="row"><div class="seg seg-grow"><button type="button" data-act="rot90">${ICONS.rot90}סיבוב <span dir="ltr">90°</span></button><button type="button" data-act="flip">${ICONS.flip}היפוך</button><button type="button" class="seg-fit" data-act="reset" aria-label="איפוס">${ICONS.reset}</button></div></div>
        <div class="row"><span class="lbl">יישור</span><div data-slot></div></div>`;
    } else if (t === "filters") {
      h = `<b class="ph">פילטרים</b><div class="hscroll fstrip">${FILTERS.map((f) => `<button type="button" class="fcard ${S.filter === f.id ? "on" : ""}" data-filter="${f.id}"><div class="th"><canvas data-th="${f.id}"></canvas></div><span>${f.name}</span></button>`).join("")}</div>
        <div class="row" data-int-row ${S.filter === "none" ? 'style="visibility:hidden"' : ""}><span class="lbl">עוצמה</span><div data-slot></div></div>`;
    } else if (t === "adjust") {
      h = `<b class="ph">התאמות</b><div class="dials">${ADJUST.map((a) => dialHTML(a)).join("")}</div><div class="row"><div data-slot></div></div>`;
    } else if (t === "frames") {
      h = `<b class="ph">מסגרות לאירוע</b><div class="hscroll fstrip">${FRAMES.map((f) => `<button type="button" class="fcard frame ${S.frame === f.id ? "on" : ""}" data-frame="${f.id}"><div class="th"><canvas data-fr="${f.id}"></canvas></div><span>${f.name}</span></button>`).join("")}</div>
        <p class="lbl frames-note">המסגרות לוקחות את השמות והתאריך מפרטי האירוע.</p>`;
    } else if (t === "text") {
      const so = selText(); const o: TextDefaults & { size?: number } = so || textDef;
      const alignIc = { center: ICONS.alignC, right: ICONS.alignR, left: ICONS.alignL }[o.align];
      h = `<b class="ph">טקסט</b><div class="hscroll">${FONTS.map((f) => `<button type="button" class="chip fontchip ${o.font === f.id ? "on" : ""}" data-font="${f.id}" style="font-family:${f.css.replace(/"/g, "'")};font-weight:${f.w}">${f.name}</button>`).join("")}</div>
        <div class="row"><button type="button" class="sq" data-act="align" title="יישור" aria-label="יישור טקסט">${alignIc}</button><button type="button" class="sq ${o.style !== "plain" ? "on" : ""}" data-act="tstyle" title="סגנון: ${TEXT_STYLE_NAMES[o.style]}" aria-label="סגנון רקע">${ICONS.styleA}</button>
        <div class="grow">${colorRow(o.color, "tcolor")}</div></div>
        ${desk ? `<div class="row"><span class="lbl">גודל</span><input type="range" min="20" max="250" value="${Math.round((o.size || 0.085) * 1000)}" data-tsize class="grow range" aria-label="גודל טקסט"></div><div class="row"><button type="button" class="chip" data-act="newtext">${ICONS.plus}טקסט חדש</button><span class="lbl">סגנון: ${TEXT_STYLE_NAMES[o.style]}</span></div>
        <div class="kbds">לחיצה כפולה/לחיצה על טקסט נבחר = עריכה · <kbd>Enter</kbd> שורה חדשה · <kbd>Esc</kbd> סיום</div>` : ""}`;
    } else if (t === "draw") {
      const dt: [Stroke["tool"], string][] = [["brush", "מכחול"], ["marker", "מרקר"], ["eraser", "מחק"]];
      h = `<b class="ph">ציור</b><div class="row"><div class="seg">${dt.map(([k, n]) => `<button type="button" class="${drawOpt.tool === k ? "on" : ""}" data-dtool="${k}" title="${n}" aria-label="${n}" aria-pressed="${drawOpt.tool === k}">${ICONS[k]}${desk ? n : ""}</button>`).join("")}</div>
        <div class="sizebar"><input type="range" min="3" max="60" value="${Math.round(drawOpt.size * 1000)}" data-dsize aria-label="עובי"><span class="sizedot"><i></i></span></div></div>
        <div class="row ${drawOpt.tool === "eraser" ? "row-off" : ""}"><div class="grow">${colorRow(drawOpt.color, "dcolor")}</div></div>
        ${desk ? `<div class="row"><button type="button" class="chip" data-act="undostroke">${ICONS.undo}ביטול קו אחרון</button><button type="button" class="chip" data-act="clearink">${ICONS.trash}ניקוי ציור</button></div><div class="kbds">כל קו הוא צעד נפרד ב-<kbd>Ctrl</kbd>+<kbd>Z</kbd> · שתי אצבעות = זום בלי לצייר</div>` : ""}`;
    } else if (t === "stickers") {
      const list = stkTab === "event" ? BADGES.map((b) => b.id) : EMOJI;
      h = `<b class="ph">מדבקות</b><div class="hscroll stk-tabs"><button type="button" class="chip ${stkTab === "event" ? "on" : ""}" data-stab="event">לאירוע</button><button type="button" class="chip ${stkTab === "emoji" ? "on" : ""}" data-stab="emoji">אימוג׳י</button></div>
        <div class="sgrid ${stkTab === "event" ? "badges" : ""}">${list.map((s) => `<button type="button" data-stk="${s}" aria-label="${(BADGES.find((b) => b.id === s) || { name: s }).name}"><img src="${stickerURLs[s] || ""}" alt=""></button>`).join("")}</div>`;
    }
    tpBody.innerHTML = h;
    const slot = tpBody.querySelector("[data-slot]");
    if (slot) {
      let tk: El | null = null;
      if (t === "crop" || t === "rotate") tk = tick({ min: -15, max: 15, step: 0.5, val: S.straight, ppu: 12, minor: 1, major: 5, fmt: (v) => (v > 0 ? "+" : "") + v.toFixed(1).replace(".0", "") + "°", onInput: (v) => { S.straight = v; render(); } });
      else if (t === "filters") tk = tick({ min: 0, max: 100, step: 1, val: S.intensity, def: 100, fillFrom: 0, ppu: 3, minor: 5, major: 25, snap: false, fmt: (v) => v + "%", onInput: (v) => { S.intensity = v; requestRender(); } });
      else if (t === "adjust") { const a = ADJUST.find((x) => x.id === adjActive) || ADJUST[0]; tk = tick({ min: a.min, max: a.max, step: 1, val: S.adj[a.id], ppu: a.min < 0 ? 2.4 : 3.6, minor: 5, major: 25, onInput: (v) => { S.adj[a.id] = v; requestRender(); updDial(a.id); } }); }
      if (tk) { tk.setAttribute("aria-label", t === "filters" ? "עוצמה" : t === "adjust" ? (ADJUST.find((x) => x.id === adjActive) || ADJUST[0]).name : "יישור"); slot.replaceWith(tk); tk.style.flex = "1"; }
    }
    if (t === "filters") requestAnimationFrame(drawFilterThumbs);
    if (t === "frames") requestAnimationFrame(drawFrameThumbs);
    if (t === "draw") updSizeDot();
    const onCard = tpBody.querySelector(".fcard.on"); if (onCard) onCard.scrollIntoView({ block: "nearest", inline: "center" });
  }
  function dialHTML(a: AdjustDef): string {
    const v = S.adj[a.id], frac = Math.abs(v) / Math.max(Math.abs(a.min), a.max), C = 2 * Math.PI * 21;
    return `<button type="button" class="dial ${adjActive === a.id ? "on" : ""}" data-adj="${a.id}" aria-pressed="${adjActive === a.id}"><span class="ring"><svg class="arc" viewBox="0 0 46 46"><circle cx="23" cy="23" r="21" fill="none" stroke="${v ? "var(--pink)" : "transparent"}" stroke-width="2.5" stroke-dasharray="${frac * C} ${C}" ${v < 0 ? 'transform="scale(1,-1) translate(0,-46)"' : ""}/></svg>${ICONS[a.icon]}${v ? `<b class="v">${v > 0 ? "+" : ""}${v}</b>` : ""}</span>${a.name}</button>`;
  }
  function updDial(id: AdjustId): void { const b = tpBody.querySelector(`[data-adj="${id}"]`); const a = ADJUST.find((x) => x.id === id); if (b && a) b.outerHTML = dialHTML(a); }
  function updSizeDot(): void { const i = tpBody.querySelector<El>(".sizedot i"); if (i) { const px = clamp(drawOpt.size * box.w * (drawOpt.tool === "marker" ? 2.4 : 1), 3, 34); i.style.width = i.style.height = px + "px"; i.style.background = drawOpt.tool === "eraser" ? "transparent" : drawOpt.color; i.style.border = drawOpt.tool === "eraser" ? "2px dashed #fff" : ""; } }

  function drawFilterThumbs(): void {
    tpBody.querySelectorAll<HTMLCanvasElement>("canvas[data-th]").forEach((c) => {
      const { Gw, Gh } = gdims(Wo, Ho, S), ow = S.crop.w * Gw, oh = S.crop.h * Gh, k = 200 / Math.max(ow, oh);
      c.width = Math.round(ow * k); c.height = Math.round(oh * k);
      renderPhoto(c.getContext("2d") as CanvasRenderingContext2D, thumbSrc, Wo, Ho, S, { filterId: c.dataset.th, frame: false });
    });
  }
  function drawFrameThumbs(): void {
    tpBody.querySelectorAll<HTMLCanvasElement>("canvas[data-fr]").forEach((c) => {
      const { Gw, Gh } = gdims(Wo, Ho, S), k = 360 / Math.max(S.crop.w * Gw, S.crop.h * Gh);
      c.width = Math.round(S.crop.w * Gw * k); c.height = Math.round(S.crop.h * Gh * k);
      renderPhoto(c.getContext("2d") as CanvasRenderingContext2D, thumbSrc, Wo, Ho, { ...S, frame: c.dataset.fr || "none" }, {});
    });
  }

  on(tpBody, "click", (e: MouseEvent) => {
    const b = tgt(e).closest<El>("button,[data-open]"); if (!b) return; const d = b.dataset;
    if (d.open) { openTool(d.open as EditorToolId); return; }
    if (d.ob2 && sel != null) { const a = d.ob2; if (a === "edit") startEdit(sel); else if (a === "dup") duplicate(sel); else if (a === "front") toFront(sel); else if (a === "del") deleteObj(sel); return; }
    if (d.ratio) { S.ratio = d.ratio; fitRatio(d.ratio); layout(); buildPanel(); return; }
    if (d.act === "rot90") { rotate90(); return; }
    if (d.act === "flip") { flipH(); return; }
    if (d.act === "reset") { if (cropMode()) { S.rot = 0; S.flip = false; S.straight = 0; S.ratio = "free"; fitRatio("free"); layout(); buildPanel(); } return; }
    if (d.filter) { S.filter = d.filter; render(); tpBody.querySelectorAll(".fcard").forEach((x) => x.classList.toggle("on", x === b)); const ir = tpBody.querySelector<El>("[data-int-row]"); if (ir) ir.style.visibility = d.filter === "none" ? "hidden" : ""; return; }
    if (d.adj) { adjActive = d.adj as AdjustId; buildPanel(); return; }
    if (d.frame) { S.frame = d.frame; render(); tpBody.querySelectorAll(".fcard").forEach((x) => x.classList.toggle("on", x === b)); return; }
    if (d.font || d.act === "align" || d.act === "tstyle" || d.tcolor) {
      const o = selText(), tg: TextDefaults = o || textDef;
      if (d.font) tg.font = d.font;
      if (d.act === "align") tg.align = ({ center: "right", right: "left", left: "center" } as Record<TextAlign, TextAlign>)[tg.align];
      if (d.act === "tstyle") { tg.style = TEXT_STYLES[(TEXT_STYLES.indexOf(tg.style) + 1) % TEXT_STYLES.length]; toast("סגנון: " + TEXT_STYLE_NAMES[tg.style], 900); }
      if (d.tcolor) tg.color = d.tcolor;
      Object.assign(textDef, { font: tg.font, align: tg.align, style: tg.style, color: tg.color });
      if (o) { styleObj(o); if (editing == null) commit(); }
      const keep = tpBody.querySelector(".hscroll")?.scrollLeft; buildPanel(); const hs = tpBody.querySelector(".hscroll"); if (hs && keep != null) hs.scrollLeft = keep;
      return;
    }
    if (d.act === "newtext") { addText(); return; }
    if (d.dtool) { drawOpt.tool = d.dtool as Stroke["tool"]; buildPanel(); return; }
    if (d.dcolor) { drawOpt.color = d.dcolor; if (drawOpt.tool === "eraser") drawOpt.tool = "brush"; buildPanel(); return; }
    if (d.act === "undostroke") { if (S.strokes.length) { S.strokes.pop(); renderInk(); commit(); } return; }
    if (d.act === "clearink") { if (S.strokes.length) { S.strokes = []; renderInk(); commit(); toast("הציור נוקה · אפשר לבטל"); } return; }
    if (d.stab) { stkTab = d.stab === "emoji" ? "emoji" : "event"; buildPanel(); return; }
    if (d.stk) { addSticker(d.stk); if (!isDesk()) closeTool(true); return; }
  });
  on(tpBody, "input", (e: Event) => {
    const t = e.target as HTMLInputElement;
    if (t.matches("[data-dsize]")) { drawOpt.size = +t.value / 1000; updSizeDot(); }
    if (t.matches("[data-tsize]")) { const o = selText(); const v = +t.value / 1000; if (o) { o.size = v; styleObj(o); } }
    if (t.matches("[data-dcolor-custom]")) { drawOpt.color = t.value.toUpperCase(); if (drawOpt.tool === "eraser") drawOpt.tool = "brush"; updSizeDot(); }
    if (t.matches("[data-tcolor-custom]")) { const o = selText(); textDef.color = t.value.toUpperCase(); if (o) { o.color = textDef.color; styleObj(o); } }
  });
  on(tpBody, "change", (e: Event) => { const t = e.target as HTMLInputElement; if (t.matches("[data-tsize],[data-tcolor-custom]") && editing == null) commit(); if (t.matches("[data-dcolor-custom]")) buildPanel(); });

  // ---------------- top bar ----------------
  on(btnUndo, "click", undo); on(btnRedo, "click", redo);
  const cmp = $("#pe-btnCompare");
  function showOrig(onNow: boolean): void { $("#pe-orig").hidden = !onNow; $("#pe-origTag").hidden = !onNow; cmp.classList.toggle("on", onNow); }
  on(cmp, "pointerdown", (e: PointerEvent) => { e.preventDefault(); cmp.setPointerCapture(e.pointerId); showOrig(true); });
  ["pointerup", "pointercancel", "lostpointercapture"].forEach((ev) => on(cmp, ev, () => showOrig(false)));
  on(cmp, "contextmenu", (e: Event) => e.preventDefault());

  const menu = $("#pe-menu"), fileInput = $<HTMLInputElement>("#pe-file");
  on($("#pe-btnMore"), "click", (e: MouseEvent) => {
    e.stopPropagation(); if (!menu.hidden) { menu.hidden = true; return; }
    menu.innerHTML = `<button type="button" role="menuitem" data-m="replace">${ICONS.image}החלפת תמונה</button><button type="button" role="menuitem" data-m="reset">${ICONS.reset}התחלה מחדש</button><button type="button" role="menuitem" data-m="download">${ICONS.download}הורדה למכשיר</button>`;
    menu.hidden = false;
  });
  on(document, "click", (e: MouseEvent) => { if (!menu.hidden && !tgt(e).closest("#pe-menu")) menu.hidden = true; });
  on(menu, "click", (e: MouseEvent) => {
    const b = tgt(e).closest<El>("[data-m]"); if (!b) return; menu.hidden = true;
    if (b.dataset.m === "replace") fileInput.click();
    if (b.dataset.m === "reset") { if (tool) closeTool(false); S = DEF(); rebuildObjs(); layout(); commit(); toast("הכול אופס · אפשר לבטל"); }
    if (b.dataset.m === "download") void exportImage().then(({ url }) => { const a = document.createElement("a"); a.href = url; a.download = "snapshare-edit.jpg"; a.click(); });
  });
  on(fileInput, "change", () => { const f = fileInput.files?.[0]; if (!f) return; if (tool) closeTool(true); void loadImage(f, true).then(() => toast("התמונה הוחלפה · העריכות נשמרו")); fileInput.value = ""; });

  function exportImage(): Promise<{ blob: Blob; url: string; w: number; h: number }> {
    if (editing != null) stopEdit();
    const c = exportCanvas(img as CanvasImageSource, Wo, Ho, S, stickerImgs);
    return new Promise((res, rej) => c.toBlob((blob) => { if (!blob) { rej(new Error("export failed")); return; } const url = URL.createObjectURL(blob); blobUrls.push(url); res({ blob, url, w: c.width, h: c.height }); }, "image/jpeg", 0.85));
  }
  const sheetWrap = $("#pe-sheetWrap"), sheet = $("#pe-sheet");
  let lastExport: Blob | null = null;
  function openSheet(html: string): void { sheet.innerHTML = html; sheetWrap.hidden = false; }
  on(sheetWrap, "click", (e: MouseEvent) => {
    const t = tgt(e);
    if (t === sheetWrap || t.closest("[data-close]")) sheetWrap.hidden = true;
    if (t.closest("[data-upload]") && lastExport) { sheetWrap.hidden = true; opts.onConfirm(new File([lastExport], `snapshare_${Date.now()}.jpg`, { type: "image/jpeg" })); }
    if (t.closest("[data-exit]")) { sheetWrap.hidden = true; opts.onCancel(); }
  });
  const btnDone = $("#pe-btnDone");
  on(btnDone, "click", async () => {
    if (!img) return;
    if (tool) closeTool(true);
    btnDone.classList.add("busy");
    try {
      const r = await exportImage(); lastExport = r.blob;
      openSheet(`<h3>מוכן להעלאה</h3><p>כך התמונה תיכנס לאלבום. היא נשמרת ברזולוציה המקורית, כולל הטקסט, הציור והמדבקות.</p>
        <img class="res" src="${r.url}" alt="התמונה הערוכה"><div class="meta">${r.w}×${r.h} פיקסלים · JPEG · ${(r.blob.size / 1024).toFixed(0)}KB</div>
        <div class="acts"><button type="button" data-close>${ICONS.edit}המשך עריכה</button><button type="button" class="pri" data-upload>${ICONS.upload}העלאה לאלבום</button></div>`);
    } catch (err) { toast("לא הצלחנו להכין את התמונה. נסו שוב.", 2600); }
    finally { btnDone.classList.remove("busy"); }
  });
  on($("#pe-btnClose"), "click", () => {
    if (hi <= 0 && !session) { opts.onCancel(); return; }
    openSheet(`<h3>לצאת בלי לשמור?</h3><p>העריכות על התמונה הזו יימחקו.</p><div class="acts"><button type="button" data-close>המשך עריכה</button><button type="button" class="dng" data-exit>יציאה בלי שמירה</button></div>`);
  });

  // ---------------- keyboard ----------------
  on(document, "keydown", (e: KeyboardEvent) => {
    const mod = e.ctrlKey || e.metaKey, k = e.key.toLowerCase();
    if (editing != null) { if (e.key === "Escape") { e.preventDefault(); stopEdit(); } return; }
    if (tgt(e).closest("input")) return;
    if (mod && k === "z") { e.preventDefault(); if (e.shiftKey) redo(); else undo(); return; }
    if (mod && k === "y") { e.preventDefault(); redo(); return; }
    if (mod && k === "d" && sel != null) { e.preventDefault(); duplicate(sel); return; }
    if ((e.key === "Delete" || e.key === "Backspace") && sel != null) { e.preventDefault(); deleteObj(sel); return; }
    if (e.key === "Escape") { if (!sheetWrap.hidden) sheetWrap.hidden = true; else if (sel != null) deselect(); else if (tool) closeTool(false); return; }
    if (e.key === "Enter" && tool) { closeTool(true); return; }
    if (e.key === "\\") { showOrig(true); return; }
    const so = selObj();
    if (e.key.startsWith("Arrow") && so) { const st = e.shiftKey ? 0.02 : 0.004; if (e.key === "ArrowLeft") so.x -= st; if (e.key === "ArrowRight") so.x += st; if (e.key === "ArrowUp") so.y -= st; if (e.key === "ArrowDown") so.y += st; styleObj(so); e.preventDefault(); return; }
    if (!mod && !e.altKey) { const T = tools.find((x) => x.key === k); if (T) { e.preventDefault(); openTool(T.id); } }
  });
  on(document, "keyup", (e: KeyboardEvent) => { if (e.key === "\\") showOrig(false); if (e.key.startsWith("Arrow") && sel != null && editing == null) commit(); });

  // ---------------- viewport ----------------
  let lastDesk = isDesk();
  function onResize(): void {
    const vv = window.visualViewport; app.style.setProperty("--vh", (vv ? vv.height : innerHeight) + "px");
    const d = isDesk(); if (d !== lastDesk) { lastDesk = d; buildPanel(); }
    layout(); updRailFade();
  }
  on(window, "resize", onResize); if (window.visualViewport) on(window.visualViewport, "resize", onResize);
  const stageRO = new ResizeObserver(() => layout()); stageRO.observe(stage); observers.push(stageRO);

  // ---------------- boot ----------------
  async function boot(): Promise<void> {
    setEditorEvent(opts.event);
    onResize(); buildPanel(); updHist();
    try { await loadImage(opts.file); } catch (e) { toast("לא הצלחנו לפתוח את התמונה", 3000); return; }
    try {
      await Promise.all(FONTS.map((f) => document.fonts.load(`${f.w} 40px ${f.css}`, "אבגד abc")).concat([document.fonts.load('40px "Noto Color Emoji"', "😍")]));
      await document.fonts.ready;
    } catch (e) { /* offline: system fonts */ }
    if (destroyed) return;
    BADGES.forEach((b) => { const c = makeStickerCanvas(b.id); stickerImgs[b.id] = c; stickerURLs[b.id] = c.toDataURL("image/png"); });
    EMOJI.forEach((em) => { const c = makeStickerCanvas(em); stickerImgs[em] = c; stickerURLs[em] = c.toDataURL("image/png"); });
    render(); rebuildObjs(); if (tool) buildPanel();
    app.classList.add("ready"); updRailFade(); api.ready = true;
  }

  const api: Record<string, unknown> = { get S() { return S; }, openTool, closeTool, addSticker, addText, select, deselect, startEdit, stopEdit, getObj, commit, layout, render, exportImage,
    set(fn: (s: EditorState) => void) { fn(S); rebuildObjs(); layout(); if (tool) buildPanel(); }, showOrig, zoomAt, resetView, ready: false, toast };
  void boot();

  return {
    api,
    destroy(): void {
      destroyed = true;
      offs.forEach((f) => f()); offs.length = 0;
      observers.forEach((o) => o.disconnect());
      timers.forEach((t) => clearTimeout(t)); clearTimeout(toastT); clearTimeout(wheelT); if (rq) cancelAnimationFrame(rq);
      blobUrls.forEach((u) => URL.revokeObjectURL(u));
      if (img && "close" in img && typeof (img as ImageBitmap).close === "function") (img as ImageBitmap).close();
    },
  };
}
