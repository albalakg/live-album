<template>
  <Teleport to="body">
    <div class="gs-ui gs-overlay auto-ui" @mousedown.self="close">
      <section ref="dialog" class="gs-dialog auto-dialog" role="dialog" aria-modal="true" aria-labelledby="auto-tables-title">
        <div class="dlg-head">
          <div>
            <h2 id="auto-tables-title">הוספת שולחנות לפי מספר האורחים</h2>
            <p class="gs-dialog-lede">מחשבים כמה מקומות חסרים ומוסיפים שולחנות בשטח פנוי. השולחנות הקיימים לא זזים.</p>
          </div>
          <button class="dlg-close" type="button" aria-label="סגירה" @click="close">×</button>
        </div>

        <template v-if="noGuests">
          <div class="preview">
            <div class="p-main">עוד אין אורחים ברשימה</div>
            <div class="p-sub">
              כדי לחשב כמה שולחנות צריך, קודם מוסיפים אורחים.
              <router-link class="inline-link" to="/event/guests">לניהול האורחים</router-link>
            </div>
          </div>
        </template>

        <template v-else>
          <div class="calc" aria-live="polite">
            <div class="calc-cell">
              <span class="k">אורחים לשיבוץ</span>
              <span class="v">{{ counts.total }}</span>
            </div>
            <div class="calc-cell">
              <span class="k">מקומות קיימים</span>
              <span class="v">{{ plan.existingSeats }}</span>
            </div>
            <div class="calc-cell" :class="plan.missing ? 'miss' : 'ok'">
              <span class="k">{{ plan.missing ? "חסרים" : "יש מקום לכולם" }}</span>
              <span class="v">{{ plan.missing ? plan.missing : "✓" }}</span>
            </div>
          </div>
          <p class="breakdown">מגיעים {{ counts.confirmed }} · אולי {{ counts.maybe }} · ממתינים {{ counts.pending }}</p>

          <div class="sec-title">את מי לספור?</div>
          <label class="gs-check">
            <input type="checkbox" checked disabled />
            <span>מי שאישר הגעה ("מגיע") <span class="cnt">· {{ counts.confirmed }}</span></span>
          </label>
          <label class="gs-check">
            <input v-model="includeMaybe" type="checkbox" />
            <span>לכלול גם את מי שסימן "אולי" <span class="cnt">· {{ counts.maybe }}</span></span>
          </label>
          <label class="gs-check">
            <input v-model="includePending" type="checkbox" />
            <span>לכלול גם מי שעוד לא אישר הגעה <span class="cnt">· {{ counts.pending }}</span></span>
          </label>

          <div class="sec-title">איזה שולחן להוסיף?</div>
          <div class="types" role="radiogroup" aria-label="סוג השולחן">
            <button
              v-for="p in presets"
              :key="p.id"
              type="button"
              role="radio"
              class="type-card"
              :class="{ on: isActive(p) }"
              :aria-checked="isActive(p)"
              @click="pick(p)"
            >
              <span class="mini" aria-hidden="true" v-html="miniSvg(p)"></span>
              <b>{{ p.knight ? "שולחן אבירים" : p.title }}</b>
              <small>{{ p.seats }} מקומות</small>
              <span v-if="recommendedId === p.id" class="rec">{{ board.tables.length ? "הנפוץ במפה" : "ברירת מחדל" }}</span>
            </button>
          </div>
          <p v-if="!activePreset" class="custom-note">סוג מותאם: {{ specName }} של {{ spec.seats }} מקומות</p>
          <div class="custom-seats">
            <span id="auto-seats-label">מקומות בכל שולחן:</span>
            <span class="stepper" role="group" aria-labelledby="auto-seats-label">
              <button type="button" aria-label="פחות מקום" :disabled="spec.seats <= minSeats" @click="step(-1)">−</button>
              <span aria-live="polite">{{ spec.seats }}</span>
              <button type="button" aria-label="עוד מקום" :disabled="spec.seats >= maxSeats" @click="step(1)">+</button>
            </span>
          </div>

          <label class="gs-check buffer">
            <input v-model="buffer" type="checkbox" />
            <span>
              להוסיף רזרבה של 5%
              <small>מקומות פנויים לאורחים שיתווספו ברגע האחרון<template v-if="buffer"> · יעד {{ plan.target }} מקומות</template></small>
            </span>
          </label>

          <div v-if="!plan.missing" class="preview ok">
            <div class="p-main">יש מקום לכולם ✓</div>
            <div class="p-sub">
              {{ plan.existingSeats }} מקומות ל־{{ counts.total }} אורחים<template v-if="plan.existingSeats - counts.total > 0"> · {{ freeWord(plan.existingSeats - counts.total) }}</template>
            </div>
          </div>
          <div v-else class="preview">
            <div class="p-main">יתווספו {{ tablesWord(plan.add) }} · {{ specName }} של {{ spec.seats }} מקומות</div>
            <div class="p-sub">
              {{ rangeText }} · אחרי ההוספה: {{ plan.seatsAfter }} מקומות ל־{{ counts.total }} אורחים<template v-if="plan.spare > 0"> ({{ freeWord(plan.spare, true) }})</template>
            </div>
            <div class="p-place">
              {{ board.tables.length ? "השולחנות החדשים יונחו מתחת לשולחנות הקיימים, בלי לחפוף אותם או את אזורי האולם." : "השולחנות יונחו ברשת מסודרת על המפה הריקה." }}
            </div>
            <div v-if="plan.capped" class="warn-note">אפשר עד {{ maxTables }} שולחנות במפה. יתווספו רק {{ plan.add }}.</div>
            <div v-if="counts.biggestParty > spec.seats" class="warn-note">
              יש הזמנה של {{ counts.biggestParty }} אנשים, יותר מ־{{ spec.seats }} מקומות בשולחן שבחרת. כדאי לבחור שולחן גדול יותר.
            </div>
          </div>

          <label v-if="plan.add > 0" class="gs-check">
            <input v-model="thenSmart" type="checkbox" />
            <span>אחרי ההוספה לפתוח את השיבוץ החכם<small>כדי לשבץ את האורחים בשולחנות, כולל החדשים</small></span>
          </label>
        </template>

        <div class="gs-dialog-actions">
          <button v-if="!noGuests" class="gs-btn gs-btn-deep" type="button" :disabled="plan.add <= 0" @click="confirm">
            {{ plan.add > 0 ? "הוספת " + tablesWord(plan.add) : "יש מקום לכולם" }}
          </button>
          <button class="gs-btn" type="button" @click="close">{{ noGuests ? "סגירה" : "ביטול" }}</button>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, inject } from "vue";
