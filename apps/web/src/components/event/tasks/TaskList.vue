<template>
  <div class="task-list">
    <article
      v-for="t in tasks"
      :key="t.id"
      class="trow"
      :class="{ done: t.status === 'done', late: t.is_late }"
      @click="$emit('open', t)"
    >
      <button
        class="chk"
        type="button"
        :aria-checked="t.status === 'done'"
        :aria-label="'סמן: ' + t.title"
        @click.stop="$emit('toggle', t)"
      >
        ✓
      </button>
      <div class="main">
        <b>{{ t.title }}</b>
        <div class="meta">
          <span class="cat">{{ categoryLabel(t.category) }}</span>
          <span class="due" :class="{ late: t.is_late }">{{ t.is_late ? "באיחור · " : "" }}{{ formatDue(t.due_date) }}</span>
          <span class="rel">{{ t.pinned_due_date ? "תאריך קבוע" : t.relative_label }}</span>
          <span v-if="t.owner_label" class="owner">{{ t.owner_label }}</span>
        </div>
      </div>
      <select
        class="gs-select st"
        :value="t.status"
        aria-label="סטטוס"
        @click.stop
        @change="$emit('status', t, ($event.target as HTMLSelectElement).value)"
      >
        <option value="todo">לביצוע</option>
        <option value="in_progress">בביצוע</option>
        <option value="done">הושלם</option>
      </select>
    </article>
    <p v-if="!tasks.length" class="empty">אין משימות בהתאמה לסינון</p>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import { CATEGORY_LABELS, EventTask } from "@/helpers/tasks/types";
import { formatDueHe } from "@/helpers/tasks/dueDate";

export default defineComponent({
  name: "TaskList",
  props: {
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
  },
  emits: ["open", "toggle", "status"],
  setup() {
    return {
      categoryLabel: (c: string) => CATEGORY_LABELS[c] || c,
      formatDue: formatDueHe,
    };
  },
});
</script>

<style scoped lang="scss">
.trow {
  display: grid;
  grid-template-columns: auto 1fr auto;
  gap: 12px;
  align-items: center;
  padding: 12px 14px;
  background: #fff;
  border-radius: 12px;
  border: 1px solid rgba(0, 0, 0, 0.06);
  margin-bottom: 8px;
  cursor: pointer;
}
.trow.done {
  opacity: 0.65;
}
.chk {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  border: 2px solid #c4b8a8;
  background: #fff;
  cursor: pointer;
}
.trow.done .chk {
  background: #2f6b4f;
  color: #fff;
  border-color: #2f6b4f;
}
.main b {
  display: block;
}
.meta {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 4px;
  font-size: 0.8rem;
  color: #666;
}
.due.late {
  color: #a33;
  font-weight: 700;
}
.st {
  width: auto;
  min-width: 110px;
}
.empty {
  text-align: center;
  color: #777;
  padding: 32px;
}
</style>
