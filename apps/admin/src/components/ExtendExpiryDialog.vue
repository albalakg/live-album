<script setup lang="ts">
import { ref, watch } from "vue";
import { addDaysIso, toDateInputValue } from "@/helpers/format-date";

const props = defineProps<{
  expiresAt: string;
}>();

const emit = defineEmits<{
  save: [iso: string];
  cancel: [];
}>();

const dateValue = ref(toDateInputValue(props.expiresAt));

watch(
  () => props.expiresAt,
  (value) => {
    dateValue.value = toDateInputValue(value);
  }
);

function applyDays(days: number) {
  dateValue.value = toDateInputValue(addDaysIso(props.expiresAt, days));
}

function save() {
  emit("save", `${dateValue.value}T23:59:00+02:00`);
}
</script>

<template>
  <div class="dialog-backdrop" @click.self="emit('cancel')">
    <div class="dialog-card" role="dialog" aria-modal="true" aria-labelledby="expiry-title">
      <h2 id="expiry-title" class="dialog-title">הארכת תוקף</h2>
      <div class="form-grid">
        <div class="actions-stack">
          <button type="button" class="action-button action-button-secondary" @click="applyDays(30)">
            +30 ימים
          </button>
          <button type="button" class="action-button action-button-secondary" @click="applyDays(90)">
            +90 ימים
          </button>
          <button type="button" class="action-button action-button-secondary" @click="applyDays(365)">
            +שנה
          </button>
        </div>
        <label>
          <span class="field-label">תאריך תפוגה חדש</span>
          <input v-model="dateValue" class="field-control" type="date" />
        </label>
      </div>
      <div class="dialog-actions">
        <button type="button" class="action-button action-button-ghost" @click="emit('cancel')">
          ביטול
        </button>
        <button type="button" class="action-button action-button-primary" @click="save">
          שמירת התאריך
        </button>
      </div>
    </div>
  </div>
</template>
