<template>
  <div v-if="!cols.length" class="empty">עוד אין תשלומים מתוזמנים.</div>
  <div v-else>
    <div class="chart-scroll">
      <svg
        :viewBox="`0 0 ${W} ${H}`"
        class="cf"
        role="img"
        aria-label="תזרים תשלומים לפי חודש, ומתנות צפויות"
      >
        <line
          v-for="f in [0.5, 1]"
          :key="'g' + f"
          x1="8"
          :x2="W - padR"
          :y1="top + ch - ch * f"
          :y2="top + ch - ch * f"
          class="grid"
        />
        <line x1="8" :x2="W - padR" :y1="top + ch" :y2="top + ch" class="axis" />

        <template v-for="(c, i) in cols" :key="c.key">
          <template v-for="part in stacked(c, i)" :key="c.key + part.cls">
            <rect
              :x="part.x"
              :y="part.y"
              :width="bw"
              :height="part.h"
              rx="4"
              :class="part.cls"
            />
          </template>
          <text
            v-if="c.paid + c.overdue + c.up > 0"
            :x="cx(i)"
            :y="topY(c) - 7"
            text-anchor="middle"
            class="v"
          >
            {{ labelAmt(c.paid + c.overdue + c.up) }}
          </text>
          <text :x="cx(i)" :y="H - 24" text-anchor="middle" class="m">{{ monthLabel(c.key) }}</text>
          <text :x="cx(i)" :y="H - 9" text-anchor="middle" class="y">{{ yearLabel(c.key) }}</text>
          <template v-if="c.key === eventKey">
            <line
              :x1="cx(i)"
              :x2="cx(i)"
              :y1="top - 6"
              :y2="top + ch"
              class="evline"
            />
            <text :x="cx(i)" y="12" text-anchor="middle" class="ev-l">יום האירוע</text>
          </template>
        </template>

        <line
          :x1="ix + step / 2"
          :x2="ix + step / 2"
          :y1="top"
          :y2="top + ch + 8"
          class="sepline"
        />
        <rect
          :x="ix - bw / 2"
          :y="top + ch - sy(incShown)"
          :width="bw"
          :height="sy(incShown)"
          rx="4"
          class="m-inc"
        />
        <text :x="ix" :y="top + ch - sy(incShown) - 7" text-anchor="middle" class="v">
          {{ labelAmt(Math.round(incShown / 1000) * 1000 || incShown) }}
        </text>
        <text :x="ix" :y="H - 24" text-anchor="middle" class="m">מתנות</text>
        <text :x="ix" :y="H - 9" text-anchor="middle" class="y">{{ giftSub }}</text>
      </svg>
    </div>
    <ul class="legend legend-inline">
      <li><i class="sw sw-paid2" />שולם</li>
      <li><i class="sw sw-over" />באיחור</li>
      <li><i class="sw sw-up" />צפוי לתשלום</li>
      <li><i class="sw sw-inc" />מתנות מהאורחים</li>
    </ul>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType } from "vue";
import type { BudgetStateResponse } from "@/helpers/budget/types";
import {
  cashflowMonths,
  dparse,
  eventPassed,
  MON,
  num,
  type CashflowMonth,
} from "@/helpers/budget/money";

export default defineComponent({
  name: "BudgetCashflow",
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
    giftTotal: { type: Number, default: 0 },
    giftReceived: { type: Number, default: 0 },
  },
  setup(props) {
    const W = 760;
    const H = 290;
    const padR = 16;
    const top = 34;
    const bot = 44;
    const cols = computed(() => cashflowMonths(props.state));
    const after = computed(() => eventPassed(props.state.event.starts_at));
    const incShown = computed(() => (after.value ? props.giftReceived : props.giftTotal));
    const giftSub = computed(() => (after.value ? "התקבל" : "צפי"));
    const eventKey = computed(() => (props.state.event.starts_at || "").slice(0, 7));
    const n = computed(() => cols.value.length + 1);
    const step = computed(() => (W - padR - 8) / Math.max(n.value, 1));
    const bw = computed(() => Math.min(46, step.value * 0.62));
    const ch = H - top - bot;
    const max = computed(() =>
      Math.max(...cols.value.map((c) => c.paid + c.overdue + c.up), incShown.value, 1)
    );
    const sy = (v: number) => (v / max.value) * ch;
    const cx = (i: number) => W - padR - step.value * (i + 0.5);
    const ix = computed(() => W - padR - step.value * (cols.value.length + 0.5));
    const topY = (c: CashflowMonth) => top + ch - sy(c.paid + c.overdue + c.up);
    const stacked = (c: CashflowMonth, i: number) => {
      const x = cx(i) - bw.value / 2;
      let yy = top + ch;
      const parts: { x: number; y: number; h: number; cls: string }[] = [];
      for (const [v, cls] of [
        [c.paid, "m-paid"],
        [c.overdue, "m-over"],
        [c.up, "m-up"],
      ] as [number, string][]) {
        if (v > 0) {
          const h = sy(v);
          yy -= h;
          parts.push({ x, y: yy, h, cls });
        }
      }
      return parts;
    };
    const monthLabel = (key: string) => MON[dparse(key + "-01").getMonth()];
    const yearLabel = (key: string) => String(dparse(key + "-01").getFullYear()).slice(2);
    const labelAmt = (v: number) => num(v / 1000 >= 10 ? Math.round(v / 1000) * 1000 : v);
    return {
      W,
      H,
      padR,
      top,
      ch,
      cols,
      bw,
      step,
      ix,
      incShown,
      giftSub,
      eventKey,
      sy,
      cx,
      topY,
      stacked,
      monthLabel,
      yearLabel,
      labelAmt,
    };
  },
});
</script>
