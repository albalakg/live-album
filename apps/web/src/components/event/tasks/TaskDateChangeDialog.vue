<template>
  <Teleport to="body">
    <div v-if="open" class="tasks-scrim" @click="$emit('close')" />
    <div v-if="open" class="tasks-modal gs-ui" role="dialog" aria-modal="true" aria-label="שינוי תאריך אירוע" data-testid="date-change-modal">
      <header>
        <h2>שינוי תאריך האירוע</h2>
        <button class="gs-btn gs-btn-ghost" type="button" @click="$emit('close')">×</button>
      </header>
      <p class="lede">משימות עם מועד יחסי יזוזו. משימות, פגישות ותשלומים עם תאריך קבוע יישארו במקומם.</p>
      <label class="fld">
        <span>תאריך חדש</span>
        <input v-model="localDate" class="gs-input" type="date" data-testid="date-change-input" />
      </label>
      <div class="shifts">
        <button v-for="d in [-60, -30, 30, 60]" :key="d" class="gs-btn gs-btn-sm" type="button" @click="shift(d)">
          {{ d > 0 ? '+' + d : d }} ימים
        </button>
      </div>
      <p v-if="preview" class="preview">{{ preview }}</p>

      <div v-if="pinnedReviewItems.length" class="review-box" data-testid="date-change-review">
        <h3>פגישות ותשלומים עם תאריך קבוע לבדיקה ({{ pinnedReviewItems.length }})</h3>
        <p class="review-sub">פריטים אלו לא יזוזו אוטומטית — כדאי לוודא מול הספקים אם צריך לעדכן אותם.</p>
        <div class="review-list">
          <button
            v-for="t in pinnedReviewItems"
            :key="t.id"
            type="button"
            class="review-row"
            @click="$emit('open-task', t)"
          >
            <span class="rv-tag" :class="t.payment_id ? 'pay' : 'meet'">
              {{ t.payment_id ? "תשלום" : "פגישה" }}
            </span>
            <span class="rv-main">
              <b>{{ t.title }}</b>
              <small>
                {{ formatDue(t.due_date) }}
                <template v-if="t.due_time"> · {{ t.due_time }}</template>
                <template v-if="t.event_vendor?.name || t.vendor_name"> · {{ t.event_vendor?.name || t.vendor_name }}</template>
              </small>
            </span>
          </button>
        </div>
      </div>

      <div class="modal-foot">
        <button class="gs-btn" type="button" @click="$emit('close')">ביטול</button>
        <button class="gs-btn gs-btn-deep" type="button" :disabled="!localDate" @click="$emit('apply', localDate)">החל</button>
      </div>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, ref, watch, computed, PropType } from "vue";
import type { EventTask } from "@/helpers/tasks/types";
import { formatDueHe, shiftPreview, toYmd } from "@/helpers/tasks/dueDate";

export default defineComponent({
  name: "TaskDateChangeDialog",
  props: {
    open: Boolean,
    currentDate: { type: String as PropType<string | null>, default: null },
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
  },
  emits: ["close", "apply", "open-task"],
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
      return moved + " משימות יזוזו · " + pinned + " עם תאריך קבוע";
    });

    const pinnedReviewItems = computed(() =>
      props.tasks
        .filter((t) => t.status !== "done" && t.pinned_due_date && (t.kind === "meeting" || !!t.payment_id))
        .sort((a, b) => (a.due_date || "").localeCompare(b.due_date || ""))
    );

    return { localDate, shift, preview, pinnedReviewItems, formatDue: formatDueHe };
  },
});
</script>

<style scoped lang="scss">
.tasks-scrim {
  position: fixed;
  inset: 0;
  background: rgba(20, 18, 16, 0.35);
  z-index: 1200;
}
.tasks-modal {
  position: fixed;
  z-index: 1202;
  left: 50%;
  top: 8vh;
  transform: translateX(-50%);
  width: min(500px, calc(100vw - 24px));
  max-height: 84vh;
  overflow: auto;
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
  h2 { margin: 0; font-size: 1.15rem; }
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
  font-weight: 600;
}
.review-box {
  margin-top: 12px;
  padding: 10px 12px;
  border-radius: 12px;
  background: #fff;
  border: 1px solid rgba(22, 19, 16, 0.12);
  h3 { margin: 0 0 3px; font-size: 0.92rem; }
}
.review-sub {
  margin: 0 0 8px;
  font-size: 0.8rem;
  color: #5e564e;
}
.review-list {
  display: flex;
  flex-direction: column;
  gap: 6px;
  max-height: 210px;
  overflow: auto;
}
.review-row {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  text-align: start;
  border: 1px solid rgba(22, 19, 16, 0.08);
  background: #faf7f2;
  border-radius: 9px;
  padding: 7px 9px;
  font: inherit;
  cursor: pointer;
  &:hover { background: #efe7da; }
}
.rv-tag {
  border-radius: 999px;
  padding: 2px 8px;
  font-size: 0.72rem;
  font-weight: 700;
  flex: none;
  &.pay { background: #dff1e5; color: #14502f; }
  &.meet { background: #e5e9f4; color: #273657; }
}
.rv-main {
  min-width: 0;
  b, small { display: block; }
  b { font-size: 0.85rem; }
  small { font-size: 0.76rem; color: #5e564e; }
}
.modal-foot {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 14px;
}
</style>
