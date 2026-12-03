<script setup lang="ts">
import { computed } from "vue";

const props = withDefaults(
  defineProps<{
    label: string;
    variant?: "primary" | "secondary" | "danger" | "ghost";
    disabled?: boolean;
    busy?: boolean;
    tooltip?: string;
  }>(),
  {
    variant: "secondary",
    disabled: false,
    busy: false,
    tooltip: "",
  }
);

const emit = defineEmits<{ click: [] }>();

const isDisabled = computed(() => props.disabled || props.busy);

function onClick() {
  if (isDisabled.value) return;
  emit("click");
}
</script>

<template>
  <span class="has-tooltip" :class="{ 'is-blocked': isDisabled && tooltip }">
    <button
      type="button"
      class="action-button"
      :class="`action-button-${variant}`"
      :disabled="isDisabled"
      :aria-disabled="isDisabled ? 'true' : 'false'"
      :aria-busy="busy ? 'true' : 'false'"
      @click="onClick"
    >
      <slot name="icon" />
      {{ busy ? "שומר…" : label }}
    </button>
    <span v-if="disabled && tooltip" class="tooltip-bubble" role="tooltip">{{ tooltip }}</span>
  </span>
</template>
