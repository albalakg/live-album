<template>
  <Teleport to="body">
    <div v-if="open" class="tasks-scrim" @click="$emit('close')" />
    <div v-if="open" class="tasks-modal gs-ui" role="dialog" aria-modal="true" aria-label="שינוי תאריך אירוע">
      <header>
        <h2>שינוי תאריך האירוע</h2>
        <button class="gs-btn gs-btn-ghost" type="button" @click="$emit('close')">×</button>
      </header>
      <p class="lede">משימות עם מועד יחסי יזוזו. משימות עם תאריך קבוע יישארו.</p>
      <label class="fld">
        <span>תאריך חדש</span>
        <input v-model="localDate" class="gs-input" type="date" />
      </label>
      <div class="shifts">
        <button v-for="d in [-60, -30, 30, 60]" :key="d" class="gs-btn gs-btn-sm" type="button" @click="shift(d)">
          {{ d > 0 ? `+${d}` : d }} ימים
        </button>
      </div>
      <p v-if="preview" class="preview">{{ preview }}</p>
      <footer>
        <button class="gs-btn" type="button" @click="$emit('close')">ביטול</button>
        <button class="gs-btn gs-btn-deep" type="button" :disabled="!localDate" @click="$emit('apply', localDate)">החל</button>
      </footer>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, ref, watch, computed, PropType } from "vue";
import type { EventTask } from "@/helpers/tasks/types";
import { shiftPreview, toYmd } from "@/helpers/tasks/dueDate";

export default defineComponent({
  name: "TaskDateChangeDialog",
  props: {
    open: Boolean,
    currentDate: { type: String as PropType<string | null>, default: null },
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
  },
  emits: ["close", "apply"],
  setup(props) {
    const localDate = ref("");
    watch(
      () => [props.open, props.currentDate],
      () => {
        if (props.open) {
          localDate.value = (props.currentDate || "").slice(0, 10);
        }
      },
      { immediate: true }
    );

    function shift(days: number) {
      if (!localDate.value) return;
      const d = new Date(localDate.value + "T12:00:00");
      d.setDate(d.getDate() + days);
      localDate.value = toYmd(d);
    }

    const preview = computed(() => {
      if (!localDate.value || !props.currentDate) return "";
      let moved = 0;
      let pinned = 0;
      for (const t of props.tasks) {
        if (t.pinned_due_date) {
          pinned++;
          continue;
        }
        const oldDue = t.due_date;
        const neu = toYmd(
          shiftPreview(localDate.value, t.offset_value, t.offset_unit, t.offset_dir)
        );
        if (oldDue !== neu) moved++;
      }
      return `${moved} משימות יזוזו · ${pinned} עם תאריך קבוע`;
    });

    return { localDate, shift, preview };
  },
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
  top: 12vh;
  transform: translateX(-50%);
  width: min(440px, calc(100vw - 24px));
  background: #faf7f2;
  border-radius: 14px;
  padding: 16px 18px;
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
.fld {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin: 12px 0;
}
.shifts {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.preview {
  margin: 12px 0;
  font-size: 0.9rem;
}
footer {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 12px;
}
</style>
