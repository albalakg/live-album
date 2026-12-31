<template>
  <VendorModalShell
    :open="open"
    :title="modalTitle"
    title-id="vendor-suggestions-title"
    @close="$emit('close')"
  >
    <div v-if="loading" class="vs-loading" aria-busy="true">טוען משימות מוצעות…</div>
    <form v-else-if="data" class="vs-form" data-testid="vendor-suggestions-modal" @submit.prevent="submit">
      <p class="vs-sub">
        {{
          data.status === "declined"
            ? "הספק סומן כ׳ירד מהפרק׳. אפשר לנתק משימות פתוחות שמקושרות אליו:"
            : "בחרו אילו משימות להוסיף או לקשר לספק בעקבות שינוי הסטטוס:"
        }}
      </p>

      <div v-if="createRows.length" class="vs-sec">
        <h4>משימות חדשות להוספה</h4>
        <label v-for="(row, i) in createRows" :key="row.key" class="vs-item">
          <input v-model="row.checked" type="checkbox" :data-testid="'sug-create-' + i" />
          <div class="vs-item-main">
            <b>{{ row.title }}</b>
            <small>
              יעד: {{ row.due_date }}
              <template v-if="row.already_has_deposit_payment"> · כבר קיים תשלום מקדמה בתקציב</template>
            </small>
          </div>
        </label>
      </div>

      <div v-if="linkRows.length" class="vs-sec">
        <h4>משימות תבנית קיימות בקטגוריה — לקשר לספק?</h4>
        <label v-for="row in linkRows" :key="row.id" class="vs-item">
          <input v-model="row.checked" type="checkbox" />
          <div class="vs-item-main">
            <b>{{ row.title }}</b>
            <small v-if="row.due_date">יעד: {{ row.due_date }}</small>
          </div>
        </label>
      </div>

      <div v-if="detachRows.length" class="vs-sec">
        <h4>משימות פתוחות מקושרות לספק — לנתק?</h4>
        <label v-for="row in detachRows" :key="row.id" class="vs-item">
          <input v-model="row.checked" type="checkbox" />
          <div class="vs-item-main">
            <b>{{ row.title }}</b>
            <small v-if="row.due_date">יעד: {{ row.due_date }}</small>
          </div>
        </label>
      </div>

      <p v-if="!createRows.length && !linkRows.length && !detachRows.length" class="vs-empty">
        אין משימות חדשות להצעה עבור סטטוס זה.
      </p>

      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" @click="$emit('close')">דילוג</button>
        <button type="submit" class="btn btn-primary" :disabled="busy || !hasSelection" data-testid="sug-apply">
          {{ busy ? "שומר…" : "החלה (" + selectedCount + ")" }}
        </button>
      </div>
    </form>
  </VendorModalShell>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, ref, watch } from "vue";
import VendorModalShell from "@/components/event/vendors/VendorModalShell.vue";
import { STATUS_META } from "@/helpers/vendors/format";
import type { VendorTaskSuggestionsResponse } from "@/helpers/vendors/types";

type CreateRow = {
  key: string;
  title: string;
  due_date: string;
  already_has_deposit_payment: boolean;
  checked: boolean;
};

type TaskRefRow = {
  id: number;
  title: string;
  due_date: string | null;
  checked: boolean;
};

export default defineComponent({
  name: "VendorSuggestionsModal",
  components: { VendorModalShell },
  props: {
    open: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    data: { type: Object as PropType<VendorTaskSuggestionsResponse | null>, default: null },
  },
  emits: ["close", "apply"],
  setup(props, { emit }) {
    const createRows = ref<CreateRow[]>([]);
    const linkRows = ref<TaskRefRow[]>([]);
    const detachRows = ref<TaskRefRow[]>([]);

    watch(
      () => props.data,
      (d) => {
        if (!d) {
          createRows.value = [];
          linkRows.value = [];
          detachRows.value = [];
          return;
        }
        createRows.value = (d.suggestions || []).map((s) => ({
          key: s.key,
          title: s.title,
          due_date: s.due_date || "",
          already_has_deposit_payment: s.already_has_deposit_payment,
          checked: !s.already_has_deposit_payment,
        }));
        linkRows.value = (d.category_candidates || []).map((c) => ({
          id: c.id,
          title: c.title,
          due_date: c.due_date,
          checked: true,
        }));
        detachRows.value = (d.open_tasks_to_review || []).map((t) => ({
          id: t.id,
          title: t.title,
          due_date: t.due_date,
          checked: false,
        }));
      },
      { immediate: true }
    );

    const modalTitle = computed(() => {
      if (!props.data) return "משימות מוצעות";
      const st = STATUS_META[props.data.status]?.label || props.data.status;
      return "משימות עבור " + props.data.vendor_name + " (" + st + ")";
    });

    const selectedCount = computed(
      () =>
        createRows.value.filter((r) => r.checked).length +
        linkRows.value.filter((r) => r.checked).length +
        detachRows.value.filter((r) => r.checked).length
    );
    const hasSelection = computed(() => selectedCount.value > 0);

    function submit() {
      emit("apply", {
        create_keys: createRows.value.filter((r) => r.checked).map((r) => r.key),
        link_task_ids: linkRows.value.filter((r) => r.checked).map((r) => r.id),
        detach_task_ids: detachRows.value.filter((r) => r.checked).map((r) => r.id),
      });
    }

    return {
      createRows,
      linkRows,
      detachRows,
      modalTitle,
      selectedCount,
      hasSelection,
      submit,
    };
  },
});
</script>

<style scoped lang="scss">
.vs-loading { padding: 20px 0; text-align: center; color: #5e564e; }
.vs-sub { margin: 0 0 12px; font-size: 0.9rem; color: #5e564e; }
.vs-sec {
  margin-bottom: 14px;
  h4 { margin: 0 0 8px; font-size: 0.9rem; }
}
.vs-item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px 10px;
  border: 1px solid rgba(22, 19, 16, 0.1);
  border-radius: 10px;
  background: #fff;
  margin-bottom: 6px;
  cursor: pointer;
}
.vs-item-main {
  flex: 1;
  min-width: 0;
  b, small { display: block; }
  b { font-size: 0.88rem; }
  small { font-size: 0.76rem; color: #5e564e; }
}
.vs-empty {
  color: #5e564e;
  font-size: 0.88rem;
  margin: 12px 0;
}
</style>
