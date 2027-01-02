<template>
  <Teleport to="body">
    <div v-if="open" class="tasks-scrim" @click="$emit('close')" />
    <aside
      v-if="open"
      class="tasks-drawer gs-ui"
      role="dialog"
      aria-modal="true"
      data-testid="task-drawer"
      :aria-label="model.id ? 'עריכת משימה' : 'משימה חדשה'"
    >
      <header class="dr-head">
        <h2>{{ model.id ? "עריכת משימה" : "משימה חדשה" }}</h2>
        <button class="gs-btn gs-btn-ghost" type="button" aria-label="סגור" @click="$emit('close')">×</button>
      </header>
      <div class="dr-body">
        <div v-if="isPaymentTask" class="pay-banner">
          <b>מסונכרן עם תשלום בתקציב</b>
          <span>שינוי תאריך, סכום או סימון השלמה יעדכן גם את התשלום בתקציב.</span>
        </div>

        <label class="fld">
          <span>כותרת</span>
          <input v-model="model.title" class="gs-input" type="text" required data-testid="drawer-title" />
        </label>

        <div class="row2">
          <label class="fld">
            <span>סוג</span>
            <DsSelect v-model="model.kind" class="gs-select" :disabled="isPaymentTask" @change="onKindChange">
              <option value="task">משימה</option>
              <option value="meeting">פגישה</option>
            </DsSelect>
          </label>
          <label class="fld">
            <span>קטגוריה</span>
            <DsSelect v-model="model.category" class="gs-select">
              <option v-for="c in categories" :key="c" :value="c">{{ categoryLabel(c) }}</option>
            </DsSelect>
          </label>
        </div>

        <div class="row2">
          <label class="fld">
            <span>עדיפות</span>
            <DsSelect v-model="model.priority" class="gs-select">
              <option value="high">גבוהה</option>
              <option value="medium">בינונית</option>
              <option value="low">נמוכה</option>
            </DsSelect>
          </label>
          <label class="fld">
            <span>סטטוס</span>
            <DsSelect v-model="model.status" class="gs-select">
              <option value="todo">לביצוע</option>
              <option value="in_progress">בביצוע</option>
              <option value="done">הושלם</option>
            </DsSelect>
          </label>
        </div>

        <div class="row2">
          <label class="fld">
            <span>אחראי/ת</span>
            <input v-model="model.owner_label" class="gs-input" type="text" placeholder="שם חופשי" />
          </label>
          <label class="fld">
            <span>שעה (אופציונלי)</span>
            <input v-model="model.due_time" class="gs-input" type="time" />
          </label>
        </div>

        <div v-if="model.kind === 'meeting'" class="row2">
          <label class="fld">
            <span>משך פגישה</span>
            <DsSelect v-model.number="model.duration_minutes" class="gs-select">
              <option :value="30">30 דקות</option>
              <option :value="60">שעה</option>
              <option :value="90">שעה וחצי</option>
              <option :value="120">שעתיים</option>
            </DsSelect>
          </label>
          <label class="fld">
            <span>מיקום / קישור</span>
            <input v-model="model.location" class="gs-input" type="text" placeholder="כתובת או Zoom" />
          </label>
        </div>

        <fieldset class="fld">
          <legend>מועד יחסי</legend>
          <div class="row3">
            <input v-model.number="model.offset_value" class="gs-input" type="number" min="0" :disabled="model.offset_dir === 'on' || pinOn" />
            <DsSelect v-model="model.offset_unit" class="gs-select" :disabled="model.offset_dir === 'on' || pinOn">
              <option value="day">ימים</option>
              <option value="week">שבועות</option>
              <option value="month">חודשים</option>
            </DsSelect>
            <DsSelect v-model="model.offset_dir" class="gs-select" :disabled="pinOn">
              <option value="before">לפני</option>
              <option value="on">ביום</option>
              <option value="after">אחרי</option>
            </DsSelect>
          </div>
          <p class="hint">תאריך מחושב: {{ computedDue }}</p>
          <label class="chk-row">
            <input v-model="pinOn" type="checkbox" :disabled="isPaymentTask" @change="togglePin" />
            <span>תאריך קבוע (לא זז בשינוי תאריך האירוע)</span>
          </label>
          <input v-if="pinOn" v-model="model.pinned_due_date" class="gs-input" type="date" />
        </fieldset>

        <label class="fld">
          <span>{{ isPaymentTask ? "סכום תשלום (₪)" : "עלות משוערת (₪)" }}</span>
          <input v-model.number="model.est_cost" class="gs-input" type="number" min="0" />
        </label>

        <div class="fld">
          <span>ספק</span>
          <TaskVendorCombobox
            :vendors="vendors"
            :event-vendor-id="model.event_vendor_id"
            :vendor-name="model.vendor_name"
            :link-state="model.vendor_link_state"
            :readonly="isPaymentTask"
            @update:eventVendorId="model.event_vendor_id = $event"
            @update:vendorName="model.vendor_name = $event"
            @update:linkState="model.vendor_link_state = $event"
            @create-custom="$emit('create-custom', $event)"
            @open-vendor="$emit('open-vendor', $event)"
          />
        </div>

        <label class="fld">
          <span>הערות</span>
          <textarea v-model="model.notes" class="gs-input" rows="3" />
        </label>

        <div class="fld">
          <div class="cl-head">
            <span>צ׳קליסט</span>
            <button class="gs-btn gs-btn-sm" type="button" @click="model.checklist.push({ text: '', is_done: false })">+</button>
          </div>
          <div v-for="(c, i) in model.checklist" :key="i" class="cl-row">
            <input v-model="c.is_done" type="checkbox" />
            <input v-model="c.text" class="gs-input" type="text" />
            <button class="gs-btn gs-btn-ghost gs-btn-sm" type="button" @click="model.checklist.splice(i, 1)">×</button>
          </div>
        </div>
        <p v-if="model.ai_reason" class="ai-reason">הצעת AI: {{ model.ai_reason }}</p>
      </div>
      <div class="dr-foot">
        <button v-if="model.id" class="gs-btn" type="button" @click="$emit('delete')">מחיקה</button>
        <span class="sp" />
        <button class="gs-btn" type="button" @click="$emit('close')">ביטול</button>
        <button class="gs-btn gs-btn-deep" type="button" :disabled="!model.title.trim()" data-testid="drawer-save" @click="$emit('save', payload())">שמירה</button>
      </div>
    </aside>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, PropType, reactive, watch, computed, ref } from "vue";
