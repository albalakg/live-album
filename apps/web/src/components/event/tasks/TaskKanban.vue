<template>
  <div class="kanban">
    <div v-for="col in cols" :key="col.id" class="col" :data-col="col.id" @dragover.prevent @drop="onDrop(col.id, $event)">
      <header>{{ col.label }} <span>{{ byStatus(col.id).length }}</span></header>
      <div class="col-body">
        <article
          v-for="t in byStatus(col.id)"
          :key="t.id"
          class="kcard"
          draggable="true"
          @dragstart="onDrag(t, $event)"
          @click="$emit('open', t)"
        >
          <b>{{ t.title }}</b>
          <div class="meta">
            <span :class="{ late: t.is_late }">{{ formatDue(t.due_date) }}</span>
            <span v-if="t.owner_label">{{ t.owner_label }}</span>
          </div>
          <div class="moves">
            <button
              v-for="m in movesFor(col.id)"
              :key="m"
              class="gs-btn gs-btn-sm"
              type="button"
              @click.stop="$emit('status', t, m)"
            >
              → {{ label(m) }}
            </button>
          </div>
        </article>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType, ref } from "vue";
import type { EventTask, TaskStatus } from "@/helpers/tasks/types";
import { STATUS_LABELS } from "@/helpers/tasks/types";
import { formatDueHe } from "@/helpers/tasks/dueDate";

export default defineComponent({
  name: "TaskKanban",
  props: {
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
  },
  emits: ["open", "status"],
  setup(props, { emit }) {
    const dragId = ref<number | null>(null);
    const cols = [
      { id: "todo" as TaskStatus, label: "לביצוע" },
      { id: "in_progress" as TaskStatus, label: "בביצוע" },
      { id: "done" as TaskStatus, label: "הושלם" },
    ];
    const byStatus = (st: TaskStatus) => props.tasks.filter((t) => t.status === st);
    const onDrag = (t: EventTask, e: DragEvent) => {
      dragId.value = t.id;
      e.dataTransfer?.setData("text/plain", String(t.id));
    };
    const onDrop = (st: TaskStatus, e: DragEvent) => {
      e.preventDefault();
      const id = Number(e.dataTransfer?.getData("text/plain") || dragId.value);
      const t = props.tasks.find((x) => x.id === id);
      if (t && t.status !== st) emit("status", t, st);
    };
    const movesFor = (st: TaskStatus): TaskStatus[] =>
      (["todo", "in_progress", "done"] as TaskStatus[]).filter((x) => x !== st).slice(0, 1);
    return {
      cols,
      byStatus,
      onDrag,
      onDrop,
      movesFor,
      label: (s: TaskStatus) => STATUS_LABELS[s],
      formatDue: formatDueHe,
    };
  },
});
</script>

<style scoped lang="scss">
.kanban {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
  align-items: start;
}
@media (max-width: 900px) {
  .kanban {
    grid-template-columns: 1fr;
  }
}
.col {
  background: rgba(255, 255, 255, 0.55);
  border-radius: 12px;
  padding: 10px;
  min-height: 180px;
  border: 1px solid rgba(0, 0, 0, 0.06);
}
.col header {
  font-weight: 700;
  margin-bottom: 8px;
  display: flex;
  justify-content: space-between;
}
.kcard {
  background: #fff;
  border-radius: 10px;
  padding: 10px;
  margin-bottom: 8px;
  cursor: grab;
  border: 1px solid rgba(0, 0, 0, 0.06);
}
.meta {
  display: flex;
  gap: 8px;
  font-size: 0.8rem;
  color: #666;
  margin-top: 4px;
}
.late {
  color: #a33;
  font-weight: 700;
}
.moves {
  display: none;
  margin-top: 8px;
  gap: 4px;
}
@media (max-width: 900px) {
  .moves {
    display: flex;
  }
}
</style>
