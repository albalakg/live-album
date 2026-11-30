<template>
  <Teleport to="body">
    <div
      v-if="open && file"
      ref="root"
      class="pe-root"
      data-tool=""
      role="dialog"
      aria-modal="true"
      aria-label="עריכת תמונה לפני העלאה"
      dir="rtl"
      lang="he"
    >
      <header class="top">
        <button id="pe-btnClose" type="button" class="ib" aria-label="סגירה" title="סגירה (Esc)"></button>
        <div class="top-title"><b>עריכה לפני העלאה</b></div>
        <div class="top-hist">
          <button id="pe-btnUndo" type="button" class="ib" aria-label="ביטול פעולה" title="ביטול (Ctrl+Z)"></button>
          <button id="pe-btnRedo" type="button" class="ib" aria-label="חזרה על פעולה" title="חזרה (Ctrl+Shift+Z)"></button>
        </div>
        <div class="top-end">
          <button id="pe-btnCompare" type="button" class="ib" aria-label="החזיקו לראות את המקור" title="החזיקו לראות את המקור (\)"></button>
          <button id="pe-btnMore" type="button" class="ib" aria-label="עוד" aria-haspopup="menu"></button>
          <button id="pe-btnDone" type="button" class="done"><span>סיום</span></button>
        </div>
      </header>

      <nav id="pe-rail" class="rail" aria-label="כלי עריכה"></nav>

      <section id="pe-panel" class="panel" aria-live="polite">
        <div class="tp-head">
          <button id="pe-tpCancel" type="button" class="tp-cancel">בטל</button>
          <b id="pe-tpTitle" class="tp-title"></b>
          <button id="pe-tpOk" type="button" class="tp-ok">אישור</button>
        </div>
        <div id="pe-tpBody" class="tp-body"></div>
      </section>

      <section id="pe-stage" class="stage">
        <div id="pe-photo" class="photo">
          <canvas id="pe-cv"></canvas>
          <canvas id="pe-ink"></canvas>
          <div id="pe-objs" class="objs"></div>
          <div id="pe-cropUI" class="crop-ui" hidden>
            <div id="pe-cropRect" class="crop-rect">
              <i class="g g1"></i><i class="g g2"></i><i class="g g3"></i><i class="g g4"></i>
              <b class="h" data-h="nw"></b><b class="h" data-h="ne"></b><b class="h" data-h="sw"></b><b class="h" data-h="se"></b>
              <b class="h e" data-h="n"></b><b class="h e" data-h="s"></b><b class="h e" data-h="w"></b><b class="h e" data-h="e"></b>
            </div>
          </div>
        </div>
        <div id="pe-guideV" class="guide gv"></div>
        <div id="pe-guideH" class="guide gh"></div>
        <img id="pe-orig" class="orig" alt="" hidden />
        <div id="pe-origTag" class="orig-tag" hidden>מקור</div>
        <button id="pe-zoomChip" type="button" class="zoom-chip" aria-label="איפוס זום" hidden></button>
        <div id="pe-trash" class="trash" hidden></div>
        <div id="pe-objbar" class="objbar" hidden></div>
        <div id="pe-sideSize" class="side-size" hidden><div class="ss-track"><div class="ss-knob"></div></div></div>
        <div id="pe-toast" class="toast" role="status" hidden></div>
      </section>

      <div id="pe-menu" class="menu" role="menu" hidden></div>
      <div id="pe-sheetWrap" class="sheet-wrap" hidden><div id="pe-sheet" class="sheet" role="dialog" aria-modal="true"></div></div>
      <input id="pe-file" type="file" accept="image/*" hidden />
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, nextTick, onBeforeUnmount, ref, watch, type PropType } from "vue";
import { createPhotoEditor, type PhotoEditorHandle } from "./editorEngine";
import { EDITOR_FONTS_URL, type EditorEventInfo, type EditorToolId } from "./editorData";

/**
 * Full-screen, mobile-first photo editor (crop, rotate, filters, adjustments, text, draw,
 * stickers, frames). Same contract as the old MediaEditorModal: props `open` + `file`,
 * emits `cancel` and `confirm({ file })` with a JPEG (quality 0.85, long edge ≤ 2560).
 */
