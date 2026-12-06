<script setup lang="ts">
import { computed } from "vue";
import { EVENT_STATUS_LABELS, USER_STATUS_LABELS, VENDOR_STATUS_LABELS } from "@/helpers/admin-labels";
import type { EventStatus, UserStatus } from "@/types/admin-api";

const props = defineProps<{
  kind: "user" | "event" | "vendor";
  status: string;
}>();

const label = computed(() => {
  if (props.kind === "user") return USER_STATUS_LABELS[props.status as UserStatus] ?? props.status;
  if (props.kind === "vendor") return VENDOR_STATUS_LABELS[props.status] ?? props.status;
  return EVENT_STATUS_LABELS[props.status as EventStatus] ?? props.status;
});
</script>

<template>
  <span class="badge" :class="`badge-${kind}-${status}`">{{ label }}</span>
</template>
