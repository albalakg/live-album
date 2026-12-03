<template>
  <Teleport to="body">
    <div class="gs-ui gs-overlay" @mousedown.self="close">
      <section class="gs-dialog layout-dialog" role="dialog" aria-modal="true" aria-label="ייבוא מפת אולם מתמונה">
        <!-- pick -->
        <template v-if="phase === 'pick'">
          <h2>ייבוא מפת אולם מתמונה</h2>
          <p class="gs-dialog-lede">מעלים צילום או שרטוט של תוכנית האולם, וה-AI בונה ממנו שולחנות, רחבה, במה וכניסות. שום דבר לא משתנה במפה עד שתאשרו.</p>
          <label
            class="drop"
            :class="{ over: dragOver }"
            @dragover.prevent="dragOver = true"
            @dragleave.prevent="dragOver = false"
            @drop.prevent="onDrop"
          >
            <input ref="file" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="onPick" />
            <svg class="drop-icon" viewBox="0 0 24 24" width="34" height="34" aria-hidden="true">
              <path d="M4 16v3h16v-3M12 4v11M7.5 8.5 12 4l4.5 4.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <b>{{ file ? file.name : "בחירת תמונה" }}</b>
            <span>JPG, PNG או WebP, עד 8MB. אפשר גם לגרור לכאן</span>
          </label>
          <img v-if="previewUrl" :src="previewUrl" class="thumb" alt="התמונה שנבחרה" />
          <div class="gs-field hint-field">
            <label class="gs-label" for="layout-hint">הערה ל-AI (רשות)</label>
            <input id="layout-hint" v-model="hint" class="gs-input" maxlength="300" placeholder="לדוגמה: כל שולחן עגול הוא 12 מקומות" />
          </div>
          <p v-if="error" class="note warn" role="alert">{{ error }}</p>
          <div class="gs-dialog-actions">
            <button class="gs-btn gs-btn-gold" type="button" :disabled="!file" @click="analyze">ניתוח התמונה</button>
            <button class="gs-btn" type="button" @click="close">ביטול</button>
          </div>
        </template>

        <!-- running -->
        <div v-else-if="phase === 'running'" class="running" aria-live="polite">
          <span class="spinner" aria-hidden="true"></span>
          <h2>קוראים את תוכנית האולם…</h2>
          <p class="gs-dialog-lede">מזהים שולחנות, כסאות ואזורים. זה לוקח בדרך כלל כמה שניות.</p>
        </div>

        <!-- preview -->
        <template v-else-if="phase === 'preview' && result">
          <h2>זה מה שמצאנו בתמונה</h2>
          <p class="gs-dialog-lede">{{ result.summary || "בדקו את המפה, ואם היא נראית נכון החילו אותה. אחר כך אפשר להזיז ולשנות הכל." }}</p>
          <div class="sum-grid">
            <div class="sum"><strong>{{ result.stats.tables }}</strong><span>שולחנות</span></div>
            <div class="sum"><strong>{{ result.stats.seats }}</strong><span>מקומות</span></div>
            <div class="sum"><strong>{{ result.stats.fixtures }}</strong><span>אזורים באולם</span></div>
            <div class="sum"><strong>{{ confidenceLabel }}</strong><span>רמת ודאות</span></div>
          </div>
          <div class="layout-compare">
            <figure v-if="previewUrl">
              <img :src="previewUrl" alt="התמונה המקורית" />
              <figcaption>התמונה</figcaption>
            </figure>
            <figure>
              <svg class="mini-map" :viewBox="viewBox" role="img" aria-label="תצוגה מקדימה של המפה">
                <rect v-for="f in result.fixtures" :key="f.id" :x="f.x" :y="f.y" :width="f.w" :height="f.h" rx="14" class="mm-fx" :class="'k-' + f.kind" />
                <text v-for="f in result.fixtures" :key="f.id + 't'" :x="f.x + f.w / 2" :y="f.y + f.h / 2" class="mm-fx-label">{{ f.label }}</text>
                <g v-for="t in result.tables" :key="t.key" :transform="`rotate(${t.rot || 0} ${t.x + t.w / 2} ${t.y + t.h / 2})`">
                  <ellipse v-if="t.shape === 'round'" :cx="t.x + t.w / 2" :cy="t.y + t.h / 2" :rx="t.w / 2 - 14" :ry="t.h / 2 - 14" class="mm-table" />
                  <rect v-else :x="t.x + 14" :y="t.y + 14" :width="t.w - 28" :height="t.h - 28" rx="10" class="mm-table" />
                </g>
                <text v-for="t in result.tables" :key="t.key + 't'" :x="t.x + t.w / 2" :y="t.y + t.h / 2" class="mm-label">{{ shortLabel(t.label) }}</text>
                <text v-for="t in result.tables" :key="t.key + 's'" :x="t.x + t.w / 2" :y="t.y + t.h / 2 + 30" class="mm-seats">{{ t.seats }}</text>
              </svg>
              <figcaption>המפה שתיווצר</figcaption>
            </figure>
          </div>
          <p v-if="result.stats.seats_guessed" class="note cost">
            ב-{{ result.stats.seats_guessed }} שולחנות לא ראינו כמה כסאות יש, ולכן שמנו מספר משוער. אפשר לשנות אחרי ההחלה.
          </p>
          <div v-if="hasPlan" class="modes" role="radiogroup" aria-label="איך להחיל">
            <label class="gs-check"><input v-model="mode" type="radio" value="replace" /><span>להחליף את המפה הנוכחית<small>{{ seatedNote }}</small></span></label>
            <label class="gs-check"><input v-model="mode" type="radio" value="add" /><span>להוסיף ליד המפה הקיימת<small>השולחנות הקיימים וההושבה נשארים</small></span></label>
          </div>
          <p class="ai-meta">
            <span>{{ result.ai.model }}</span>
            <span>{{ (result.ai.latency_ms / 1000).toFixed(1) }} שניות</span>
            <span>עלות ₪{{ (result.ai.cost_usd * usdToIls).toFixed(3) }}</span>
          </p>
          <div class="gs-dialog-actions">
            <button class="gs-btn gs-btn-deep" type="button" @click="apply">החלה על המפה</button>
            <button class="gs-btn" type="button" @click="reset">תמונה אחרת</button>
            <button class="gs-btn gs-btn-ghost" type="button" @click="close">ביטול</button>
          </div>
        </template>
      </section>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, inject, PropType } from "vue";
