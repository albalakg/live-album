<template>
  <div class="cal">
    <div class="nav">
      <button class="gs-btn gs-btn-sm" type="button" @click="shiftMonth(-1)">‹</button>
      <b>{{ monthLabel }}</b>
      <button class="gs-btn gs-btn-sm" type="button" @click="shiftMonth(1)">›</button>
    </div>
    <div class="grid">
      <span v-for="d in weekdays" :key="d" class="wd">{{ d }}</span>
      <button
        v-for="(cell, i) in cells"
        :key="i"
        type="button"
        class="day"
        :class="{ mute: !cell.inMonth, sel: cell.ymd === selected, has: cell.titles.length > 0 }"
        @click="cell.ymd && (selected = cell.ymd)"
      >
        <span class="num">{{ cell.day }}</span>
        <ul v-if="cell.titles.length" class="titles">
          <li v-for="(title, ti) in cell.titles" :key="ti" :title="title">{{ title }}</li>
        </ul>
      </button>
    </div>
    <div v-if="selected" class="day-list">
      <h3>{{ formatDue(selected) }}</h3>
      <button
        v-for="t in dayTasks"
        :key="t.id"
        type="button"
        class="t"
        @click="$emit('open', t)"
      >
        {{ t.title }}
      </button>
      <p v-if="!dayTasks.length" class="empty">אין משימות ביום הזה</p>
    </div>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, ref, watch } from "vue";
import type { EventTask } from "@/helpers/tasks/types";
import { formatDueHe, toYmd } from "@/helpers/tasks/dueDate";

const MAX_TITLES = 3;

export default defineComponent({
  name: "TaskCalendar",
  props: {
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
    eventDate: { type: String as PropType<string | null>, default: null },
  },
  emits: ["open"],
  setup(props) {
    const now = new Date();
    const y = ref(now.getFullYear());
    const m = ref(now.getMonth());
    const selected = ref<string | null>(null);
    const weekdays = ["א", "ב", "ג", "ד", "ה", "ו", "ש"];

    watch(
      () => props.eventDate,
      (iso) => {
        if (!iso) return;
        const d = new Date(iso.slice(0, 10) + "T12:00:00");
        y.value = d.getFullYear();
        m.value = d.getMonth();
      },
      { immediate: true }
    );

    const byDate = computed(() => {
      const map: Record<string, string[]> = {};
      for (const t of props.tasks) {
        if (!t.due_date) continue;
        if (!map[t.due_date]) map[t.due_date] = [];
        map[t.due_date].push(t.title);
      }
      return map;
    });

    const cells = computed(() => {
      const first = new Date(y.value, m.value, 1);
      const start = first.getDay() % 7;
      const daysIn = new Date(y.value, m.value + 1, 0).getDate();
      const out: { day: number | string; ymd: string | null; inMonth: boolean; titles: string[] }[] = [];
      for (let i = 0; i < start; i++) out.push({ day: "", ymd: null, inMonth: false, titles: [] });
      for (let d = 1; d <= daysIn; d++) {
        const ymd = `${y.value}-${String(m.value + 1).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
        const all = byDate.value[ymd] || [];
        const titles =
          all.length > MAX_TITLES
            ? [...all.slice(0, MAX_TITLES - 1), `+${all.length - (MAX_TITLES - 1)} נוספות`]
            : all;
        out.push({ day: d, ymd, inMonth: true, titles });
      }
      return out;
    });

    const monthLabel = computed(() =>
      new Date(y.value, m.value, 1).toLocaleDateString("he-IL", { month: "long", year: "numeric" })
    );

    const dayTasks = computed(() =>
      props.tasks.filter((t) => t.due_date === selected.value)
    );

    function shiftMonth(delta: number) {
      const d = new Date(y.value, m.value + delta, 1);
      y.value = d.getFullYear();
      m.value = d.getMonth();
    }

    return { y, m, selected, weekdays, cells, monthLabel, dayTasks, shiftMonth, formatDue: formatDueHe, toYmd };
  },
});
</script>

<style scoped lang="scss">
.nav {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 12px;
}
.grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 4px;
}
.wd {
  text-align: center;
  font-size: 0.75rem;
  color: #888;
  padding: 4px;
}
.day {
  min-height: 88px;
  border: 1px solid transparent;
  border-radius: 10px;
  background: #fff;
  cursor: pointer;
  position: relative;
  font: inherit;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 2px;
  padding: 6px;
  text-align: start;
}
.day.mute {
  opacity: 0.35;
}
.day.has {
  background: #f3ebe0;
}
.day.sel {
  border-color: #6b5344;
}
.day .num {
  font-weight: 700;
  font-size: 0.85rem;
  line-height: 1.2;
}
.titles {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 1px;
  min-width: 0;
}
.titles li {
  font-size: 0.65rem;
  line-height: 1.25;
  color: #4a3b32;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.day-list {
  margin-top: 16px;
}
.day-list .t {
  display: block;
  width: 100%;
  text-align: start;
  padding: 10px 12px;
  margin-bottom: 6px;
  border-radius: 8px;
  border: 1px solid rgba(0, 0, 0, 0.06);
  background: #fff;
  cursor: pointer;
  font: inherit;
}
.empty {
  color: #777;
}
@media (max-width: 700px) {
  .day {
    min-height: 72px;
    padding: 4px;
  }
  .titles li {
    font-size: 0.6rem;
  }
}
</style>
