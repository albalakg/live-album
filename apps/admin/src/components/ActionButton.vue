<script setup lang="ts">
import { computed } from "vue";
import { useEnvironmentStore } from "@/stores/environment-store";

const props = withDefaults(
  defineProps<{
    label: string;
    variant?: "primary" | "secondary" | "danger" | "ghost";
    mutating?: boolean;
    disabled?: boolean;
    tooltip?: string;
  }>(),
  {
    variant: "secondary",
    mutating: true,
    disabled: false,
    tooltip: "",
  }
);

const emit = defineEmits<{ click: [] }>();
const environment = useEnvironmentStore();

const blockedByProd = computed(
  () => props.mutating && environment.isReadOnly
);

const isDisabled = computed(() => props.disabled || blockedByProd.value);

const tip = computed(() => {
  if (blockedByProd.value) {
    return "פעולות שינוי כבויות בסביבת הייצור עד לאישור";
  }
  return props.tooltip;
});

function onClick() {
  if (isDisabled.value) return;
  emit("click");
}
</script>

<template>
  <span
    class="has-tooltip"
    :class="{ 'is-blocked': isDisabled && tip }"
  >
    <button
      type="button"
      class="action-button"
      :class="`action-button-${variant}`"
      :disabled="isDisabled"
      :aria-disabled="isDisabled ? 'true' : 'false'"
      @click="onClick"
    >
      <slot name="icon" />
      {{ label }}
    </button>
    <span v-if="isDisabled && tip" class="tooltip-bubble" role="tooltip">{{ tip }}</span>
  </span>
</template>
