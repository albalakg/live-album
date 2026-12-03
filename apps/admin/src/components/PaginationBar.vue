<script setup lang="ts">
import type { PageMeta } from "@/types/admin-api";
import { formatNumber } from "@/helpers/format-date";

const props = defineProps<{ meta: PageMeta }>();
const emit = defineEmits<{ page: [value: number] }>();

function go(page: number) {
  if (page < 1 || page > props.meta.last_page || page === props.meta.page) return;
  emit("page", page);
}
</script>

<template>
  <nav v-if="meta.last_page > 1" class="pagination-bar" aria-label="דפדוף">
    <button
      type="button"
      class="action-button action-button-ghost"
      :disabled="meta.page <= 1"
      :aria-disabled="meta.page <= 1 ? 'true' : 'false'"
      @click="go(meta.page - 1)"
    >
      הקודם
    </button>
    <span class="pagination-info">
      עמוד {{ formatNumber(meta.page) }} מתוך {{ formatNumber(meta.last_page) }}
    </span>
    <button
      type="button"
      class="action-button action-button-ghost"
      :disabled="meta.page >= meta.last_page"
      :aria-disabled="meta.page >= meta.last_page ? 'true' : 'false'"
      @click="go(meta.page + 1)"
    >
      הבא
    </button>
  </nav>
</template>