import { SeatingBoard } from "@/helpers/seating/board";
import { MAX_SEATS, MIN_SEATS } from "@/helpers/seating/engine";
import { AutoPlan, countGuests, DEFAULT_SPEC, GuestCounts, MAX_TABLES, mostCommonSpec, planTables, sameSpec, TablePreset, TableSpec, TABLE_PRESETS } from "@/helpers/seating/autoTables";

export default defineComponent({
  name: "SeatingAutoTablesDialog",

  emits: ["close", "apply"],

  setup() {
    const board = inject("seatingBoard") as SeatingBoard;
    return { board };
  },

  data() {
    return {
      spec: { ...DEFAULT_SPEC } as TableSpec,
      includeMaybe: true,
      includePending: true,
      buffer: false,
      thenSmart: false,
      presets: TABLE_PRESETS,
      minSeats: MIN_SEATS,
      maxSeats: MAX_SEATS,
      maxTables: MAX_TABLES,
    };
  },

  computed: {
    counts(): GuestCounts {
      return countGuests(this.board.guests, { includeMaybe: this.includeMaybe, includePending: this.includePending });
    },
    noGuests(): boolean {
      const all = countGuests(this.board.guests);
      return all.confirmed + all.maybe + all.pending === 0;
    },
    plan(): AutoPlan {
      return planTables(this.counts.total, this.board.totalSeats, this.board.tables.length, this.spec.seats, this.buffer);
    },
    activePreset(): TablePreset | null {
      return this.presets.find((p) => sameSpec(p, this.spec)) || null;
    },
    recommendedId(): string | null {
      const p = this.presets.find((x) => sameSpec(x, mostCommonSpec(this.board.tables)));
      return p ? p.id : null;
    },
    specName(): string {
      if (this.spec.knight) return "שולחן אבירים";
      return this.spec.shape === "round" ? "עגול" : "מלבני";
    },
    firstNumber(): number {
      return this.board.nextTableNumber();
    },
    rangeText(): string {
      const a = this.firstNumber;
      return this.plan.add === 1 ? `שולחן ${a}` : `שולחן ${a} עד שולחן ${a + this.plan.add - 1}`;
    },
  },

  created() {
    // start from what the map already uses most (round 10 on an empty map)
    this.spec = mostCommonSpec(this.board.tables);
  },

  mounted() {
    window.addEventListener("keydown", this.onKey);
    (this.$refs.dialog as HTMLElement | undefined)?.querySelector<HTMLElement>(".gs-btn-deep:not(:disabled), .gs-btn")?.focus();
  },
  beforeUnmount() {
    window.removeEventListener("keydown", this.onKey);
  },

  methods: {
    onKey(e: KeyboardEvent) {
      if (e.key === "Escape") this.close();
    },
    close() {
      this.$emit("close");
    },
    isActive(p: TablePreset): boolean {
      return sameSpec(p, this.spec);
    },
    pick(p: TablePreset) {
      this.spec = { shape: p.shape, seats: p.seats, knight: p.knight };
    },
    step(d: number) {
      this.spec = { ...this.spec, seats: Math.max(MIN_SEATS, Math.min(MAX_SEATS, this.spec.seats + d)) };
    },
    tablesWord(n: number): string {
      return n === 1 ? "שולחן אחד" : `${n} שולחנות`;
    },
    freeWord(n: number, short = false): string {
      if (n === 1) return "מקום פנוי אחד";
      return short ? `${n} פנויים` : `${n} מקומות פנויים`;
    },
    confirm() {
      if (this.plan.add <= 0) return;
      this.$emit("apply", { count: this.plan.add, spec: { ...this.spec }, thenSmart: this.thenSmart });
    },
    /** Small static picture of the table type for the cards (generated here, no user input in it). */
    miniSvg(p: TableSpec): string {
      if (p.shape === "round") {
        let chairs = "";
        for (let i = 0; i < p.seats; i++) {
          const a = (i / p.seats) * Math.PI * 2 - Math.PI / 2;
          const a0 = a - (Math.PI / p.seats) * 0.8;
          const a1 = a + (Math.PI / p.seats) * 0.8;
          const R1 = 15;
          const R2 = 19;
          const cx = 32;
          const cy = 24;
          const pt = (r: number, ang: number) => `${(cx + r * Math.cos(ang)).toFixed(2)} ${(cy + r * Math.sin(ang)).toFixed(2)}`;
          chairs += `<path class="mt-chair" d="M${pt(R1, a0)} L${pt(R2, a0)} A${R2} ${R2} 0 0 1 ${pt(R2, a1)} L${pt(R1, a1)} A${R1} ${R1} 0 0 0 ${pt(R1, a0)} Z"/>`;
        }
        return `<svg viewBox="0 0 64 48"><circle class="mt-body" cx="32" cy="24" r="12"/>${chairs}</svg>`;
      }
      const long = p.knight;
      const w = long ? 46 : 28;
      const h = long ? 16 : 22;
      const x = 32 - w / 2;
      const y = 24 - h / 2;
      const nTop = Math.ceil(p.seats * (long ? 0.44 : 0.25));
      const seg = (w - 4) / nTop;
      let chairs = "";
      for (let i = 0; i < nTop; i++) {
        chairs += `<rect class="mt-chair" x="${(x + 2 + i * seg + 1).toFixed(2)}" y="${y - 5}" width="${(seg - 2).toFixed(2)}" height="3.5"/>`;
        chairs += `<rect class="mt-chair" x="${(x + 2 + i * seg + 1).toFixed(2)}" y="${y + h + 1.5}" width="${(seg - 2).toFixed(2)}" height="3.5"/>`;
      }
      chairs += `<rect class="mt-chair" x="${x - 5}" y="${y + 3}" width="3.5" height="${h - 6}"/>`;
      chairs += `<rect class="mt-chair" x="${x + w + 1.5}" y="${y + 3}" width="3.5" height="${h - 6}"/>`;
      return `<svg viewBox="0 0 64 48"><rect class="mt-body" x="${x}" y="${y}" width="${w}" height="${h}" rx="5"/>${chairs}</svg>`;
    },
  },
});
</script>

