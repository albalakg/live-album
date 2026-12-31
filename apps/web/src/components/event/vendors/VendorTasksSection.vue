<template>
  <section class="vts card" aria-label="משימות ותשלומים לספק" data-testid="vendor-tasks-section">
    <div class="vts-head">
      <div>
        <h3>משימות ותשלומים לספק</h3>
        <p class="small muted">
          <template v-if="data">
            {{ counts.open }} פתוחות · {{ counts.done }} הושלמו
            <span v-if="counts.late" class="vts-late"> · {{ counts.late }} באיחור</span>
            <template v-if="data.payments.length"> · {{ data.payments.length }} תשלומים</template>
          </template>
          <template v-else>טוען…</template>
        </p>
      </div>
      <div class="vts-actions">
        <button type="button" class="btn btn-line btn-sm" data-testid="vts-add-task" @click="openQuick('task')">+ משימה</button>
        <button type="button" class="btn btn-line btn-sm" data-testid="vts-add-meeting" @click="openQuick('meeting')">+ פגישה</button>
        <button type="button" class="btn btn-line btn-sm" data-testid="vts-add-payment" @click="openQuick('payment')">+ תשלום</button>
        <button type="button" class="btn btn-ghost btn-sm" data-testid="vts-suggestions" @click="$emit('open-suggestions', eventVendorId)">משימות מוצעות</button>
        <router-link
          class="btn btn-ghost btn-sm"
          :to="{ name: 'eventTasks', query: { view: 'calendar', vendor: String(eventVendorId) } }"
        >
          ביומן
        </router-link>
      </div>
    </div>

    <form v-if="quickMode" class="vts-quick" @submit.prevent="submitQuick">
      <div class="vts-q-title">
        <b>{{ quickMode === "payment" ? "תשלום חדש לספק" : quickMode === "meeting" ? "קביעת פגישה עם הספק" : "משימה חדשה לספק" }}</b>
        <button type="button" class="btn btn-ghost btn-sm" @click="quickMode = null">ביטול</button>
      </div>
      <div class="vts-q-grid">
        <input
          v-model="qTitle"
          class="inp"
          type="text"
          required
          :placeholder="quickMode === 'payment' ? 'תיאור תשלום (למשל: מקדמה)' : quickMode === 'meeting' ? 'נושא הפגישה' : 'כותרת המשימה'"
        />
        <input v-model="qDate" class="inp" type="date" required />
        <input v-if="quickMode === 'payment'" v-model.number="qAmount" class="inp" type="number" min="1" required placeholder="סכום (₪)" />
        <input v-else-if="quickMode === 'meeting'" v-model="qTime" class="inp" type="time" />
        <input v-if="quickMode === 'meeting'" v-model="qLocation" class="inp" type="text" placeholder="מיקום / קישור" />
        <button type="submit" class="btn btn-primary btn-sm" :disabled="savingQuick">{{ savingQuick ? "שומר…" : "הוספה" }}</button>
      </div>
    </form>

    <div v-if="loading && !data" class="vts-empty">טוען משימות ותשלומים…</div>
    <template v-else-if="data">
      <div class="vts-block">
        <h4>משימות ופגישות ({{ data.tasks.length }})</h4>
        <div v-if="data.tasks.length" class="vts-list">
          <div
            v-for="t in data.tasks"
            :key="t.id"
            class="vts-row"
            :class="{ done: t.status === 'done', late: t.is_late }"
          >
            <button
              type="button"
              class="vts-chk"
              :class="{ done: t.status === 'done' }"
              :aria-label="'סימון השלמה: ' + t.title"
              @click="toggleTask(t)"
            >
              <span v-if="t.status === 'done'">✓</span>
            </button>
            <div class="vts-row-main">
              <b>{{ t.title }}</b>
              <div class="vts-meta">
                <span v-if="t.payment_id" class="vts-badge pay">₪ תשלום</span>
                <span v-else-if="t.kind === 'meeting'" class="vts-badge meet">פגישה</span>
                <span v-if="t.due_date" :class="{ 'vts-late': t.is_late }">{{ t.due_date }}</span>
                <span v-if="t.due_time">· {{ t.due_time }}</span>
                <span v-if="t.location">· {{ t.location }}</span>
                <span v-if="t.est_cost">· ₪{{ t.est_cost.toLocaleString("he-IL") }}</span>
              </div>
            </div>
            <router-link class="btn btn-ghost btn-sm" :to="{ name: 'eventTasks', query: { task: String(t.id) } }">
              עריכה
            </router-link>
          </div>
        </div>
        <p v-else class="vts-empty">אין עדיין משימות מקושרות לספק זה.</p>
      </div>

      <div class="vts-block">
        <h4>תשלומים בתקציב ({{ data.payments.length }})</h4>
        <div v-if="data.payments.length" class="vts-list">
          <div v-for="p in data.payments" :key="p.id" class="vts-row pay-row" :class="{ done: !!p.paid_at }">
            <button
              type="button"
              class="vts-chk"
              :class="{ done: !!p.paid_at }"
              :aria-label="'סימון שולם: ' + (p.label || 'תשלום')"
              @click="togglePayment(p)"
            >
              <span v-if="p.paid_at">✓</span>
            </button>
            <div class="vts-row-main">
              <b>{{ p.label || "תשלום" }} · ₪{{ p.amount.toLocaleString("he-IL") }}</b>
              <div class="vts-meta">
                <span>{{ p.paid_at ? "שולם" : "ממתין לתשלום" }}</span>
                <span v-if="p.due_date">· מועד: {{ p.due_date }}</span>
              </div>
            </div>
            <router-link class="btn btn-ghost btn-sm" :to="{ name: 'eventBudget' }">לתקציב</router-link>
          </div>
        </div>
        <p v-else class="vts-empty">
          אין תשלומים מוגדרים בתקציב לספק זה.
          <template v-if="!data.mine.budget_expense_id"> לחצו על "+ תשלום" כדי לקשר לתקציב ולהוסיף תשלום.</template>
        </p>
      </div>
    </template>
  </section>
