<template>
  <div>
    <div class="chart-scroll">
      <svg
        :viewBox="`0 0 ${W} ${H}`"
        class="cf fcc"
        role="img"
        aria-label="מאזן צפוי לפי מספר אורחים בשלושה תרחישים"
      >
        <template v-for="v in yTicks" :key="'yt' + v">
          <line :x1="L" :x2="W - Rr" :y1="Y(v)" :y2="Y(v)" class="grid" />
          <text :x="L - 8" :y="Y(v) + 4" text-anchor="end" class="m">
            {{ v < 0 ? "−" : "" }}{{ num(Math.abs(v) / 1000) }}K
          </text>
        </template>
        <line :x1="L" :x2="W - Rr" :y1="Y(0)" :y2="Y(0)" class="zero" />
        <text :x="W - Rr" :y="Y(0) - 6" text-anchor="end" class="zl">נקודת איזון</text>
        <text
          v-for="g in xTicks"
          :key="'xt' + g"
          :x="X(g)"
          :y="H - 22"
          text-anchor="middle"
          class="m"
        >
          {{ g }}
        </text>
        <text :x="W / 2" :y="H - 6" text-anchor="middle" class="y">אורחים שמגיעים</text>
        <polyline
          v-for="s in series"
          :key="s.cls"
          fill="none"
          :class="['line', s.cls]"
          :points="s.points"
        />
        <text
          v-for="s in series"
          :key="s.cls + 't'"
          :x="X(x1) + 6"
          :y="Y(s.last) - 8"
          text-anchor="start"
          :class="['ln', s.cls + '-t']"
        >
          {{ s.label }}
        </text>
        <line :x1="X(guests)" :x2="X(guests)" :y1="T" :y2="H - B" class="curline" />
        <circle :cx="X(guests)" :cy="Y(curNet)" r="7" class="curdot" />
      </svg>
    </div>
    <ul class="legend legend-inline">
      <li><i class="sw sw-s-cons" />שמרני (−20%)</li>
      <li><i class="sw sw-s-exp" />צפוי</li>
      <li><i class="sw sw-s-opt" />אופטימי (+20%)</li>
      <li><i class="sw sw-dot" />ההנחות שלכם</li>
    </ul>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType } from "vue";
import { fcNet, num, type ForecastModelBase } from "@/helpers/budget/money";

export default defineComponent({
  name: "BudgetForecastChart",
  props: {
    model: { type: Object as PropType<ForecastModelBase>, required: true },
    guests: { type: Number, required: true },
    gift: { type: Number, required: true },
    partic: { type: Number, required: true },
  },
  setup(props) {
    const W = 760;
    const H = 320;
    const L = 64;
    const Rr = 18;
    const T = 20;
    const B = 44;
    const x0 = 60;
    const x1 = 320;
    const pts = (gift: number) => {
      const a: [number, number][] = [];
      for (let g = x0; g <= x1; g += 10) a.push([g, fcNet(props.model, g, gift, props.partic).net]);
      return a;
    };
    const sc = computed(() => [
      { label: "שמרני", gift: props.gift * 0.8, cls: "s-cons" },
      { label: "צפוי", gift: props.gift, cls: "s-exp" },
      { label: "אופטימי", gift: props.gift * 1.2, cls: "s-opt" },
    ]);
    const all = computed(() => sc.value.flatMap((s) => pts(s.gift).map((p) => p[1])).concat([0]));
    const mn = computed(() => Math.min(...all.value));
    const mx = computed(() => Math.max(...all.value));
    const pad = computed(() => (mx.value - mn.value) * 0.08 || 1000);
    const X = (g: number) => W - Rr - ((g - x0) / (x1 - x0)) * (W - L - Rr);
    const Y = (v: number) =>
      T + (1 - (v - (mn.value - pad.value)) / (mx.value - mn.value + 2 * pad.value)) * (H - T - B);
    const step = computed(() =>
      Math.max(10000, Math.ceil((mx.value - mn.value) / 5 / 10000) * 10000)
    );
    const yTicks = computed(() => {
      const out: number[] = [];
      for (
        let v = Math.ceil((mn.value - pad.value) / step.value) * step.value;
        v <= mx.value + pad.value;
        v += step.value
      )
        out.push(v);
      return out;
    });
    const xTicks = computed(() => {
      const out: number[] = [];
      for (let g = 60; g <= 320; g += 50) out.push(g);
      return out;
    });
    const series = computed(() =>
      sc.value.map((s) => {
        const p = pts(s.gift);
        return {
          label: s.label,
          cls: s.cls,
          points: p.map((q) => `${X(q[0])},${Y(q[1])}`).join(" "),
          last: p[p.length - 1][1],
        };
      })
    );
    const curNet = computed(
      () => fcNet(props.model, props.guests, props.gift, props.partic).net
    );
    return {
      W,
      H,
      L,
      Rr,
      T,
      B,
      x1,
      X,
      Y,
      yTicks,
      xTicks,
      series,
      curNet,
      num,
    };
  },
});
</script>
