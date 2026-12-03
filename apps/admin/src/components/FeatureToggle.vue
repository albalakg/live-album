<script setup lang="ts">
import { computed } from "vue";
import { useEnvironmentStore } from "@/stores/environment-store";

const props = defineProps<{
  label: string;
  hint?: string;
  modelValue: boolean;
}>();

const emit = defineEmits<{
  "update:modelValue": [value: boolean];
}>();

const environment = useEnvironmentStore();
const isDisabled = computed(() => environment.isReadOnly);
const tip = "פעולות שינוי כבויות בסביבת הייצור עד לאישור";

function toggle() {
  if (isDisabled.value) return;
  emit("update:modelValue", !props.modelValue);
}
</script>

<template>
  <div class="feature-row">
    <div>
      <div class="kv-value">{{ label }}</div>
      <div v-if="hint" class="kv-label">{{ hint }}</div>
    </div>
    <span class="has-tooltip">
      <button
        type="button"
        class="toggle-button"
        :class="{ 'is-on': modelValue }"
        :disabled="isDisabled"
        :aria-pressed="modelValue"
        :aria-label="label"
        @click="toggle"
      >
        <span class="toggle-knob" />
      </button>
      <span v-if="isDisabled" class="tooltip-bubble" role="tooltip">{{ tip }}</span>
    </span>
  </div>
</template>
