<template>
  <Teleport to="body">
    <div v-if="open" class="tasks-scrim" @click="$emit('close')" />
    <aside
      v-if="open"
      class="tasks-drawer gs-ui"
      role="dialog"
      aria-modal="true"
      :aria-label="model.id ? 'עריכת משימה' : 'משימה חדשה'"
    >
      <header class="dr-head">
        <h2>{{ model.id ? "עריכת משימה" : "משימה חדשה" }}</h2>
        <button class="gs-btn gs-btn-ghost" type="button" aria-label="סגור" @click="$emit('close')">×</button>
      </header>
      <div class="dr-body">
        <label class="fld">
          <span>כותרת</span>
          <input v-model="model.title" class="gs-input" type="text" required />
        </label>
        <div class="row2">
          <label class="fld">
            <span>קטגוריה</span>
            <select v-model="model.category" class="gs-select">
              <option v-for="c in categories" :key="c" :value="c">{{ categoryLabel(c) }}</option>
            </select>
          </label>
          <label class="fld">
            <span>עדיפות</span>
            <select v-model="model.priority" class="gs-select">
              <option value="high">גבוהה</option>
              <option value="medium">בינונית</option>
              <option value="low">נמוכה</option>
            </select>
          </label>
        </div>
        <div class="row2">
          <label class="fld">
            <span>סטטוס</span>
            <select v-model="model.status" class="gs-select">
              <option value="todo">לביצוע</option>
              <option value="in_progress">בביצוע</option>
              <option value="done">הושלם</option>
            </select>
          </label>
          <label class="fld">
            <span>אחראי/ת</span>
            <input v-model="model.owner_label" class="gs-input" type="text" placeholder="שם חופשי" />
          </label>
        </div>
        <fieldset class="fld">
          <legend>מועד יחסי</legend>
          <div class="row3">
            <input v-model.number="model.offset_value" class="gs-input" type="number" min="0" :disabled="model.offset_dir === 'on' || !!model.pinned_due_date" />
            <select v-model="model.offset_unit" class="gs-select" :disabled="model.offset_dir === 'on' || !!model.pinned_due_date">
              <option value="day">ימים</option>
              <option value="week">שבועות</option>
              <option value="month">חודשים</option>
            </select>
            <select v-model="model.offset_dir" class="gs-select" :disabled="!!model.pinned_due_date">
              <option value="before">לפני</option>
              <option value="on">ביום</option>
              <option value="after">אחרי</option>
            </select>
          </div>
          <p class="hint">תאריך מחושב: {{ computedDue }}</p>
          <label class="chk-row">
            <input v-model="pinOn" type="checkbox" @change="togglePin" />
            <span>תאריך קבוע (לא זז בשינוי תאריך האירוע)</span>
          </label>
          <input v-if="pinOn" v-model="model.pinned_due_date" class="gs-input" type="date" />
        </fieldset>
        <label class="fld">
          <span>עלות משוערת (₪)</span>
          <input v-model.number="model.est_cost" class="gs-input" type="number" min="0" />
        </label>
        <label class="fld">
          <span>ספק / קטגוריה</span>
          <input v-model="model.vendor_name" class="gs-input" type="text" placeholder="שם ספק" />
        </label>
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
      <footer class="dr-foot">
        <button v-if="model.id" class="gs-btn" type="button" @click="$emit('delete')">מחיקה</button>
        <span class="sp" />
        <button class="gs-btn" type="button" @click="$emit('close')">ביטול</button>
        <button class="gs-btn gs-btn-deep" type="button" :disabled="!model.title.trim()" @click="$emit('save', payload())">שמירה</button>
      </footer>
    </aside>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, PropType, reactive, watch, computed, ref } from "vue";
import { CATEGORY_LABELS, EventTask, TaskChecklistItem } from "@/helpers/tasks/types";
import { formatDueHe, shiftPreview, toYmd } from "@/helpers/tasks/dueDate";