import { seatingApi } from "@/helpers/seating/api";
import { SeatingBoard } from "@/helpers/seating/board";
import { apiError } from "@/helpers/seating/labels";
import { LayoutImportResult } from "@/helpers/seating/types";

const MAX_BYTES = 8 * 1024 * 1024;

export default defineComponent({
  name: "SeatingLayoutImportDialog",

  props: {
    eventId: { type: Number, required: true },
    usdToIls: { type: Number as PropType<number>, default: 3.7 },
  },

  emits: ["close", "apply"],

  setup() {
    const board = inject("seatingBoard") as SeatingBoard;
    return { board };
  },

  data() {
    return {
      phase: "pick" as "pick" | "running" | "preview",
      file: null as File | null,
      previewUrl: "",
      hint: "",
      error: "",
      dragOver: false,
      result: null as LayoutImportResult | null,
      mode: "replace" as "replace" | "add",
    };
  },

  computed: {
    hasPlan(): boolean {
      return this.board.tables.length > 0 || this.board.fixtures.length > 0;
    },
    seatedCount(): number {
      return Object.keys(this.board.seats).length;
    },
    seatedNote(): string {
      return this.seatedCount ? `${this.seatedCount} אורחים שכבר יושבים יחזרו לרשימה. אפשר לבטל עם "ביטול" בסרגל` : "השולחנות והאזורים הנוכחיים יוחלפו";
    },
    confidenceLabel(): string {
      return { high: "גבוהה", medium: "בינונית", low: "נמוכה" }[this.result?.confidence || "medium"];
    },
    viewBox(): string {
      const r = this.result;
      if (!r) return "0 0 100 100";
      const boxes = [...r.tables, ...r.fixtures];
      const minX = Math.min(...boxes.map((b) => b.x)) - 40;
      const minY = Math.min(...boxes.map((b) => b.y)) - 40;
      const maxX = Math.max(...boxes.map((b) => b.x + b.w)) + 40;
      const maxY = Math.max(...boxes.map((b) => b.y + b.h)) + 40;
      return `${minX} ${minY} ${maxX - minX} ${maxY - minY}`;
    },
  },

  mounted() {
    window.addEventListener("keydown", this.onKey);
  },

  beforeUnmount() {
    window.removeEventListener("keydown", this.onKey);
    if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
  },

  methods: {
    onKey(e: KeyboardEvent) {
      if (e.key === "Escape") this.close();
    },
    shortLabel(label: string): string {
      return label.replace(/^שולחן\s*/, "") || label;
    },
    setFile(f: File | null | undefined) {
      this.error = "";
      if (!f) return;
      if (!["image/jpeg", "image/png", "image/webp"].includes(f.type)) {
        this.error = "אפשר להעלות רק JPG, PNG או WebP";
        return;
      }
      if (f.size > MAX_BYTES) {
        this.error = "התמונה גדולה מ-8MB. נסו לצלם שוב או להקטין אותה";
        return;
      }
      if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
      this.file = f;
      this.previewUrl = URL.createObjectURL(f);
    },
    onPick(e: Event) {
      this.setFile((e.target as HTMLInputElement).files?.[0]);
    },
    onDrop(e: DragEvent) {
      this.dragOver = false;
      this.setFile(e.dataTransfer?.files?.[0]);
    },
    async analyze() {
      if (!this.file) return;
      this.phase = "running";
      this.error = "";
      try {
        this.result = await seatingApi.layoutFromImage(this.eventId, this.file, this.hint);
        this.mode = "replace";
        this.phase = "preview";
      } catch (err) {
        this.error = apiError(err, "לא הצלחנו לקרוא את התמונה. נסו שוב, או תמונה ברורה יותר");
        this.phase = "pick";
      }
    },
    apply() {
      if (!this.result) return;
      if (this.mode === "replace" && this.seatedCount > 0) {
        const ok = window.confirm(`להחליף את המפה? ${this.seatedCount} אורחים שכבר יושבים יחזרו לרשימת הממתינים. אפשר לבטל אחר כך עם "ביטול".`);
        if (!ok) return;
      }
      this.$emit("apply", { tables: this.result.tables, fixtures: this.result.fixtures, mode: this.hasPlan ? this.mode : "replace" });
    },
    reset() {
      this.result = null;
      this.phase = "pick";
    },
    close() {
      if (this.phase === "running") return;
      this.$emit("close");
    },
  },
});
</script>