import { CATEGORY_LABELS, EventTask, TaskChecklistItem, TaskKind, VendorLinkState } from "@/helpers/tasks/types";
import type { MyVendorItem } from "@/helpers/vendors/types";
import { formatDueHe, shiftPreview, toYmd } from "@/helpers/tasks/dueDate";
import TaskVendorCombobox from "./TaskVendorCombobox.vue";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

export interface TaskPrefill {
  pinned_due_date?: string | null;
  due_time?: string | null;
  kind?: TaskKind;
  event_vendor_id?: number | null;
  vendor_name?: string | null;
  category?: string;
}

type Draft = {
  id: number | null;
  title: string;
  kind: TaskKind;
  category: string;
  status: string;
  priority: string;
  owner_label: string;
  offset_value: number;
  offset_unit: string;
  offset_dir: string;
  pinned_due_date: string | null;
  due_time: string;
  duration_minutes: number | null;
  location: string;
  est_cost: number | null;
  event_vendor_id: number | null;
  vendor_name: string;
  vendor_link_state: VendorLinkState | null;
  notes: string;
  ai_reason: string | null;
  checklist: TaskChecklistItem[];
  updated_at: string | null;
};

function empty(): Draft {
  return {
    id: null,
    title: "",
    kind: "task",
    category: "plan",
    status: "todo",
    priority: "medium",
    owner_label: "",
    offset_value: 1,
    offset_unit: "week",
    offset_dir: "before",
    pinned_due_date: null,
    due_time: "",
    duration_minutes: 60,
    location: "",
    est_cost: null,
    event_vendor_id: null,
    vendor_name: "",
    vendor_link_state: null,
    notes: "",
    ai_reason: null,
    checklist: [],
    updated_at: null,
  };
}

