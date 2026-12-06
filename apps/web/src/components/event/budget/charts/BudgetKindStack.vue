<template>
  <div>
    <div v-if="total" class="stack" role="img" aria-label="התפלגות לפי אמצעי תשלום">
      <span
        v-for="k in kinds"
        :key="k.kind"
        :style="{ width: (k.amount / total) * 100 + '%', background: k.color }"
      />
    </div>
    <ul class="legend legend-col">
      <li v-if="!kinds.length" class="empty">עוד לא התקבלו מתנות.</li>
      <li v-for="k in kinds" :key="k.kind">
        <i class="dot" :style="{ background: k.color }" />
        <span class="lg-n">{{ KIND_LABELS[k.kind] || k.kind }}</span>
        <span class="lg-v"><IlsText :value="k.amount" /></span>
      </li>
    </ul>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType } from "vue";
import { KIND_LABELS } from "@/helpers/budget/types";
import IlsText from "@/helpers/budget/IlsText.vue";

export default defineComponent({
  name: "BudgetKindStack",
  components: { IlsText },
  props: {
    kinds: {
      type: Array as PropType<{ kind: string; amount: number; color: string }[]>,
      required: true,
    },
  },
  setup(props) {
    const total = computed(() => props.kinds.reduce((a, k) => a + k.amount, 0));
    return { total, KIND_LABELS };
  },
});
</script>