<style lang="scss" scoped>
.layout-dialog {
  width: min(760px, 100%);
}
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
}
.drop {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 22px 14px;
  border: 2px dashed rgba(201, 163, 106, 0.7);
  border-radius: 18px;
  background: #fbf7f0;
  color: #161310;
  cursor: pointer;
  text-align: center;
  b {
    font-size: 15px;
    color: #161310;
  }
  span {
    font-size: 12px;
    color: #5e564e;
  }
  &.over,
  &:hover,
  &:focus-within {
    background: #f6ecd8;
    border-color: #a8803f;
  }
}
.drop-icon {
  color: #6b4f1f;
}
.thumb {
  display: block;
  max-height: 160px;
  max-width: 100%;
  margin: 10px auto 0;
  border-radius: 12px;
  border: 1px solid rgba(22, 19, 16, 0.12);
}
.hint-field {
  margin-top: 12px;
}
.gs-input {
  width: 100%;
  height: 40px;
  border-radius: 12px;
  border: 1px solid rgba(22, 19, 16, 0.18);
  background: #ffffff;
  color: #161310;
  padding: 0 12px;
  font: inherit;
}
.running {
  text-align: center;
  padding: 30px 10px;
}
.spinner {
  display: inline-block;
  width: 44px;
  height: 44px;
  border-radius: 50%;
  border: 4px solid #e8e0d4;
  border-top-color: #c9a36a;
  animation: spin 0.9s linear infinite;
  margin-bottom: 10px;
}
@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
@media (prefers-reduced-motion: reduce) {
  .spinner {
    animation-duration: 3s;
  }
}
.sum-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 8px;
}
.sum {
  border: 1px solid rgba(22, 19, 16, 0.11);
  border-radius: 14px;
  padding: 10px;
  strong {
    display: block;
    font-size: 20px;
    font-weight: 900;
    color: #161310;
  }
  span {
    font-size: 12px;
    color: #5e564e;
    font-weight: 700;
  }
}
.layout-compare {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 10px;
  margin-top: 12px;
  figure {
    margin: 0;
    border: 1px solid rgba(22, 19, 16, 0.11);
    border-radius: 14px;
    padding: 6px;
    background: #ffffff;
    display: flex;
    flex-direction: column;
    min-width: 0;
  }
  img {
    width: 100%;
    max-height: 300px;
    object-fit: contain;
    border-radius: 10px;
    flex: 1;
  }
  figcaption {
    font-size: 12px;
    color: #5e564e;
    text-align: center;
    margin-top: 4px;
  }
}
.mini-map {
  display: block;
  width: 100%;
  min-width: 0;
  height: 300px;
  background: #faf6ef;
  border-radius: 10px;
}
.mm-table {
  fill: #ffffff;
  stroke: #6b4f1f;
  stroke-width: 4;
}
.mm-fx {
  fill: #ece4d8;
  stroke: #8a7a66;
  stroke-width: 3;
  &.k-dance {
    fill: #efe2c6;
  }
  &.k-stage,
  &.k-chuppah {
    fill: #e7dccd;
  }
  &.k-door {
    fill: #dfe9e2;
  }
}
.mm-label {
  fill: #161310;
  font-size: 38px;
  font-weight: 800;
  text-anchor: middle;
  dominant-baseline: middle;
}
.mm-seats {
  fill: #5e564e;
  font-size: 24px;
  text-anchor: middle;
  dominant-baseline: middle;
}
.mm-fx-label {
  fill: #3b342d;
  font-size: 30px;
  font-weight: 700;
  text-anchor: middle;
  dominant-baseline: middle;
}
.modes {
  margin-top: 10px;
}
.note {
  font-size: 13px;
  border-radius: 14px;
  padding: 10px 12px;
  margin: 10px 0;
  &.cost {
    background: #f7f1e8;
    border: 1px solid rgba(201, 163, 106, 0.4);
    color: #161310;
  }
  &.warn {
    background: #fdf0f1;
    color: #7d1a25;
  }
}
.ai-meta {
  margin: 8px 0 0;
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  font-size: 12px;
  color: #5e564e;
  span {
    color: #5e564e;
  }
}
@media (max-width: 700px) {
  .layout-compare {
    grid-template-columns: 1fr;
  }
  .sum-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}
</style>
