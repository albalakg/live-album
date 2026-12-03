<template>
  <div class="timeline">
    <div v-for="phase in phases" :key="phase.label" class="phase">
      <h3>{{ phase.label }}</h3>
      <article
        v-for="t in phase.tasks"
        :key="t.id"
        class="tl-item"
        :class="{ done: t.status === 'done', late: t.is_late }"
        @click="$emit('open', t)"
      >
        <button class="chk" type="button" @click.stop="$emit('toggle', t)">✓</button>
        <div>
          <b>{{ t.title }}</b>
          <div class="meta">
            <span>{{ formatDue(t.due_date) }}</span>
            <span>· {{ t.relative_label }}</span>
          </div>
        </div>
      </article>
    </div>
    <p v-if="!phases.length" class="empty">אין משימות</p>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType } from "vue";
import type { EventTask } from "@/helpers/tasks/types";
import { dayDiff, formatDueHe } from "@/helpers/tasks/dueDate";

const PHASES: [number, number, string][] = [
  [9999, 180, "6+ חודשים לפני"],
  [180, 90, "3–6 חודשים לפני"],
  [90, 30, "1–3 חודשים לפני"],
  [30, 7, "החודש האחרון"],
  [7, 1, "שבוע לפני"],
  [0, 0, "יום האירוע / אחרי"],
];

export default defineComponent({
  name: "TaskTimeline",
  props: {
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
    eventDate: { type: String as PropType<string | null>, default: null },
  },
  emits: ["open", "toggle"],
  setup(props) {
    const phases = computed(() => {
      if (!props.eventDate) {
        return [{ label: "משימות", tasks: props.tasks }];
      }
      const ev = new Date(props.eventDate.slice(0, 10) + "T12:00:00");
      const buckets = PHASES.map(([hi, lo, label]) => ({
        label,
        hi,
        lo,
        tasks: [] as EventTask[],
      }));
      for (const t of props.tasks) {
        if (!t.due_date) {
          buckets[buckets.length - 1].tasks.push(t);
          continue;
        }
        const due = new Date(t.due_date + "T12:00:00");
        const d = dayDiff(ev, due);
        const b =
          buckets.find((x) => (x.hi === x.lo ? d <= 0 : d <= x.hi && d > x.lo)) ||
          buckets[buckets.length - 1];
        b.tasks.push(t);
      }
      return buckets.filter((b) => b.tasks.length);
    });
    return { phases, formatDue: formatDueHe };
  },
});
</script>

<style scoped lang="scss">
.phase {
  margin-bottom: 22px;
}
.phase h3 {
  margin: 0 0 10px;
  font-size: 0.95rem;
  color: #5a5348;
}
.tl-item {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  padding: 10px 12px;
  background: #fff;
  border-radius: 10px;
  border: 1px solid rgba(0, 0, 0, 0.06);
  margin-bottom: 8px;
  cursor: pointer;
}
.tl-item.late {
  border-color: #d9a;
}
.chk {
  width: 26px;
  height: 26px;
  border-radius: 50%;
  border: 2px solid #c4b8a8;
  background: #fff;
  flex-shrink: 0;
}
.tl-item.done .chk {
  background: #2f6b4f;
  color: #fff;
  border-color: #2f6b4f;
}
.meta {
  font-size: 0.8rem;
  color: #666;
  margin-top: 2px;
}
.empty {
  text-align: center;
  color: #777;
  padding: 32px;
}
</style>
