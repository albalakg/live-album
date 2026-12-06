<template>
  <div class="donut-wrap">
    <svg
      viewBox="0 0 180 180"
      class="donut"
      role="img"
      aria-label="חלוקת ההוצאות הצפויות לפי קטגוריה"
    >
      <circle
        v-for="(arc, i) in arcs"
        :key="i"
        cx="90"
        cy="90"
        r="70"
        fill="none"
        :stroke="arc.color"
        stroke-width="24"
        :stroke-dasharray="arc.dash"
        :stroke-dashoffset="arc.offset"
        transform="rotate(-90 90 90)"
      />
      <text x="90" y="84" text-anchor="middle" class="d-top">צפי הוצאות</text>
      <text x="90" y="106" text-anchor="middle" class="d-val">{{ num(total) }} ₪</text>
    </svg>
    <ul v-if="cats.length" class="legend legend-col">
      <li v-for="c in cats" :key="c.name">
        <i class="dot" :style="{ background: c.color }" />
        <span class="lg-n">{{ c.name }}</span>
        <span class="lg-v">{{ Math.round((c.expected / denom) * 100) }}%</span>
      </li>
    </ul>
    <p v-else class="hint empty-chart">עדיין אין הוצאות צפויות להצגה</p>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType } from "vue";
import type { BudgetStateResponse } from "@/helpers/budget/types";
import { categoryBreakdownFull, num } from "@/helpers/budget/money";

export default defineComponent({
  name: "BudgetDonut",
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
  },
  setup(props) {
    const cats = computed(() =>
      categoryBreakdownFull(props.state).filter((c) => c.expected > 0 && !c.reserve)
    );
    const total = computed(() => cats.value.reduce((a, c) => a + c.expected, 0));
    const denom = computed(() => total.value || 1);
    const arcs = computed(() => {
      const R = 70;
      const C = 2 * Math.PI * R;
      let off = 0;
      return cats.value.map((c) => {
        const len = (c.expected / denom.value) * C;
        const gap = Math.min(3, len * 0.2);
        const draw = Math.max(len - gap, 0.5);
        const el = {
          color: c.color,
          dash: `${draw} ${C - draw}`,
          offset: -off,
        };
        off += len;
        return el;
      });
    });
    return { cats, total, denom, arcs, num };
  },
});
</script>