export default defineComponent({
  name: "PhotoEditorModal",

  props: {
    open: { type: Boolean, default: false },
    file: { type: Object as PropType<File | null>, default: null },
    eventInfo: { type: Object as PropType<EditorEventInfo>, required: true },
    disabledTools: { type: Array as PropType<EditorToolId[]>, default: () => [] },
  },

  emits: ["cancel", "confirm"],

  setup(props, { emit }) {
    const root = ref<HTMLElement | null>(null);
    let handle: PhotoEditorHandle | null = null;
    let prevOverflow = "";

    const ensureFonts = () => {
      if (document.querySelector("link[data-pe-fonts]")) return;
      const l = document.createElement("link");
      l.rel = "stylesheet";
      l.href = EDITOR_FONTS_URL;
      l.setAttribute("data-pe-fonts", "");
      document.head.appendChild(l);
    };

    const teardown = () => {
      if (handle) {
        handle.destroy();
        handle = null;
      }
      document.documentElement.style.overflow = prevOverflow;
      if (process.env.NODE_ENV !== "production") {
        delete (window as unknown as { __photoEditor?: unknown }).__photoEditor;
      }
    };

    const mount = async () => {
      teardown();
      if (!props.open || !props.file) return;
      ensureFonts();
      await nextTick();
      if (!root.value || !props.file) return;
      prevOverflow = document.documentElement.style.overflow;
      document.documentElement.style.overflow = "hidden";
      handle = createPhotoEditor(root.value, {
        file: props.file,
        event: props.eventInfo,
        disabledTools: props.disabledTools,
        onCancel: () => emit("cancel"),
        onConfirm: (file: File) => emit("confirm", { file }),
      });
      if (process.env.NODE_ENV !== "production") {
        (window as unknown as { __photoEditor?: unknown }).__photoEditor = handle.api;
      }
    };

    watch(
      () => [props.open, props.file] as const,
      () => {
        void mount();
      },
      { immediate: true }
    );

    onBeforeUnmount(teardown);

    return { root };
  },
});
</script>

<!-- Not scoped: the engine builds panel markup with innerHTML. Every rule is prefixed with .pe-root. -->
<style>
/* The app's global `* { color:#161310; font-family:Heebo; font-weight:400 }` (public/assets/style.css)
   would paint every editor element dark on a dark UI. Inherit inside the editor instead; class rules win. */
