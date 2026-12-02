<template>
  <div class="seg" role="tablist" aria-label="סינון מי שעוד לא ענה">
    <button v-for="f in filters" :key="f.key" type="button" role="tab" :aria-selected="modelValue === f.key" :class="{ on: modelValue === f.key }" @click="$emit('update:modelValue', f.key)">{{ f.label }} {{ counts[f.key] }}</button>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import { pendingCounts, PendingFilter } from "@/helpers/messaging/store";

export default defineComponent({
  name: "MessagesPendingFilters",
  props: { modelValue: { type: String as PropType<PendingFilter>, default: "all" } },
  emits: ["update:modelValue"],
  computed: {
    counts(): Record<PendingFilter, number> {
      return pendingCounts();
    },
    filters(): { key: PendingFilter; label: string }[] {
      return [
        { key: "all", label: "כולם" },
        { key: "read", label: "קראו ולא ענו" },
        { key: "unread", label: "לא פתחו" },
        { key: "failed", label: "לא נמסר" },
      ];
    },
  },
});
</script>
