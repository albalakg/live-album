<script setup lang="ts">
const props = withDefaults(
  defineProps<{
    label: string;
    hint?: string;
    note?: string;
    modelValue: boolean;
    disabled?: boolean;
    tooltip?: string;
  }>(),
  { hint: "", note: "", disabled: false, tooltip: "" }
);

const emit = defineEmits<{
  "update:modelValue": [value: boolean];
}>();

function toggle() {
  if (props.disabled) return;
  emit("update:modelValue", !props.modelValue);
}
</script>

<template>
  <div class="feature-row">
    <div>
      <div class="kv-value">{{ label }}</div>
      <div v-if="hint" class="kv-label">{{ hint }}</div>
      <div v-if="note" class="feature-note">{{ note }}</div>
    </div>
    <span class="has-tooltip">
      <button
        type="button"
        class="toggle-button"
        :class="{ 'is-on': modelValue }"
        :disabled="disabled"
        :aria-pressed="modelValue"
        :aria-label="label"
        @click="toggle"
      >
        <span class="toggle-knob" />
      </button>
      <span v-if="disabled && tooltip" class="tooltip-bubble" role="tooltip">{{ tooltip }}</span>
    </span>
  </div>
</template>