export default defineComponent({
  name: "TaskDrawer",
  components: { DsSelect, TaskVendorCombobox },
  props: {
    open: { type: Boolean, default: false },
    task: { type: Object as PropType<EventTask | null>, default: null },
    prefill: { type: Object as PropType<TaskPrefill | null>, default: null },
    vendors: { type: Array as PropType<MyVendorItem[]>, default: () => [] },
    eventDate: { type: String as PropType<string | null>, default: null },
    categories: { type: Array as PropType<string[]>, default: () => Object.keys(CATEGORY_LABELS) },
    newlyCreatedVendor: { type: Object as PropType<MyVendorItem | null>, default: null },
  },
  emits: ["close", "save", "delete", "create-custom", "open-vendor"],
  setup(props) {
    const model = reactive<Draft>(empty());
    const pinOn = ref(false);
    const isPaymentTask = computed(() => !!props.task?.payment_id);

    watch(
      () => [props.open, props.task, props.prefill] as const,
      () => {
        if (!props.open) return;
        if (props.task) {
          Object.assign(model, {
            id: props.task.id,
            title: props.task.title,
            kind: props.task.kind || "task",
            category: props.task.category,
            status: props.task.status,
            priority: props.task.priority,
            owner_label: props.task.owner_label || "",
            offset_value: props.task.offset_value,
            offset_unit: props.task.offset_unit,
            offset_dir: props.task.offset_dir,
            pinned_due_date: props.task.pinned_due_date,
            due_time: props.task.due_time || "",
            duration_minutes: props.task.duration_minutes || 60,
            location: props.task.location || "",
            est_cost: props.task.est_cost,
            event_vendor_id: props.task.event_vendor_id ?? null,
            vendor_name: props.task.event_vendor?.name || props.task.vendor_name || "",
            vendor_link_state: props.task.vendor_link_state ?? null,
            notes: props.task.notes || "",
            ai_reason: props.task.ai_reason,
            checklist: (props.task.checklist || []).map((c) => ({ ...c })),
            updated_at: props.task.updated_at || null,
          });
          pinOn.value = !!props.task.pinned_due_date;
        } else {
          Object.assign(model, empty());
          if (props.prefill) {
            if (props.prefill.kind) model.kind = props.prefill.kind;
            if (props.prefill.pinned_due_date) {
              model.pinned_due_date = props.prefill.pinned_due_date;
            }
            if (props.prefill.due_time) model.due_time = props.prefill.due_time;
            if (props.prefill.event_vendor_id) {
              model.event_vendor_id = props.prefill.event_vendor_id;
              model.vendor_link_state = "linked";
            }
            if (props.prefill.vendor_name) model.vendor_name = props.prefill.vendor_name;
            if (props.prefill.category) model.category = props.prefill.category;
          }
          pinOn.value = !!model.pinned_due_date || model.kind === "meeting";
          if (pinOn.value && !model.pinned_due_date) {
            model.pinned_due_date = props.eventDate || toYmd(new Date());
          }
        }
      },
      { immediate: true }
    );

    watch(
      () => props.newlyCreatedVendor,
      (v) => {
        if (!v || !props.open) return;
        model.event_vendor_id = v.id;
        model.vendor_name = v.vendor?.name || v.name || "";
        model.vendor_link_state = "linked";
      }
    );

    const computedDue = computed(() => {
      if (model.pinned_due_date) return formatDueHe(model.pinned_due_date);
      if (!props.eventDate) return "—";
      return formatDueHe(
        toYmd(shiftPreview(props.eventDate, model.offset_value, model.offset_unit, model.offset_dir))
      );
    });

    function onKindChange() {
      if (model.kind === "meeting" && !pinOn.value) {
        pinOn.value = true;
        togglePin();
      }
    }

    function togglePin() {
      if (pinOn.value) {
        if (!model.pinned_due_date && props.eventDate) {
          model.pinned_due_date = toYmd(
            shiftPreview(props.eventDate, model.offset_value, model.offset_unit, model.offset_dir)
          );
        } else if (!model.pinned_due_date) {
          model.pinned_due_date = toYmd(new Date());
        }
      } else {
        model.pinned_due_date = null;
      }
    }

    function payload() {
      const out: Record<string, unknown> = {
        title: model.title.trim(),
        kind: model.kind,
        category: model.category,
        status: model.status,
        priority: model.priority,
        owner_label: model.owner_label || null,
        offset_value: model.offset_dir === "on" ? 0 : model.offset_value,
        offset_unit: model.offset_unit,
        offset_dir: model.offset_dir,
        pinned_due_date: pinOn.value ? model.pinned_due_date : null,
        due_time: model.due_time || null,
        duration_minutes: model.kind === "meeting" ? model.duration_minutes || 60 : null,
        location: model.kind === "meeting" ? model.location.trim() || null : null,
        est_cost: model.est_cost,
        event_vendor_id: model.event_vendor_id,
        vendor_name: model.vendor_name.trim() || null,
        vendor_link_state: model.vendor_link_state,
        notes: model.notes || null,
        checklist: model.checklist.filter((c) => c.text.trim()),
      };
      if (model.id && model.updated_at) {
        out.expected_updated_at = model.updated_at;
      }
      return out;
    }

    return {
      model,
      pinOn,
      isPaymentTask,
      computedDue,
      onKindChange,
      togglePin,
      payload,
      categoryLabel: (c: string) => CATEGORY_LABELS[c] || c,
    };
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
.tasks-drawer {
  position: fixed;
  top: 0;
  bottom: 0;
  inset-inline-end: 0;
  width: min(450px, 100vw);
  background: #faf7f2;
  z-index: 1201;
  display: flex;
  flex-direction: column;
  box-shadow: -8px 0 32px rgba(0, 0, 0, 0.14);
  direction: rtl;
}
.dr-head,
.dr-foot {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 14px 16px;
  border-bottom: 1px solid rgba(0, 0, 0, 0.08);
}
.dr-foot {
  border-bottom: 0;
  border-top: 1px solid rgba(0, 0, 0, 0.08);
  margin-top: auto;
}
.dr-head h2 {
  margin: 0;
  font-size: 1.1rem;
}
.dr-body {
  padding: 14px 16px;
  overflow: auto;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.pay-banner {
  background: #e0efe5;
  color: #16472e;
  border-radius: 10px;
  padding: 9px 12px;
  font-size: 0.82rem;
  b, span { display: block; color: inherit; }
}
.fld {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 0.85rem;
}
.row2 {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}
.row3 {
  display: grid;
  grid-template-columns: 1fr 1fr 1fr;
  gap: 8px;
}
.hint {
  margin: 6px 0 0;
  color: #666;
  font-size: 0.8rem;
}
.chk-row {
  display: flex;
  gap: 8px;
  align-items: center;
  margin-top: 8px;
}
.cl-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.cl-row {
  display: flex;
  gap: 6px;
  align-items: center;
  margin-top: 6px;
}
.sp {
  flex: 1;
}
.ai-reason {
  background: #f0e8d8;
  padding: 8px 10px;
  border-radius: 8px;
  font-size: 0.85rem;
}
</style>