.pe-root * { color: inherit; font-family: inherit; font-weight: inherit; }
.pe-root b, .pe-root strong, .pe-root h3 { font-weight: 700; }
.pe-root { z-index: 3000; }
.pe-root .kbds-h { color: var(--ink2); }
.pe-root .seg-grow { flex: 1; }
.pe-root .seg-grow > button { flex: 1; }
.pe-root .seg-grow > .seg-fit { flex: 0 0 auto; }
.pe-root .grow { flex: 1; min-width: 0; }
.pe-root .range { accent-color: var(--pink); }
.pe-root .row-off { opacity: 0.35; pointer-events: none; }
.pe-root .frames-note { margin: 10px 2px 0; }
/* SnapShare photo editor mock. Dark, full-screen, mobile first. Tokens follow the builder mocks (Rubik, pill radius, rose/gold accents) and the current editor's pink gradient. */
.pe-root [hidden] { display: none !important; }
.pe-root {
  --bg: #0B0A09; --top: #121110; --panel: #171513; --surf: #221F1B; --surf2: #2C2824; --line: rgba(255,255,255,.08); --line2: rgba(255,255,255,.16);
  --ink: #F6F1EA; --ink2: #D9D1C6; --muted: #9C9185; --pink: #F68589; --pink2: #FF6B6B; --gold: #E8C77E; --danger: #FF5A5F;
  --grad: linear-gradient(135deg, #F68589, #FF6B6B);
  --pill: 999px; --ease: cubic-bezier(.22,1,.36,1);
  --sat: env(safe-area-inset-top, 0px); --sab: env(safe-area-inset-bottom, 0px); --sal: env(safe-area-inset-left, 0px); --sar: env(safe-area-inset-right, 0px);
  --top-h: 52px; --rail-h: 74px;
  --f: "Rubik", "Heebo", system-ui, sans-serif;
}
.pe-root, .pe-root * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
.pe-root { font-family: var(--f); color: var(--ink); direction: rtl; -webkit-font-smoothing: antialiased; user-select: none; -webkit-user-select: none; }
.pe-root button { font: inherit; color: inherit; background: none; border: 0; padding: 0; cursor: pointer; }
.pe-root button:disabled { opacity: .32; cursor: default; }
.pe-root button:focus-visible, .pe-root [tabindex]:focus-visible { outline: 2px solid var(--pink); outline-offset: 2px; }
.pe-root svg.ic { width: 22px; height: 22px; flex: none; display: block; }

/* ---------- shell grid (mobile portrait default) ---------- */
.pe-root { position: fixed; inset: 0; height: var(--vh, 100dvh); display: grid; grid-template-columns: minmax(0,1fr); grid-template-rows: auto minmax(0, 1fr) auto; grid-template-areas: "top" "stage" "bottom"; background: var(--bg); }
.pe-root .top { grid-area: top; display: flex; align-items: center; gap: 4px; height: calc(var(--top-h) + var(--sat)); padding: var(--sat) calc(8px + var(--sar)) 0 calc(8px + var(--sal)); background: var(--top); position: relative; z-index: 20; }
.pe-root .top-title { display: none; }
.pe-root .top-hist { flex: 1; display: flex; justify-content: center; gap: 2px; }
.pe-root .top-end { display: flex; align-items: center; gap: 2px; }
.pe-root .ib { width: 44px; height: 44px; border-radius: 50%; display: grid; place-items: center; color: var(--ink); transition: background .15s; }
.pe-root .ib:not(:disabled):active, .pe-root .ib.on { background: rgba(255,255,255,.12); }
@media (hover: hover) { .pe-root .ib:not(:disabled):hover { background: rgba(255,255,255,.08); } }
.pe-root .done { height: 38px; min-width: 76px; padding: 0 18px; margin-inline-start: 4px; border-radius: var(--pill); background: var(--grad); color: #1a1a1a; font-weight: 800; font-size: 15px; box-shadow: 0 6px 18px rgba(246,133,137,.25); display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
.pe-root .done.busy span::after { content: "…"; }

.pe-root .rail { grid-area: bottom; display: flex; align-items: stretch; justify-content: space-between; gap: 0; height: calc(var(--rail-h) + var(--sab)); padding: 6px calc(4px + var(--sar)) var(--sab) calc(4px + var(--sal)); background: var(--top); overflow-x: auto; scrollbar-width: none; z-index: 10; }
.pe-root .rail::-webkit-scrollbar { display: none; }
.pe-root .rail button { flex: 1 0 44px; min-width: 44px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 5px; border-radius: 14px; color: var(--ink2); font-size: 11px; font-weight: 600; letter-spacing: -.1px; white-space: nowrap; padding: 0 2px; }
.pe-root .rail button .ic { width: 24px; height: 24px; }
.pe-root .rail button.on { color: var(--ink); background: rgba(255,255,255,.08); }
.pe-root .rail button.on .ic { color: var(--pink); }
.pe-root .rail button:active { background: rgba(255,255,255,.1); }
.pe-root .rail .kbd { display: none; }

.pe-root .panel { grid-area: bottom; display: none; flex-direction: column; background: var(--panel); border-radius: 20px 20px 0 0; padding-bottom: var(--sab); z-index: 12; box-shadow: 0 -10px 30px rgba(0,0,0,.35); min-height: 0; }
.pe-root.tool-on .panel { display: flex; }
.pe-root.tool-on .rail { display: none; }
.pe-root .tp-head { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; height: 48px; padding: 0 calc(10px + var(--sar)) 0 calc(10px + var(--sal)); flex: none; }
.pe-root .tp-title { font-size: 15px; font-weight: 700; text-align: center; color: var(--ink); }
.pe-root .tp-cancel, .pe-root .tp-ok { height: 44px; padding: 0 10px; font-weight: 600; font-size: 15px; border-radius: 12px; }
.pe-root .tp-cancel { justify-self: start; color: var(--ink2); }
.pe-root .tp-ok { justify-self: end; color: var(--pink); font-weight: 800; display: inline-flex; align-items: center; gap: 4px; }
.pe-root .tp-ok .ic { width: 18px; height: 18px; }
.pe-root.live .tp-cancel { visibility: hidden; }
.pe-root .tp-body { padding: 2px calc(12px + var(--sar)) 12px calc(12px + var(--sal)); min-height: 0; overflow-y: auto; scrollbar-width: none; }
.pe-root .tp-body::-webkit-scrollbar { display: none; }
.pe-root .tp-foot { display: none; }

/* ---------- stage ---------- */
.pe-root .stage { grid-area: stage; position: relative; overflow: hidden; touch-action: none; background: radial-gradient(120% 80% at 50% 40%, #191715 0%, var(--bg) 70%); }
.pe-root .photo { position: absolute; left: 0; top: 0; transform-origin: 0 0; will-change: transform; }
.pe-root .photo canvas { position: absolute; inset: 0; width: 100%; height: 100%; display: block; }
.pe-root #pe-cv { border-radius: 4px; box-shadow: 0 20px 60px rgba(0,0,0,.55); }
.pe-root #pe-ink { pointer-events: none; }
.pe-root.crop-mode #pe-ink, .pe-root.crop-mode .objs { display: none; }
.pe-root .objs { position: absolute; inset: 0; }
.pe-root .obj { position: absolute; left: 0; top: 0; transform: translate(-50%, -50%); touch-action: none; cursor: grab; }
.pe-root .obj img { display: block; pointer-events: none; -webkit-user-drag: none; }
.pe-root .obj .t { display: block; white-space: pre; line-height: 1.25; padding: .18em .45em; border-radius: .35em; outline: none; min-width: .6em; cursor: inherit; -webkit-user-select: none; user-select: none; }
.pe-root .obj .t[contenteditable] { cursor: text; -webkit-user-select: text; user-select: text; caret-color: var(--pink); }
.pe-root .obj .t.shadow { text-shadow: 0 .04em .25em rgba(0,0,0,.5); }
.pe-root .obj .t.outline { paint-order: stroke fill; -webkit-text-stroke: .14em var(--stroke); }
.pe-root .obj.dragging { cursor: grabbing; }
.pe-root.draw-mode .obj { pointer-events: none; }
.pe-root .selbox { display: none; position: absolute; inset: -10px; border: 1.5px solid rgba(255,255,255,.95); border-radius: 8px; box-shadow: 0 0 0 1px rgba(0,0,0,.25), inset 0 0 0 1px rgba(0,0,0,.15); pointer-events: none; }
.pe-root .obj.sel .selbox { display: block; }
.pe-root .obj.editing .selbox { border-style: dashed; }
.pe-root .hd { position: absolute; width: 44px; height: 44px; display: grid; place-items: center; pointer-events: auto; touch-action: none; }
.pe-root .hd i { width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; background: #fff; color: #111; box-shadow: 0 2px 8px rgba(0,0,0,.35); }
.pe-root .hd i .ic { width: 15px; height: 15px; }
.pe-root .hd.del { top: -22px; right: -22px; } .pe-root .hd.del i { background: var(--danger); color: #fff; }
.pe-root .hd.sc { bottom: -22px; left: -22px; cursor: nwse-resize; }
.pe-root .obj.editing .hd.sc, .pe-root .obj:not(.sel) .hd { display: none; }

/* crop overlay */
.pe-root .crop-ui { position: absolute; inset: 0; }
.pe-root .crop-rect { position: absolute; border: 1.5px solid #fff; box-shadow: 0 0 0 200vmax rgba(8,7,6,.62); cursor: move; touch-action: none; }
.pe-root .crop-rect .g { position: absolute; background: rgba(255,255,255,.35); pointer-events: none; }
.pe-root .crop-rect .g1, .pe-root .crop-rect .g2 { top: 0; bottom: 0; width: 1px; } .pe-root .crop-rect .g1 { left: 33.33%; } .pe-root .crop-rect .g2 { left: 66.66%; }
.pe-root .crop-rect .g3, .pe-root .crop-rect .g4 { left: 0; right: 0; height: 1px; } .pe-root .crop-rect .g3 { top: 33.33%; } .pe-root .crop-rect .g4 { top: 66.66%; }
.pe-root .crop-rect .h { position: absolute; width: 44px; height: 44px; touch-action: none; }
.pe-root .crop-rect .h::after { content: ""; position: absolute; width: 20px; height: 20px; border: 0 solid #fff; }
.pe-root .crop-rect [data-h=nw] { top: -22px; left: -22px; cursor: nwse-resize; } .pe-root .crop-rect [data-h=nw]::after { top: 19px; left: 19px; border-top-width: 4px; border-left-width: 4px; }
.pe-root .crop-rect [data-h=ne] { top: -22px; right: -22px; cursor: nesw-resize; } .pe-root .crop-rect [data-h=ne]::after { top: 19px; right: 19px; border-top-width: 4px; border-right-width: 4px; }
.pe-root .crop-rect [data-h=sw] { bottom: -22px; left: -22px; cursor: nesw-resize; } .pe-root .crop-rect [data-h=sw]::after { bottom: 19px; left: 19px; border-bottom-width: 4px; border-left-width: 4px; }
.pe-root .crop-rect [data-h=se] { bottom: -22px; right: -22px; cursor: nwse-resize; } .pe-root .crop-rect [data-h=se]::after { bottom: 19px; right: 19px; border-bottom-width: 4px; border-right-width: 4px; }
.pe-root .crop-rect .e::after { width: 22px; height: 4px; border-radius: 2px; background: #fff; }
.pe-root .crop-rect [data-h=n] { top: -22px; left: calc(50% - 22px); cursor: ns-resize; } .pe-root .crop-rect [data-h=n]::after { top: 19px; left: 11px; }
.pe-root .crop-rect [data-h=s] { bottom: -22px; left: calc(50% - 22px); cursor: ns-resize; } .pe-root .crop-rect [data-h=s]::after { bottom: 19px; left: 11px; }
.pe-root .crop-rect [data-h=w] { left: -22px; top: calc(50% - 22px); cursor: ew-resize; } .pe-root .crop-rect [data-h=w]::after { left: 19px; top: 11px; width: 4px; height: 22px; }
.pe-root .crop-rect [data-h=e] { right: -22px; top: calc(50% - 22px); cursor: ew-resize; } .pe-root .crop-rect [data-h=e]::after { right: 19px; top: 11px; width: 4px; height: 22px; }
.pe-root .crop-rect.locked .e { display: none; }
.pe-root .crop-ui.straightening .crop-rect .g { background: rgba(255,255,255,.6); }

.pe-root .guide { position: absolute; background: rgba(246,133,137,.9); pointer-events: none; z-index: 4; display: none; }
.pe-root .guide.gv { width: 1px; top: 0; bottom: 0; } .pe-root .guide.gh { height: 1px; left: 0; right: 0; }
.pe-root .guide.on { display: block; }
.pe-root .orig { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; background: var(--bg); z-index: 8; pointer-events: none; }
.pe-root .orig-tag { position: absolute; top: 12px; left: 50%; transform: translateX(-50%); z-index: 9; height: 30px; padding: 0 14px; display: grid; place-items: center; border-radius: var(--pill); background: rgba(0,0,0,.65); font-size: 13px; font-weight: 700; backdrop-filter: blur(8px); }
.pe-root .zoom-chip { position: absolute; top: 10px; right: 12px; z-index: 6; height: 34px; padding: 0 12px 0 10px; border-radius: var(--pill); background: rgba(20,18,16,.78); backdrop-filter: blur(10px); font-size: 12.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; }
.pe-root .zoom-chip .ic { width: 16px; height: 16px; }
.pe-root .trash { position: absolute; bottom: 18px; left: 50%; width: 56px; height: 56px; margin-left: -28px; border-radius: 50%; display: grid; place-items: center; background: rgba(20,18,16,.7); border: 1.5px solid rgba(255,255,255,.35); backdrop-filter: blur(10px); z-index: 7; transition: transform .15s var(--ease), background .15s; pointer-events: none; }
.pe-root .trash.hot { transform: scale(1.25); background: var(--danger); border-color: var(--danger); }
.pe-root .objbar { position: absolute; bottom: 12px; left: 50%; transform: translateX(-50%); z-index: 7; display: flex; gap: 2px; padding: 4px; border-radius: var(--pill); background: rgba(20,18,16,.86); backdrop-filter: blur(12px); box-shadow: 0 8px 24px rgba(0,0,0,.4); }
.pe-root .objbar button { height: 40px; min-width: 44px; padding: 0 12px; border-radius: var(--pill); display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; }
.pe-root .objbar button .ic { width: 18px; height: 18px; }
.pe-root .objbar button:active { background: rgba(255,255,255,.12); }
.pe-root .objbar .danger { color: #FF8A8D; }
.pe-root .toast { position: absolute; top: 12px; left: 50%; transform: translateX(-50%); z-index: 30; max-width: calc(100% - 32px); padding: 10px 16px; border-radius: 14px; background: rgba(28,25,22,.94); border: 1px solid var(--line2); font-size: 13.5px; font-weight: 600; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,.4); }
.pe-root .side-size { position: absolute; top: 50%; left: calc(8px + var(--sal)); transform: translateY(-50%); z-index: 6; width: 44px; height: min(46%, 240px); display: grid; justify-items: center; touch-action: none; }
.pe-root .ss-track { position: relative; width: 6px; height: 100%; border-radius: 3px; background: linear-gradient(#fff, rgba(255,255,255,.25)); clip-path: polygon(0 0, 100% 0, 66% 100%, 33% 100%); }
.pe-root .side-size .ss-knob { position: absolute; left: 50%; width: 26px; height: 26px; margin: -13px 0 0 -13px; border-radius: 50%; background: #fff; box-shadow: 0 2px 8px rgba(0,0,0,.4); }
.pe-root .side-size { overflow: visible; } .pe-root .ss-track { clip-path: none; background: linear-gradient(rgba(255,255,255,.95), rgba(255,255,255,.3)); }

/* ---------- panel contents ---------- */
.pe-root .row { display: flex; align-items: center; gap: 8px; }
.pe-root .row + .row, .pe-root .dials + .row, .pe-root .hscroll + .row { margin-top: 10px; }
.pe-root .hscroll { display: flex; gap: 8px; overflow-x: auto; scrollbar-width: none; margin: 0 calc(-12px - var(--sal)) 0 calc(-12px - var(--sar)); padding: 2px calc(12px + var(--sar)) 4px calc(12px + var(--sal)); scroll-snap-type: x proximity; }
.pe-root .hscroll::-webkit-scrollbar { display: none; }
.pe-root .chip { flex: none; height: 36px; padding: 0 14px; border-radius: var(--pill); background: var(--surf); border: 1px solid var(--line); font-size: 13.5px; font-weight: 600; color: var(--ink2); display: inline-flex; align-items: center; gap: 6px; scroll-snap-align: start; }
.pe-root .chip.on { background: var(--ink); color: #141210; border-color: var(--ink); }
.pe-root .chip .rb { width: 14px; height: 14px; border: 1.6px solid currentColor; border-radius: 2px; }
.pe-root .sq { flex: none; width: 48px; height: 48px; border-radius: 14px; background: var(--surf); border: 1px solid var(--line); display: grid; place-items: center; color: var(--ink); }
.pe-root .sq.on { background: var(--ink); color: #141210; }
.pe-root .sq:active { background: var(--surf2); }
.pe-root .lbl { font-size: 12px; color: var(--muted); font-weight: 600; }
.pe-root .seg { display: flex; background: var(--surf); border-radius: 14px; padding: 3px; gap: 2px; border: 1px solid var(--line); }
.pe-root .seg button { height: 42px; min-width: 44px; padding: 0 12px; border-radius: 11px; display: inline-flex; align-items: center; gap: 6px; font-size: 13.5px; font-weight: 600; color: var(--ink2); }
.pe-root .seg button.on { background: var(--ink); color: #141210; }

/* tick slider */
.pe-root .tick { position: relative; flex: 1; min-width: 0; height: 58px; touch-action: none; cursor: ew-resize; outline: none; }
.pe-root .tick .tv { position: absolute; top: 0; left: 50%; transform: translateX(-50%); font-size: 12.5px; font-weight: 700; color: var(--ink); font-variant-numeric: tabular-nums; direction: ltr; }
.pe-root .tick .tv.zero { color: var(--muted); }
.pe-root .tick .tw { position: absolute; left: 0; right: 0; bottom: 4px; height: 30px; overflow: hidden; -webkit-mask-image: linear-gradient(90deg, transparent, #000 18%, #000 82%, transparent); mask-image: linear-gradient(90deg, transparent, #000 18%, #000 82%, transparent); direction: ltr; }
.pe-root .tick .ruler { position: absolute; top: 6px; height: 18px; background-image: linear-gradient(90deg, rgba(255,255,255,.55) 1.5px, transparent 1.5px), linear-gradient(90deg, rgba(255,255,255,.28) 1px, transparent 1px); background-size: var(--major) 18px, var(--minor) 10px; background-repeat: repeat-x; background-position: 0 0, 0 4px; }
.pe-root .tick .zero-mark { position: absolute; top: 2px; width: 5px; height: 5px; margin-left: -2px; border-radius: 50%; background: var(--gold); }
.pe-root .tick .fill { position: absolute; top: 13px; height: 4px; background: rgba(246,133,137,.55); border-radius: 2px; }
.pe-root .tick .needle { position: absolute; left: 50%; top: 0; width: 3px; height: 30px; margin-left: -1.5px; border-radius: 2px; background: var(--pink); box-shadow: 0 0 0 3px rgba(246,133,137,.18); }

/* filters */
.pe-root .fstrip { display: flex; gap: 10px; }
.pe-root .fcard { flex: none; width: 70px; display: flex; flex-direction: column; align-items: center; gap: 6px; scroll-snap-align: start; }
.pe-root .fcard .th { width: 70px; height: 86px; border-radius: 12px; overflow: hidden; border: 2px solid transparent; background: #000; transition: border-color .12s; }
.pe-root .fcard canvas { width: 100%; height: 100%; object-fit: cover; display: block; }
.pe-root .fcard span { font-size: 12px; font-weight: 600; color: var(--muted); }
.pe-root .fcard.on .th { border-color: var(--pink); }
.pe-root .fcard.on span { color: var(--ink); }
.pe-root .fcard.frame .th { width: 70px; height: 86px; }

/* adjust dials */
.pe-root .dials { display: flex; justify-content: space-between; gap: 4px; }
.pe-root .dial { flex: 1 0 56px; min-width: 56px; display: flex; flex-direction: column; align-items: center; gap: 5px; font-size: 11.5px; font-weight: 600; color: var(--muted); }
.pe-root .dial .ring { position: relative; width: 46px; height: 46px; border-radius: 50%; display: grid; place-items: center; background: var(--surf); color: var(--ink2); }
.pe-root .dial .ring svg.arc { position: absolute; inset: 0; width: 46px; height: 46px; transform: rotate(-90deg); }
.pe-root .dial .ring .ic { width: 20px; height: 20px; }
.pe-root .dial.on { color: var(--ink); } .pe-root .dial.on .ring { background: var(--ink); color: #141210; }
.pe-root .dial .v { position: absolute; bottom: -4px; right: -6px; min-width: 22px; height: 18px; padding: 0 4px; border-radius: 9px; background: var(--pink); color: #1a1a1a; font-size: 10.5px; font-weight: 800; display: grid; place-items: center; direction: ltr; }

/* colours */
.pe-root .colors { display: flex; gap: 8px; align-items: center; }
.pe-root .cdot { flex: none; width: 34px; height: 34px; border-radius: 50%; border: 2.5px solid rgba(255,255,255,.18); position: relative; scroll-snap-align: start; }
.pe-root .cdot::before { content: ""; position: absolute; inset: -7px; } /* 48px hit area */
.pe-root .cdot.on { border-color: #fff; box-shadow: 0 0 0 3px rgba(246,133,137,.55); }
.pe-root .cdot.custom { background: conic-gradient(#ff5a5f, #ffd93d, #7bd88f, #4db8ff, #9c84c8, #ff5a5f); }
.pe-root .cdot.custom input { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer; }
.pe-root .fontchip { font-size: 16px; padding: 0 16px; }

/* stickers */
.pe-root .stk-tabs { margin-bottom: 8px; }
.pe-root .sgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(64px, 1fr)); gap: 8px; }
.pe-root .sgrid.badges { grid-template-columns: repeat(auto-fill, minmax(104px, 1fr)); }
.pe-root .sgrid button { height: 64px; border-radius: 14px; background: var(--surf); display: grid; place-items: center; padding: 6px; }
.pe-root .sgrid.badges button { height: 78px; }
.pe-root .sgrid button img { max-width: 100%; max-height: 100%; display: block; pointer-events: none; }
.pe-root .sgrid button:active { background: var(--surf2); transform: scale(.96); }
.pe-root[data-tool=stickers] .tp-body { height: min(38vh, 300px); }

/* draw */
.pe-root .sizebar { display: flex; align-items: center; gap: 10px; flex: 1; }
.pe-root .sizebar input[type=range] { flex: 1; accent-color: var(--pink); height: 44px; }
.pe-root .sizedot { flex: none; width: 34px; height: 34px; display: grid; place-items: center; }
.pe-root .sizedot i { display: block; border-radius: 50%; background: #fff; }

/* menu + sheets */
.pe-root .menu { position: fixed; top: calc(var(--top-h) + var(--sat) + 4px); left: calc(10px + var(--sal)); z-index: 40; min-width: 220px; padding: 6px; border-radius: 16px; background: #221F1B; border: 1px solid var(--line2); box-shadow: 0 18px 40px rgba(0,0,0,.5); }
.pe-root .menu button { width: 100%; height: 46px; padding: 0 12px; border-radius: 10px; display: flex; align-items: center; gap: 10px; font-size: 14.5px; font-weight: 600; text-align: right; }
.pe-root .menu button:active, .pe-root .menu button:hover { background: rgba(255,255,255,.07); }
.pe-root .menu .ic { width: 20px; height: 20px; color: var(--ink2); }
.pe-root .sheet-wrap { position: fixed; inset: 0; z-index: 50; background: rgba(0,0,0,.6); display: flex; align-items: flex-end; justify-content: center; backdrop-filter: blur(4px); }
.pe-root .sheet { width: 100%; max-width: 520px; max-height: 92%; overflow: auto; background: #1A1816; border-radius: 22px 22px 0 0; padding: 18px calc(18px + var(--sar)) calc(18px + var(--sab)) calc(18px + var(--sal)); }
.pe-root .sheet h3 { margin: 0 0 4px; font-size: 18px; }
.pe-root .sheet p { margin: 0 0 14px; color: var(--muted); font-size: 13.5px; line-height: 1.5; }
.pe-root .sheet .res { display: block; width: 100%; max-height: 48vh; object-fit: contain; border-radius: 12px; background: #000; margin-bottom: 12px; }
.pe-root .sheet .meta { font-size: 12.5px; color: var(--muted); margin-bottom: 14px; direction: rtl; }
.pe-root .sheet .acts { display: flex; gap: 10px; }
.pe-root .sheet .acts > * { flex: 1; height: 50px; border-radius: 14px; font-weight: 700; font-size: 15px; display: inline-flex; align-items: center; justify-content: center; gap: 8px; text-decoration: none; color: var(--ink); background: var(--surf); }
.pe-root .sheet .acts .pri { background: var(--grad); color: #1a1a1a; }
.pe-root .sheet .acts .dng { background: rgba(255,90,95,.14); color: #FF8A8D; }

.pe-root .desk-intro { display: none; }
.pe-root .kbds { display: none; }

/* ---------- desktop ---------- */
@media (min-width: 900px) and (min-height: 560px) {
  .pe-root { --top-h: 60px; }
  .pe-root { grid-template-columns: 92px 372px minmax(0, 1fr); grid-template-rows: auto minmax(0,1fr); grid-template-areas: "top top top" "rail panel stage"; }
  .pe-root .top { padding: 0 16px; border-bottom: 1px solid var(--line); gap: 8px; }
  .pe-root .top-title { display: flex; align-items: center; gap: 10px; font-size: 15px; }
  .pe-root .top-title .logo { width: 32px; height: 32px; border-radius: 10px; background: var(--grad); color: #1a1a1a; display: grid; place-items: center; }
  .pe-root .top-title .logo .ic { width: 18px; height: 18px; }
  .pe-root .top-hist { justify-content: center; }
  .pe-root .done { height: 42px; min-width: 120px; font-size: 15px; }
  .pe-root .rail { grid-area: rail; flex-direction: column; justify-content: flex-start; height: auto; padding: 12px 10px; gap: 4px; border-left: 1px solid var(--line); overflow-y: auto; }
  .pe-root .rail button { flex: none; height: 66px; font-size: 12px; position: relative; }
  .pe-root .rail .kbd { display: block; position: absolute; top: 5px; left: 7px; font-size: 9.5px; color: var(--muted); font-weight: 700; text-transform: uppercase; opacity: .7; }
  .pe-root .panel, .pe-root.tool-on .panel { grid-area: panel; display: flex; border-radius: 0; box-shadow: none; border-left: 1px solid var(--line); padding: 0; }
  .pe-root.tool-on .rail { display: flex; }
  .pe-root .tp-head { order: 2; height: 72px; padding: 0 16px; border-top: 1px solid var(--line); grid-template-columns: 1fr 1fr; gap: 10px; }
  .pe-root .tp-head .tp-title { display: none; }
  .pe-root .tp-cancel, .pe-root .tp-ok { justify-self: stretch; height: 46px; border-radius: 14px; background: var(--surf); justify-content: center; }
  .pe-root .tp-ok { background: var(--grad); color: #1a1a1a; justify-content: center; }
  .pe-root.live .tp-cancel { display: none; } .pe-root.live .tp-head { grid-template-columns: 1fr; }
  .pe-root:not(.tool-on) .tp-head { display: none; }
  .pe-root .tp-body { order: 1; flex: 1; padding: 20px 20px 24px; }
  .pe-root .tp-body .ph { display: block; margin: 0 0 14px; font-size: 17px; font-weight: 700; }
  .pe-root .hscroll { flex-wrap: wrap; overflow: visible; margin: 0; padding: 0; }
  .pe-root .fstrip { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
  .pe-root .fcard { width: auto; } .pe-root .fcard .th { width: 100%; height: 118px; }
  .pe-root .fcard.frame .th { width: 100%; height: 130px; }
  .pe-root .dials { flex-wrap: wrap; justify-content: flex-start; gap: 10px 6px; }
  .pe-root .row + .row { margin-top: 16px; }
  .pe-root .sgrid { grid-template-columns: repeat(5, 1fr); }
  .pe-root .sgrid.badges { grid-template-columns: repeat(2, 1fr); }
  .pe-root[data-tool=stickers] .tp-body { height: auto; }
  .pe-root .desk-intro { display: block; }
  .pe-root .kbds { display: block; margin-top: 22px; padding: 14px; border-radius: 14px; background: var(--surf); font-size: 12.5px; color: var(--muted); line-height: 1.9; }
  .pe-root .kbds kbd { display: inline-block; min-width: 22px; padding: 0 6px; margin: 0 2px; border-radius: 6px; background: var(--surf2); color: var(--ink2); font: 600 11.5px/20px var(--f); text-align: center; direction: ltr; }
  .pe-root .objbar { bottom: 20px; }
  .pe-root .menu { left: 16px; }
  .pe-root .sheet-wrap { align-items: center; } .pe-root .sheet { border-radius: 22px; }
}
.pe-root .ph { display: none; }
.pe-root .intro-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.pe-root .intro-grid button { height: 84px; border-radius: 16px; background: var(--surf); border: 1px solid var(--line); display: flex; flex-direction: column; align-items: flex-start; justify-content: center; gap: 6px; padding: 0 14px; font-weight: 700; font-size: 14px; text-align: right; }
.pe-root .intro-grid button small { font-weight: 500; font-size: 11.5px; color: var(--muted); }
.pe-root .intro-grid button .ic { color: var(--pink); }
.pe-root .intro-grid button:hover { border-color: var(--line2); background: var(--surf2); }

/* ---------- small phones ---------- */
@media (max-width: 370px) {
  .pe-root { --rail-h: 70px; }
  .pe-root .rail button { font-size: 10.5px; }
  .pe-root .done { min-width: 66px; padding: 0 14px; }
  .pe-root .ib { width: 42px; height: 44px; }
}

/* ---------- phone landscape ---------- */
@media (orientation: landscape) and (max-height: 520px) {
  .pe-root { --top-h: 46px; }
  .pe-root { grid-template-columns: calc(70px + var(--sar)) minmax(0, 1fr) auto; grid-template-rows: auto minmax(0, 1fr); grid-template-areas: "top top top" "rail stage panel"; }
  .pe-root .rail { grid-area: rail; flex-direction: column; justify-content: flex-start; height: auto; padding: 4px 4px calc(4px + var(--sab)) 4px; padding-right: calc(4px + var(--sar)); overflow-y: auto; }
  .pe-root .rail button { flex: none; height: 54px; gap: 3px; font-size: 10.5px; }
  .pe-root .rail button .ic { width: 21px; height: 21px; }
  .pe-root.tool-on .rail { display: flex; }
  .pe-root .panel, .pe-root.tool-on .panel { grid-area: panel; width: calc(320px + var(--sal)); border-radius: 0; padding-left: var(--sal); }
  .pe-root:not(.tool-on) .panel { display: none; }
  .pe-root .tp-head { height: 44px; }
  .pe-root .hscroll { margin: 0 -12px; }
  .pe-root[data-tool=stickers] .tp-body { height: auto; flex: 1; }
}
.pe-root .obj .t:empty::before { content: "הקלידו טקסט…"; opacity: .6; }
.pe-root .row .hscroll { margin: 0; padding: 2px 4px 4px; }

/* ================= rail variants (?rail=a|b|c) — phone portrait only ================= */
.pe-root .rail [data-more] { display: none; }

@media (max-width: 899px) and (orientation: portrait) {
  .pe-root[data-rail] .rail button .ic { width: 25px; height: 25px; }
  .pe-root[data-rail] .rail button { font-size: 12.5px; font-weight: 600; gap: 7px; letter-spacing: 0; }
  .pe-root[data-rail] .rail button.on { background: rgba(255,255,255,.1); }

  /* A — two rows of four */

  /* B — one scrolling row, big tiles, ~5.5 visible, snap + edge fade */
  .pe-root[data-rail=b] .rail { justify-content: flex-start; gap: 4px; height: calc(90px + var(--sab)); padding: 9px 10px calc(9px + var(--sab)); scroll-snap-type: x mandatory; scroll-padding-inline: 10px; overscroll-behavior-x: contain;
    -webkit-mask-image: linear-gradient(to right, transparent 0, #000 64px); mask-image: linear-gradient(to right, transparent 0, #000 64px); } /* RTL: more tools hide on the LEFT */
  .pe-root[data-rail=b] .rail:not(.at-start):not(.at-end) { -webkit-mask-image: linear-gradient(to left, transparent 0, #000 48px, #000 calc(100% - 48px), transparent 100%); mask-image: linear-gradient(to left, transparent 0, #000 48px, #000 calc(100% - 48px), transparent 100%); }
  .pe-root[data-rail=b] .rail.at-end:not(.at-start) { -webkit-mask-image: linear-gradient(to left, transparent 0, #000 48px); mask-image: linear-gradient(to left, transparent 0, #000 48px); }
  .pe-root[data-rail=b] .rail button { flex: 0 0 max(56px, calc((100vw - 20px - 5 * 4px) / 5.4)); min-width: 0; height: 72px; border-radius: 16px; background: rgba(255,255,255,.045); scroll-snap-align: start; }
  .pe-root[data-rail=b] .rail [data-more] { display: none; }

  /* C — 5 primary + עוד */
}
</style>
