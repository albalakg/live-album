<template>
  <Teleport to="body">
    <div v-if="open" class="tasks-scrim" @click="$emit('close')" />
    <div v-if="open" class="tasks-modal gs-ui" role="dialog" aria-modal="true" :aria-label="rescue ? 'תכנית הצלה' : 'הצעות חכמות'">
      <header>
        <h2>{{ rescue ? "תכנית הצלה" : "הצעות חכמות" }}</h2>
        <button class="gs-btn gs-btn-ghost" type="button" @click="$emit('close')">×</button>
      </header>
      <p class="lede">{{ rescue ? "התאריך הוקדם — מה כדאי לדחוס או לדלג." : "Grok מציע משימות שחסרות. כלום לא נוסף בלי לחיצה שלכם." }}</p>
      <div v-if="loading" class="loading">טוען הצעות…</div>
      <ul v-else class="list">
        <li v-for="(s, i) in suggestions" :key="i" class="item">
          <div>
            <b>{{ s.title }}</b>
            <p>{{ s.reason }}</p>
          </div>
          <button
            class="gs-btn gs-btn-deep gs-btn-sm"
            type="button"
            :disabled="added.has(s.title)"
            @click="$emit('add', s)"
          >
            {{ added.has(s.title) ? "נוסף" : "הוסף" }}
          </button>
        </li>
        <li v-if="!suggestions.length" class="empty">אין הצעות כרגע</li>
      </ul>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import type { AiSuggestion } from "@/helpers/tasks/types";

export default defineComponent({
  name: "TaskAiPanel",
  props: {
    open: Boolean,
    rescue: Boolean,
    loading: Boolean,
    suggestions: { type: Array as PropType<AiSuggestion[]>, default: () => [] },
    added: { type: Object as PropType<Set<string>>, default: () => new Set() },
  },
  emits: ["close", "add"],
});
</script>

<style scoped lang="scss">
.tasks-scrim {
  position: fixed;
  inset: 0;
  background: rgba(20, 18, 16, 0.35);
  z-index: 80;
}
.tasks-modal {
  position: fixed;
  z-index: 82;
  inset-inline-start: 50%;
  top: 8vh;
  transform: translateX(-50%);
  width: min(560px, calc(100vw - 24px));
  max-height: 80vh;
  overflow: auto;
  background: #faf7f2;
  border-radius: 14px;
  padding: 16px 18px 20px;
  box-shadow: 0 16px 48px rgba(0, 0, 0, 0.18);
  direction: rtl;
}
header {
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.lede {
  color: #555;
  font-size: 0.9rem;
}
.list {
  list-style: none;
  padding: 0;
  margin: 12px 0 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.item {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  justify-content: space-between;
  padding: 12px;
  background: #fff;
  border-radius: 10px;
  border: 1px solid rgba(0, 0, 0, 0.06);
}
.item p {
  margin: 4px 0 0;
  font-size: 0.85rem;
  color: #666;
}
.loading,
.empty {
  padding: 24px;
  text-align: center;
  color: #777;
}
</style>
