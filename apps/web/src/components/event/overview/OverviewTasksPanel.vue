<template>
  <section class="ov2-card ov2-tasks" aria-labelledby="ov2-tasks-title">
    <div class="ov2-card__head">
      <h2 id="ov2-tasks-title">המשימות הבאות</h2>
      <span v-if="loaded && total > 0" class="ov2-pill ov2-pill--neutral">{{ openCount }} פתוחות</span>
    </div>

    <div v-if="loading" class="ov2-tasks__quiet" aria-busy="true">טוען משימות…</div>

    <div v-else-if="!loaded" class="ov2-tasks__quiet">
      <p>רשימת המשימות תופיע כאן.</p>
      <router-link class="ov2-all" to="/event/tasks">לכל המשימות</router-link>
    </div>

    <div v-else-if="total === 0" class="ov2-tasks__empty">
      <strong>עדיין אין משימות</strong>
      <p>טענו תבנית משימות לפי סוג האירוע, והמשימות הקרובות יופיעו כאן.</p>
      <router-link class="ov2-all" to="/event/tasks">למסך המשימות</router-link>
    </div>

    <template v-else>
      <div class="ov2-tasks__progress">
        <div class="ov2-tasks__prow">
          <span>{{ done }} מתוך {{ total }} הושלמו</span>
          <span>{{ percent }}%</span>
        </div>
        <div class="ov2-bar" aria-hidden="true"><i class="ov2-bar__gold" :style="{ width: percent + '%' }" /></div>
      </div>

      <ul v-if="rows.length" class="ov2-tasklist">
        <li v-for="row in rows" :key="row.task.id" class="ov2-task" :class="{ 'is-saving': savingId === row.task.id }">
          <button
            type="button"
            class="ov2-check"
            :disabled="savingId === row.task.id"
            :aria-label="'סימון כהושלמה: ' + row.task.title"
            @click="$emit('complete', row.task)"
          >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path fill="none" d="M5 12.5l4.5 4.5L19 7.5"/></svg>
          </button>
          <router-link class="ov2-task__main" :to="{ path: '/event/tasks', query: { task: String(row.task.id) } }">
            <span class="ov2-task__title">{{ row.task.title }}</span>
            <span class="ov2-task__meta">
              <span>{{ categoryLabel(row.task.category) }}</span>
              <span v-if="row.task.owner_label">· {{ row.task.owner_label }}</span>
              <span v-if="row.task.status === 'in_progress'">· בביצוע</span>
              <span v-if="row.task.priority === 'high'" class="ov2-task__prio">· עדיפות גבוהה</span>
            </span>
          </router-link>
          <span class="ov2-due" :class="'ov2-due--' + row.hint.tone">{{ row.hint.text }}</span>
        </li>
      </ul>
      <p v-else class="ov2-tasks__quiet">כל המשימות הושלמו 🎉</p>

      <div class="ov2-tasks__foot">
        <router-link v-if="lateCount" class="ov2-tasks__late" :to="{ path: '/event/tasks' }">
          {{ lateCount === 1 ? "משימה אחת באיחור" : lateCount + " משימות באיחור" }}
        </router-link>
        <span v-else />
        <router-link class="ov2-all" to="/event/tasks">
          לכל המשימות
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path fill="none" d="M14 6l-6 6 6 6"/></svg>
        </router-link>
      </div>
    </template>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import type { EventTask } from "@/helpers/tasks/types";
import { CATEGORY_LABELS } from "@/helpers/tasks/types";
import {
  dueHint,
  isTaskLate,
  pct,
  pickRelevantTasks,
  type DueHint,
} from "@/helpers/overviewDashboard";

export default defineComponent({
  name: "OverviewTasksPanel",

  props: {
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
    done: { type: Number, default: 0 },
    total: { type: Number, default: 0 },
    loading: { type: Boolean, default: false },
    loaded: { type: Boolean, default: false },
    savingId: { type: Number as PropType<number | null>, default: null },
    nowMs: { type: Number, default: () => Date.now() },
  },

  emits: ["complete"],

  computed: {
    rows(): Array<{ task: EventTask; hint: DueHint }> {
      return pickRelevantTasks(this.tasks, this.nowMs, 5).map((task) => ({
        task,
        hint: dueHint(task, this.nowMs),
      }));
    },
    openCount(): number {
      return Math.max(0, this.total - this.done);
    },
    percent(): number {
      return pct(this.done, this.total);
    },
    lateCount(): number {
      return this.tasks.filter((t) => isTaskLate(t, this.nowMs)).length;
    },
  },

  methods: {
    categoryLabel(c: string): string {
      return CATEGORY_LABELS[c] || c;
    },
  },
});
</script>

