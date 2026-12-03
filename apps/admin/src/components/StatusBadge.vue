<script setup lang="ts">
import { computed } from "vue";
import { EVENT_STATUS_LABELS, USER_STATUS_LABELS } from "@/mock/sample-data";
import type { EventStatus, UserStatus } from "@/mock/types";

const props = defineProps<{
  status: EventStatus | UserStatus;
}>();

const label = computed(() => {
  if (props.status in EVENT_STATUS_LABELS) {
    return EVENT_STATUS_LABELS[props.status as EventStatus];
  }
  return USER_STATUS_LABELS[props.status as UserStatus];
});
</script>

<template>
  <span class="badge" :class="`badge-status-${status}`">{{ label }}</span>
</template>