</template>

<script lang="ts">
import { computed, defineComponent, ref, watch } from "vue";
import { vendorsApi } from "@/helpers/vendors/api";
import { tasksApi } from "@/helpers/tasks/api";
import { budgetApi } from "@/helpers/budget/api";
import { invalidateBudget } from "@/helpers/cache/budget";
import { invalidateVendors } from "@/helpers/cache/vendors";
import { notify } from "@/helpers/notify";
import type { EventTask } from "@/helpers/tasks/types";
import type { VendorPaymentRow, VendorTasksResponse } from "@/helpers/vendors/types";
import { toYmd } from "@/helpers/tasks/dueDate";

export default defineComponent({
  name: "VendorTasksSection",
  props: {
    eventId: { type: Number, required: true },
    eventVendorId: { type: Number, required: true },
    vendorName: { type: String, default: "" },
    refreshKey: { type: Number, default: 0 },
  },
  emits: ["open-suggestions", "changed"],
  setup(props, { emit }) {
    const loading = ref(false);
    const data = ref<VendorTasksResponse | null>(null);
    const quickMode = ref<"task" | "meeting" | "payment" | null>(null);
    const qTitle = ref("");
    const qDate = ref(toYmd(new Date()));
    const qTime = ref("12:00");
    const qLocation = ref("");
    const qAmount = ref<number | null>(null);
    const savingQuick = ref(false);

    const counts = computed(() => {
      const list = data.value?.tasks || [];
      return {
        open: list.filter((t) => t.status !== "done").length,
        done: list.filter((t) => t.status === "done").length,
        late: list.filter((t) => t.is_late).length,
      };
    });

    async function load() {
      if (!props.eventId || !props.eventVendorId) return;
      loading.value = true;
      try {
        data.value = await vendorsApi.vendorTasks(props.eventId, props.eventVendorId);
      } catch {
        data.value = null;
      } finally {
        loading.value = false;
      }
    }

    watch(
      () => [props.eventId, props.eventVendorId, props.refreshKey],
      () => {
        void load();
      },
      { immediate: true }
    );

    function openQuick(mode: "task" | "meeting" | "payment") {
      quickMode.value = mode;
      qTitle.value = mode === "payment" ? "מקדמה" : "";
      qDate.value = toYmd(new Date());
      qTime.value = "12:00";
      qLocation.value = "";
      qAmount.value = null;
    }

    async function submitQuick() {
      if (!qTitle.value.trim() || !qDate.value) return;
      savingQuick.value = true;
      try {
        if (quickMode.value === "payment") {
          let expId = data.value?.mine?.budget_expense_id || null;
          if (!expId) {
            const linked = await vendorsApi.linkBudget(props.eventId, props.eventVendorId);
            expId = linked.mine.budget_expense_id;
          }
          if (!expId) {
            notify({ type: "error", text: "לא ניתן לקשר את הספק לתקציב" });
            return;
          }
          await budgetApi.createPayment(props.eventId, expId, {
            label: qTitle.value.trim(),
            amount: Number(qAmount.value || 0),
            due_date: qDate.value,
          });
          invalidateBudget(props.eventId);
          notify({ type: "success", text: "התשלום נוסף לתקציב ולמשימות" });
        } else {
          await tasksApi.create(props.eventId, {
            title: qTitle.value.trim(),
            kind: quickMode.value === "meeting" ? "meeting" : "task",
            category: "vendors",
            pinned_due_date: qDate.value,
            due_time: quickMode.value === "meeting" ? qTime.value || null : null,
            duration_minutes: quickMode.value === "meeting" ? 60 : null,
            location: quickMode.value === "meeting" ? qLocation.value.trim() || null : null,
            event_vendor_id: props.eventVendorId,
            vendor_name: props.vendorName || null,
            vendor_link_state: "linked",
          });
          notify({ type: "success", text: quickMode.value === "meeting" ? "הפגישה נקבעה" : "המשימה נוספה" });
        }
        quickMode.value = null;
        invalidateVendors(props.eventId, ["mine"]);
        await load();
        emit("changed");
      } catch {
        notify({ type: "error", text: "השמירה נכשלה" });
      } finally {
        savingQuick.value = false;
      }
    }

    async function toggleTask(t: EventTask) {
      const next = t.status === "done" ? "todo" : "done";
      if (t.payment_id) {
        const msg =
          next === "done"
            ? "סימון משימת התשלום כהושלמה יסמן את התשלום כ׳שולם׳ גם בתקציב. להמשיך?"
            : "פתיחת משימת התשלום מחדש תבטל את סימון ׳שולם׳ בתקציב. להמשיך?";
        if (!window.confirm(msg)) return;
      }
      try {
        await tasksApi.setStatus(props.eventId, t.id, next);
        if (t.payment_id) invalidateBudget(props.eventId);
        invalidateVendors(props.eventId, ["mine"]);
        await load();
        emit("changed");
      } catch {
        notify({ type: "error", text: "עדכון המשימה נכשל" });
      }
    }

    async function togglePayment(p: VendorPaymentRow) {
      const nextPaid = !p.paid_at;
      try {
        if (nextPaid) {
          await budgetApi.markPaid(props.eventId, p.expense_id, p.id, toYmd(new Date()));
        } else {
          await budgetApi.markUnpaid(props.eventId, p.expense_id, p.id);
        }
        invalidateBudget(props.eventId);
        invalidateVendors(props.eventId, ["mine"]);
        await load();
        emit("changed");
        notify({ type: "success", text: nextPaid ? "התשלום סומן כשולם" : "סימון התשלום בוטל" });
      } catch {
        notify({ type: "error", text: "עדכון התשלום נכשל" });
      }
    }

    return {
      loading,
      data,
      counts,
      quickMode,
      qTitle,
      qDate,
      qTime,
      qLocation,
      qAmount,
      savingQuick,
      openQuick,
      submitQuick,
      toggleTask,
      togglePayment,
    };
  },
});
</script>

