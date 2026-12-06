<template>
  <div>
    <div class="cb">
      <div v-for="row in rows" :key="String(row.id)" class="cb-row">
        <div class="cb-name">
          <i class="dot" :style="{ background: row.color }" />
          {{ row.name }}
        </div>
        <div class="cb-track" aria-hidden="true">
          <div
            class="cb-bar"
            :style="{
              width: (row.reserve ? 0 : barWidth(row)) + '%',
              borderColor: row.color,
              '--c': row.color,
            }"
          >
            <span
              v-if="segPct(row, 'paid') > 0"
              class="seg seg-paid"
              :style="{ width: segPct(row, 'paid') + '%' }"
            />
            <span
              v-if="segPct(row, 'agreed') > 0"
              class="seg seg-agreed"
              :style="{ width: segPct(row, 'agreed') + '%' }"
            />
            <span
              v-if="segPct(row, 'open') > 0"
              class="seg seg-open"
              :style="{ width: segPct(row, 'open') + '%' }"
            />
          </div>
          <span class="cb-mark" style="inset-inline-start: 80%" />
        </div>
        <div class="cb-vals">
          <span
            ><b><IlsText :value="row.expected" /></b> מתוך <IlsText :value="row.planned"
          /></span>
          <span v-if="row.reserve" class="dv dv-n">מוקצה <IlsText :value="row.planned" /></span>
          <span v-else-if="row.expected - row.planned > 0" class="dv dv-over">
            <span v-html="ICONS.warn" /> חריגה <IlsText :value="row.expected - row.planned" />
          </span>
          <span v-else-if="row.expected - row.planned < 0" class="dv dv-ok">
            <span v-html="ICONS.check" /> חיסכון <IlsText :value="row.planned - row.expected" />
          </span>
          <span v-else class="dv dv-n">לפי התכנון</span>
        </div>
      </div>
    </div>
    <ul class="legend legend-inline">
      <li><i class="sw sw-paid" />שולם</li>
      <li><i class="sw sw-agreed" />סגור, טרם שולם</li>
      <li><i class="sw sw-open" />הצעה או רעיון</li>
      <li><i class="sw sw-mark" />התכנון המקורי (100%)</li>
    </ul>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType } from "vue";
import type { BudgetStateResponse } from "@/helpers/budget/types";
import { categoryBreakdownFull, type CatBreakdownRow } from "@/helpers/budget/money";
import { ICONS } from "@/helpers/budget/constants";
import IlsText from "@/helpers/budget/IlsText.vue";

export default defineComponent({
  name: "BudgetCatBars",
  components: { IlsText },
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
  },
  setup(props) {
    const rows = computed(() => categoryBreakdownFull(props.state));
    const barWidth = (row: CatBreakdownRow) => {
      const plan = Math.max(row.planned, 1);
      return Math.min(100, (row.expected / plan) * 80);
    };
    const segPct = (row: CatBreakdownRow, kind: "paid" | "agreed" | "open") => {
      const tot = Math.max(row.paid + row.agreedUnpaid + row.open, 1);
      if (kind === "paid") return (row.paid / tot) * 100;
      if (kind === "agreed") return (row.agreedUnpaid / tot) * 100;
      return (row.open / tot) * 100;
    };
    return { rows, barWidth, segPct, ICONS };
  },
});
</script>