<style scoped lang="scss">
/* The global `* { color }` reset applies to every element, so each text/icon here sets its own colour:
   dark on the light surfaces, light on the selected (dark) table card. */
.auto-dialog {
  width: min(560px, 100%);
  h2 {
    margin: 0 0 6px;
    font-size: 22px;
    font-weight: 900;
    letter-spacing: -0.02em;
    color: #161310;
  }
}
.dlg-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}
.dlg-close {
  width: 34px;
  height: 34px;
  border-radius: 10px;
  border: 0;
  background: #f1e8da;
  color: #161310;
  font-size: 20px;
  cursor: pointer;
  flex: none;
  &:hover {
    background: #e6d8c2;
    color: #161310;
  }
}
.calc {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  margin: 4px 0 10px;
}
.calc-cell {
  background: #f7f1e8;
  border: 1px solid rgba(22, 19, 16, 0.11);
  border-radius: 14px;
  padding: 10px 12px;
  text-align: center;
  color: #161310;
  .k {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #5e564e;
  }
  .v {
    display: block;
    font-size: 28px;
    font-weight: 900;
    line-height: 1.15;
    color: #161310;
  }
  &.miss {
    background: #fdf0f1;
    border-color: #efc3c7;
    .k,
    .v {
      color: #7d1a25;
    }
  }
  &.ok {
    background: #dff1e5;
    border-color: #b9dcc5;
    .k,
    .v {
      color: #14502f;
    }
  }
}
.breakdown {
  font-size: 13px;
  color: #5e564e;
  margin: 0 0 6px;
}
.sec-title {
  font-size: 13px;
  font-weight: 800;
  margin: 12px 0 6px;
  color: #161310;
}
.gs-check {
  color: #161310;
  input {
    accent-color: #8a6a38;
  }
  small {
    color: #5e564e;
  }
  .cnt {
    color: #5e564e;
    font-weight: 700;
  }
  &.buffer {
    margin-top: 6px;
  }
}
.types {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 8px;
}
.type-card {
  position: relative;
  border: 1.5px solid rgba(22, 19, 16, 0.14);
  background: #fffcfa;
  color: #161310;
  border-radius: 14px;
  padding: 8px 6px;
  cursor: pointer;
  text-align: center;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  font: inherit;
  &:hover {
    background: #f7f1e8;
  }
  &:focus-visible {
    outline: 3px solid #8a6a38;
    outline-offset: 2px;
  }
  b {
    font-size: 13px;
    color: #161310;
  }
  small {
    font-size: 11px;
    color: #5e564e;
  }
  .rec {
    font-size: 10px;
    font-weight: 800;
    color: #6b4b1d;
  }
  .mini {
    display: block;
    width: 64px;
    height: 48px;
    :deep(svg) {
      width: 64px;
      height: 48px;
      display: block;
    }
    :deep(.mt-body) {
      fill: #f4eadb;
      stroke: #5e564e;
      stroke-width: 1.4;
    }
    :deep(.mt-chair) {
      fill: none;
      stroke: #5e564e;
      stroke-width: 1.3;
    }
  }
  /* selected = dark card: everything inside light */
  &.on {
    border-color: #12100e;
    background: #12100e;
    color: #f3eee6;
    b,
    small {
      color: #f3eee6;
    }
    .rec {
      color: #e9c98f;
    }
    .mini :deep(.mt-body) {
      fill: #3a3128;
      stroke: #f3eee6;
    }
    .mini :deep(.mt-chair) {
      stroke: #f3eee6;
    }
    &:hover {
      background: #12100e;
    }
  }
}
.custom-note {
  margin: 8px 0 0;
  font-size: 12px;
  font-weight: 700;
  color: #6b4b1d;
}
.custom-seats {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 8px;
  font-size: 13px;
  color: #161310;
}
.stepper {
  display: inline-flex;
  align-items: center;
  border: 1px solid rgba(22, 19, 16, 0.14);
  border-radius: 999px;
  overflow: hidden;
  background: #fffcfa;
  color: #161310;
  button {
    width: 32px;
    height: 30px;
    border: 0;
    background: #fffcfa;
    color: #161310;
    font-weight: 800;
    cursor: pointer;
    &:hover:not(:disabled) {
      background: #f7f1e8;
      color: #161310;
    }
    &:disabled {
      color: #8a8278;
      cursor: not-allowed;
    }
  }
  span {
    min-width: 30px;
    text-align: center;
    font-weight: 800;
    color: #161310;
  }
}
.preview {
  margin-top: 14px;
  border-radius: 16px;
  padding: 12px 14px;
  background: #f7f1e8;
  border: 1px solid rgba(22, 19, 16, 0.11);
  color: #161310;
  .p-main {
    font-size: 16px;
    font-weight: 900;
    color: #161310;
  }
  .p-sub {
    font-size: 13px;
    color: #5e564e;
    margin-top: 3px;
  }
  .p-place {
    font-size: 12px;
    color: #5e564e;
    margin-top: 6px;
  }
  .inline-link {
    color: #6b4b1d;
    font-weight: 800;
  }
  &.ok {
    background: #dff1e5;
    border-color: #b9dcc5;
    .p-main,
    .p-sub {
      color: #14502f;
    }
  }
}
.warn-note {
  margin-top: 8px;
  font-size: 13px;
  font-weight: 700;
  padding: 8px 10px;
  border-radius: 12px;
  background: #fdf6e8;
  border: 1px solid #e3c78f;
  color: #5c4210;
}
@media (max-width: 520px) {
  .types {
    grid-template-columns: repeat(2, 1fr);
  }
  .calc-cell .v {
    font-size: 24px;
  }
}
</style>
