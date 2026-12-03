<script setup lang="ts">
import { computed } from "vue";
import { PLAN_LABELS } from "@/mock/sample-data";
import type { PlanSlug } from "@/mock/types";

const props = defineProps<{
  plan: PlanSlug;
}>();

const label = computed(() => PLAN_LABELS[props.plan]);
</script>

<template>
  <span class="badge" :class="`badge-plan-${plan}`">{{ label }}</span>
</template>
