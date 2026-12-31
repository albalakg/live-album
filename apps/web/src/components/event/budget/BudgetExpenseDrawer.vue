<template>
  <div v-if="open" class="scrim" @click.self="$emit('close')">
    <aside class="drawer gs-ui" role="dialog" aria-label="עריכת הוצאה">
      <header>
        <h2>{{ form.id ? "עריכת הוצאה" : "הוצאה חדשה" }}</h2>
        <button class="gs-btn gs-btn-sm" type="button" @click="$emit('close')">סגור</button>
      </header>
      <form class="body" @submit.prevent="save">
        <label>כותרת
          <input v-model="form.title" class="gs-input" required />
        </label>
        <label>קטגוריה
          <DsSelect v-model.number="form.category_id" class="gs-select">
            <option :value="0">ללא</option>
            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
          </DsSelect>
        </label>
        <label>ספק
          <input v-model="form.vendor_name" class="gs-input" />
        </label>
        <label>מצב
          <DsSelect v-model="form.mode" class="gs-select">
            <option value="fixed">סכום קבוע</option>
            <option value="per_head">לאורח</option>
          </DsSelect>
        </label>
        <div class="row2">
          <label v-if="form.mode === 'per_head'">מחיר יחידה
            <input v-model.number="form.unit_price" class="gs-input" type="number" min="0" />
          </label>
          <label v-if="form.mode === 'per_head'">כמות
            <input v-model.number="form.qty" class="gs-input" type="number" min="0" />
          </label>
        </div>
        <div class="row2">
          <label>מתוכנן
            <input v-model.number="form.planned" class="gs-input" type="number" min="0" />
          </label>
          <label>הצעה
            <input v-model.number="form.quote" class="gs-input" type="number" min="0" />
          </label>
          <label>סגור
            <input v-model.number="form.agreed" class="gs-input" type="number" min="0" />
          </label>
        </div>
        <label>סטטוס
          <DsSelect v-model="form.status" class="gs-select">
            <option v-for="(label, key) in STATUS_LABELS" :key="key" :value="key">{{ label }}</option>
          </DsSelect>
        </label>
        <label>הערה
          <textarea v-model="form.note" class="gs-input" rows="3" />
        </label>
        <label class="check">
          <input v-model="form.reserve" type="checkbox" />
          כרית ביטחון (לא נספרת בצפי)
        </label>
        <label class="check">
          <input v-model="form.scale" type="checkbox" />
          משפיע על תחזית לפי אורחים
        </label>

        <div v-if="expense?.quotes?.length" class="quotes">
          <h3>הצעות מחיר</h3>
          <div v-for="q in expense.quotes" :key="q.id" class="quote">
            <div>
              <strong>{{ q.vendor_name }}</strong> · {{ ils(q.amount) }}
              <span v-if="q.includes">{{ q.includes }}</span>
            </div>
            <button
              class="gs-btn gs-btn-sm"
              type="button"
              :disabled="q.picked"
              @click="$emit('pick-quote', expense!.id, q.id)"
            >
              {{ q.picked ? "נבחר" : "בחר" }}
            </button>
          </div>
        </div>

        <div class="acts">
          <button
            v-if="form.id"
            class="gs-btn"
            type="button"
            @click="$emit('delete', form.id)"
          >
            מחיקה
          </button>
          <button class="gs-btn gs-btn-deep" type="submit">שמירה</button>
        </div>
      </form>
    </aside>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType, reactive, watch } from "vue";
import type { BudgetCategory, BudgetExpense, ExpenseMode, ExpenseStatus } from "@/helpers/budget/types";
import { STATUS_LABELS } from "@/helpers/budget/types";
import { ils } from "@/helpers/budget/money";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

export default defineComponent({
  components: { DsSelect },
  name: "BudgetExpenseDrawer",
  props: {
    open: { type: Boolean, default: false },
    expense: { type: Object as PropType<BudgetExpense | null>, default: null },
    categories: { type: Array as PropType<BudgetCategory[]>, default: () => [] },
  },
  emits: ["close", "save", "delete", "pick-quote"],
  setup(props, { emit }) {
    const form = reactive({
      id: 0,
      title: "",
      category_id: 0 as number,
      vendor_name: "",
      mode: "fixed" as ExpenseMode,
      unit_price: null as number | null,
      qty: null as number | null,
      planned: null as number | null,
      quote: null as number | null,
      agreed: null as number | null,
      status: "idea" as ExpenseStatus,
      note: "",
      reserve: false,
      scale: false,
    });

    const reset = () => {
      const e = props.expense;
      form.id = e?.id || 0;
      form.title = e?.title || "";
      form.category_id = e?.category_id || 0;
      form.vendor_name = e?.vendor_name || "";
      form.mode = e?.mode || "fixed";
      form.unit_price = e?.unit_price ?? null;
      form.qty = e?.qty ?? null;
      form.planned = e?.planned ?? null;
      form.quote = e?.quote ?? null;
      form.agreed = e?.agreed ?? null;
      form.status = e?.status || "idea";
      form.note = e?.note || "";
      form.reserve = !!e?.reserve;
      form.scale = !!e?.scale;
    };

    watch(
      () => [props.open, props.expense],
      () => {
        if (props.open) reset();
      },
      { immediate: true }
    );

    const save = () => {
      emit("save", {
        id: form.id || undefined,
        title: form.title,
        category_id: form.category_id || null,
        vendor_name: form.vendor_name || null,
        mode: form.mode,
        unit_price: form.unit_price,
        qty: form.qty,
        planned: form.planned,
        quote: form.quote,
        agreed: form.agreed,
        status: form.status,
        note: form.note || null,
        reserve: form.reserve,
        scale: form.scale,
      });
    };

    return { form, save, STATUS_LABELS, ils };
  },
});
</script>

<style scoped>
.scrim {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.35);
  z-index: 50;
  display: flex;
  justify-content: flex-start;
}
.drawer {
  width: min(440px, 100vw);
  height: 100%;
  background: #fff;
  overflow: auto;
  padding: 1rem 1.1rem 2rem;
  box-shadow: 0 0 24px rgba(0, 0, 0, 0.15);
}
header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}
header h2 {
  margin: 0;
  font-size: 1.15rem;
}
.body {
  display: grid;
  gap: 0.7rem;
}
label {
  display: grid;
  gap: 0.25rem;
  font-size: 0.9rem;
}
.row2 {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
  gap: 0.5rem;
}
.check {
  display: flex;
  align-items: center;
  gap: 0.45rem;
}
.quotes {
  border-top: 1px solid rgba(0, 0, 0, 0.08);
  padding-top: 0.75rem;
}
.quotes h3 {
  margin: 0 0 0.5rem;
  font-size: 0.95rem;
}
.quote {
  display: flex;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.45rem;
  font-size: 0.88rem;
}
.quote span {
  display: block;
  color: var(--gs-muted, #6b6560);
}
.acts {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
  margin-top: 0.5rem;
}
</style>
