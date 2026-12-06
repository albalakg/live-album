<script setup lang="ts">
import { computed, ref } from "vue";

const props = defineProps<{
  title: string;
  confirmLabel: string;
  required?: boolean;
  busy?: boolean;
}>();

const emit = defineEmits<{
  (e: "cancel"): void;
  (e: "confirm", reason: string): void;
}>();

const reason = ref("");
const canSubmit = computed(() => !props.busy && (!props.required || reason.value.trim().length >= 3));

function submit() {
  if (canSubmit.value) emit("confirm", reason.value.trim());
}
</script>

<template>
  <div class="dialog-backdrop" @click.self="emit('cancel')" @keydown.esc="emit('cancel')">
    <div class="dialog-card" role="dialog" aria-modal="true" aria-labelledby="vendor-reason-title">
      <h2 id="vendor-reason-title" class="dialog-title">{{ title }}</h2>
      <form class="form-grid" @submit.prevent="submit">
        <label>
          <span class="field-label">סיבה{{ required ? "" : " (לא חובה)" }}</span>
          <textarea v-model="reason" class="field-control" rows="3" maxlength="500" />
        </label>
        <div class="dialog-actions">
          <button type="button" class="action-button action-button-ghost" @click="emit('cancel')">ביטול</button>
          <button
            type="submit"
            class="action-button action-button-danger"
            :disabled="!canSubmit"
            :aria-disabled="canSubmit ? 'false' : 'true'"
          >
            {{ confirmLabel }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