<style lang="scss" scoped>
.ov2-card {
  background: #fffcfa;
  border: 1px solid rgba(22, 19, 16, 0.05);
  border-radius: 22px;
  box-shadow: 0 6px 20px rgba(18, 16, 14, 0.06);
  min-width: 0;
}

.ov2-tasks {
  padding: 20px 18px 16px;
}

.ov2-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 14px;
}

.ov2-card__head h2 {
  margin: 0;
  font-size: 1.08rem;
  font-weight: 900;
  letter-spacing: -0.01em;
  color: #161310;
}

.ov2-pill {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 0.76rem;
  font-weight: 800;
  white-space: nowrap;
}

.ov2-pill--neutral {
  background: #efe9df;
  color: #4a433c;
}

.ov2-tasks__progress {
  margin: -4px 0 12px;
}

.ov2-tasks__prow {
  display: flex;
  justify-content: space-between;
  font-size: 0.84rem;
  color: #5e564e;
  font-weight: 700;
  margin-bottom: 6px;
}

.ov2-bar {
  height: 8px;
  border-radius: 999px;
  background: #ece4d8;
  overflow: hidden;
  display: flex;
}

.ov2-bar i {
  display: block;
  height: 100%;
}

.ov2-bar__gold {
  background: #c9a36a;
}

.ov2-tasklist {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
}

.ov2-task {
  display: grid;
  grid-template-columns: 28px minmax(0, 1fr) auto;
  gap: 10px;
  align-items: center;
  padding: 11px 6px;
  border-top: 1px solid rgba(22, 19, 16, 0.1);
}

.ov2-task:first-child {
  border-top: 0;
}

.ov2-task.is-saving {
  opacity: 0.6;
}

.ov2-check {
  width: 24px;
  height: 24px;
  border-radius: 50%;
  border: 2px solid #b9ad9d;
  background: transparent;
  cursor: pointer;
  display: grid;
  place-items: center;
  color: transparent;
  padding: 0;
}

.ov2-check:hover,
.ov2-check:focus-visible {
  border-color: #2f7a4d;
  background: #dff0e5;
  color: #1f5a37;
}

.ov2-check:disabled {
  cursor: progress;
}

.ov2-check svg {
  width: 14px;
  height: 14px;
}

.ov2-task__main {
  text-decoration: none;
  min-width: 0;
  display: block;
  border-radius: 8px;
  color: #161310;
}

.ov2-task__main:hover .ov2-task__title,
.ov2-task__main:focus-visible .ov2-task__title {
  text-decoration: underline;
}

.ov2-task__title {
  display: block;
  font-weight: 800;
  font-size: 0.95rem;
  color: #161310;
  line-height: 1.3;
}

.ov2-task__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 6px;
  margin-top: 3px;
  font-size: 0.8rem;
  color: #5e564e;
  font-weight: 600;
}

.ov2-task__prio {
  font-size: 0.74rem;
  font-weight: 800;
  color: #8e2430;
}

.ov2-due {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  padding: 2px 8px;
  font-size: 0.76rem;
  font-weight: 800;
  white-space: nowrap;
}

.ov2-due--late {
  background: #fbe3e5;
  color: #8e2430;
}

.ov2-due--soon {
  background: #f6e7c9;
  color: #5a4420;
}

.ov2-due--later {
  background: #efe9df;
  color: #4a433c;
}

.ov2-tasks__foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-top: 10px;
  padding-top: 12px;
  border-top: 1px solid rgba(22, 19, 16, 0.1);
}

.ov2-tasks__late {
  font-size: 0.82rem;
  color: #8e2430;
  font-weight: 800;
  text-decoration: none;
}

.ov2-tasks__late:hover {
  text-decoration: underline;
}

.ov2-all {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: #12100e;
  color: #fff;
  text-decoration: none;
  border-radius: 999px;
  padding: 8px 14px;
  font-weight: 800;
  font-size: 0.86rem;
}

.ov2-all:hover,
.ov2-all:focus-visible {
  background: #2a2520;
  color: #fff;
}

.ov2-all svg {
  width: 14px;
  height: 14px;
  color: #fff;
}

.ov2-tasks__quiet,
.ov2-tasks__empty {
  color: #5e564e;
  font-weight: 600;
  font-size: 0.9rem;
  margin: 0;
}

.ov2-tasks__empty strong {
  display: block;
  color: #161310;
  font-weight: 800;
  margin-bottom: 4px;
}

.ov2-tasks__empty p,
.ov2-tasks__quiet p {
  margin: 0 0 12px;
}

@media (max-width: 600px) {
  .ov2-tasks {
    padding: 16px 14px;
    border-radius: 18px;
  }
}
</style>
