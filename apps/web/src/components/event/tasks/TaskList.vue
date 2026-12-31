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
          <span v-if="t.payment_id" class="badge pay">₪ תשלום</span>
          <span v-else-if="t.kind === 'meeting'" class="badge meet">פגישה{{ t.due_time ? ' · ' + t.due_time : '' }}</span>
          <span class="cat">{{ categoryLabel(t.category) }}</span>
          <span class="due" :class="{ late: t.is_late }">{{ t.is_late ? "באיחור · " : "" }}{{ formatDue(t.due_date) }}</span>
          <span class="rel">{{ t.pinned_due_date ? "תאריך קבוע" : t.relative_label }}</span>
          <button
            v-if="t.event_vendor_id && (t.event_vendor?.name || t.vendor_name)"
            type="button"
            class="vlink"
            @click.stop="$emit('open-vendor', t)"
          >
            {{ t.event_vendor?.name || t.vendor_name }}
          </button>
          <span v-else-if="t.vendor_name" class="vfree">{{ t.vendor_name }}</span>
          <span v-if="t.owner_label" class="owner">{{ t.owner_label }}</span>
        </div>
      </div>
      <DsSelect
        class="gs-select st"
        :value="t.status"
        aria-label="סטטוס"
        @click.stop
        @change="$emit('status', t, ($event.target as HTMLSelectElement).value)"
      >
        <option value="todo">לביצוע</option>
        <option value="in_progress">בביצוע</option>
        <option value="done">הושלם</option>
      </DsSelect>
    </article>
    <p v-if="!tasks.length" class="empty">אין משימות בהתאמה לסינון</p>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import { CATEGORY_LABELS, EventTask } from "@/helpers/tasks/types";
import { formatDueHe } from "@/helpers/tasks/dueDate";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

export default defineComponent({
  components: { DsSelect },
  name: "TaskList",
  props: {
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
  },
  emits: ["open", "toggle", "status", "open-vendor"],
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
  align-items: center;
}
.badge {
  border-radius: 999px;
  padding: 1px 7px;
  font-size: 0.72rem;
  font-weight: 700;
  &.pay { background: #dff1e5; color: #14502f; }
  &.meet { background: #e5e9f4; color: #273657; }
}
.vlink {
  border: 0;
  background: #f1e8da;
  color: #3e2b0e;
  border-radius: 999px;
  padding: 1px 8px;
  font: inherit;
  font-size: 0.75rem;
  font-weight: 600;
  cursor: pointer;
}
.vfree {
  color: #5e564e;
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
