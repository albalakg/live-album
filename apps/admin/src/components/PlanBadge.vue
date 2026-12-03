<script setup lang="ts">
import { computed } from "vue";
import { PLAN_LABELS } from "@/helpers/admin-labels";
import type { AdminPlan } from "@/types/admin-api";

const props = defineProps<{
  plan: AdminPlan | null;
}>();

const label = computed(() => (props.plan ? PLAN_LABELS[props.plan.slug] ?? props.plan.name : "ללא מסלול"));
const slug = computed(() => props.plan?.slug ?? "none");
</script>

<template>
  <span class="badge" :class="`badge-plan-${slug}`">{{ label }}</span>
</template>