type Draft = {
  id: number | null;
  title: string;
  category: string;
  status: string;
  priority: string;
  owner_label: string;
  offset_value: number;
  offset_unit: string;
  offset_dir: string;
  pinned_due_date: string | null;
  est_cost: number | null;
  vendor_name: string;
  notes: string;
  ai_reason: string | null;
  checklist: TaskChecklistItem[];
};

function empty(): Draft {
  return {
    id: null,
    title: "",
    category: "plan",
    status: "todo",
    priority: "medium",
    owner_label: "",
    offset_value: 1,
    offset_unit: "week",
    offset_dir: "before",
    pinned_due_date: null,
    est_cost: null,
    vendor_name: "",
    notes: "",
    ai_reason: null,
    checklist: [],
  };
}

export default defineComponent({
  name: "TaskDrawer",
  props: {
    open: { type: Boolean, default: false },
    task: { type: Object as PropType<EventTask | null>, default: null },
    eventDate: { type: String as PropType<string | null>, default: null },
    categories: { type: Array as PropType<string[]>, default: () => Object.keys(CATEGORY_LABELS) },
  },
  emits: ["close", "save", "delete"],
  setup(props) {
    const model = reactive<Draft>(empty());
    const pinOn = ref(false);

    watch(
      () => [props.open, props.task] as const,
      () => {
        if (!props.open) return;
        if (props.task) {
          Object.assign(model, {
            id: props.task.id,
            title: props.task.title,
            category: props.task.category,
            status: props.task.status,
            priority: props.task.priority,
            owner_label: props.task.owner_label || "",
            offset_value: props.task.offset_value,
            offset_unit: props.task.offset_unit,
            offset_dir: props.task.offset_dir,
            pinned_due_date: props.task.pinned_due_date,
            est_cost: props.task.est_cost,
            vendor_name: props.task.vendor_name || "",
            notes: props.task.notes || "",
            ai_reason: props.task.ai_reason,
            checklist: (props.task.checklist || []).map((c) => ({ ...c })),
          });
          pinOn.value = !!props.task.pinned_due_date;
        } else {
          Object.assign(model, empty());
          pinOn.value = false;
        }
      },
      { immediate: true }
    );

    const computedDue = computed(() => {
      if (model.pinned_due_date) return formatDueHe(model.pinned_due_date);
      if (!props.eventDate) return "—";
      return formatDueHe(
        toYmd(shiftPreview(props.eventDate, model.offset_value, model.offset_unit, model.offset_dir))
      );
    });

    function togglePin() {
      if (pinOn.value) {
        if (!model.pinned_due_date && props.eventDate) {
          model.pinned_due_date = toYmd(
            shiftPreview(props.eventDate, model.offset_value, model.offset_unit, model.offset_dir)
          );
        }
      } else {
        model.pinned_due_date = null;
      }
    }

    function payload() {
      return {
        title: model.title.trim(),
        category: model.category,
        status: model.status,
        priority: model.priority,
        owner_label: model.owner_label || null,
        offset_value: model.offset_dir === "on" ? 0 : model.offset_value,
        offset_unit: model.offset_unit,
        offset_dir: model.offset_dir,
        pinned_due_date: pinOn.value ? model.pinned_due_date : null,
        est_cost: model.est_cost,
        vendor_name: model.vendor_name || null,
        notes: model.notes || null,
        checklist: model.checklist.filter((c) => c.text.trim()),
      };
    }

    return {
      model,
      pinOn,
      computedDue,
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
  z-index: 80;
}
.tasks-drawer {
  position: fixed;
  top: 0;
  bottom: 0;
  inset-inline-end: 0;
  width: min(420px, 100vw);
  background: #faf7f2;
  z-index: 81;
  display: flex;
  flex-direction: column;
  box-shadow: -8px 0 32px rgba(0, 0, 0, 0.12);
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
