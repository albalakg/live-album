<template>
  <VendorModalShell :open="open" :title="item ? 'עריכה: ' + (item.vendor?.name || '') : ''" title-id="vendor-mine-edit-title" @close="$emit('close')">
    <form v-if="item" @submit.prevent="submit">
      <div class="two">
        <div class="field">
          <label for="vm-est">הערכת מחיר (₪)</label>
          <input id="vm-est" v-model.number="estPrice" class="inp" type="number" min="0" dir="ltr" :placeholder="item.estimate ? String(item.estimate) : ''" />
        </div>
        <div class="field">
          <label for="vm-agreed">מחיר שסוכם (₪)</label>
          <input id="vm-agreed" v-model.number="agreedPrice" class="inp" type="number" min="0" dir="ltr" />
        </div>
      </div>
      <div class="field">
        <label for="vm-notes">הערות</label>
        <textarea id="vm-notes" v-model="notes" class="txt" rows="3" maxlength="2000" />
      </div>
      <p v-if="item.budget_expense_id" class="tiny muted">ההוצאה המקושרת בתקציב תתעדכן אוטומטית (אם עדיין לא סומנה כשולמה).</p>
      <p v-if="error" class="form-err" role="alert">{{ error }}</p>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" @click="$emit('close')">ביטול</button>
        <button type="submit" class="btn btn-primary" :disabled="busy">שמירה</button>
      </div>
    </form>
  </VendorModalShell>
</template>

<script lang="ts">
import { defineComponent, ref, watch, type PropType } from "vue";
import VendorModalShell from "@/components/event/vendors/VendorModalShell.vue";
import type { MyVendorItem } from "@/helpers/vendors/types";

export default defineComponent({
  name: "VendorMineEditModal",
  components: { VendorModalShell },
  props: {
    open: { type: Boolean, default: false },
    item: { type: Object as PropType<MyVendorItem | null>, default: null },
    busy: { type: Boolean, default: false },
    error: { type: String, default: "" },
  },
  emits: ["close", "save"],
  setup(props, { emit }) {
    const estPrice = ref<number | "" | null>(null);
    const agreedPrice = ref<number | "" | null>(null);
    const notes = ref("");
    watch(
      () => [props.open, props.item],
      () => {
        if (!props.open || !props.item) return;
        estPrice.value = props.item.est_price;
        agreedPrice.value = props.item.agreed_price;
        notes.value = props.item.notes || "";
      },
      { immediate: true }
    );
    const num = (v: number | "" | null) => (v === "" || v === null || Number.isNaN(v) ? null : Math.round(v));
    function submit() {
      emit("save", { est_price: num(estPrice.value), agreed_price: num(agreedPrice.value), notes: notes.value.trim() || null });
    }
    return { estPrice, agreedPrice, notes, submit };
  },
});
</script>