<style scoped lang="scss">
.vts {
  margin-top: 16px;
  padding: 16px;
}
.vts-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 12px;
  h3 { margin: 0 0 2px; font-size: 1.05rem; }
}
.vts-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.vts-late { color: #a33; font-weight: 700; }
.vts-quick {
  background: #f7f1e8;
  border: 1px solid rgba(22, 19, 16, 0.12);
  border-radius: 12px;
  padding: 12px;
  margin-bottom: 14px;
}
.vts-q-title {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 8px;
}
.vts-q-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  .inp { flex: 1 1 140px; }
}
.vts-block {
  margin-top: 12px;
  h4 { margin: 0 0 8px; font-size: 0.92rem; color: #5e564e; }
}
.vts-list {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.vts-row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 11px;
  border-radius: 10px;
  background: #faf7f2;
  border: 1px solid rgba(22, 19, 16, 0.08);
  &.done b { text-decoration: line-through; color: #5e564e; }
  &.late { border-inline-start: 3px solid #a33; }
  &.pay-row { border-inline-start: 3px solid #47785c; }
}
.vts-chk {
  width: 24px;
  height: 24px;
  flex: none;
  border-radius: 50%;
  border: 2px solid #8e806e;
  background: #fff;
  display: grid;
  place-items: center;
  cursor: pointer;
  &.done {
    background: #2f6b4f;
    border-color: #2f6b4f;
    color: #fff;
    span { color: #fff; }
  }
}
.vts-row-main {
  flex: 1;
  min-width: 0;
  b { display: block; font-size: 0.9rem; }
}
.vts-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
  font-size: 0.78rem;
  color: #5e564e;
  margin-top: 2px;
}
.vts-badge {
  border-radius: 999px;
  padding: 1px 7px;
  font-size: 0.72rem;
  font-weight: 700;
  &.pay { background: #dff1e5; color: #14502f; }
  &.meet { background: #e5e9f4; color: #273657; }
}
.vts-empty {
  color: #5e564e;
  font-size: 0.85rem;
  margin: 4px 0 8px;
}
</style>
