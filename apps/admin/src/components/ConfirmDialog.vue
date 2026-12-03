<script setup lang="ts">
withDefaults(
  defineProps<{
    title: string;
    confirmLabel?: string;
    cancelLabel?: string;
    variant?: "primary" | "danger";
    prodLook?: boolean;
  }>(),
  {
    confirmLabel: "אישור",
    cancelLabel: "ביטול",
    variant: "primary",
    prodLook: false,
  }
);

const emit = defineEmits<{
  confirm: [];
  cancel: [];
}>();
</script>

<template>
  <div class="dialog-backdrop" @click.self="emit('cancel')">
    <div
      class="dialog-card"
      :class="{ 'is-prod-confirm': prodLook }"
      role="dialog"
      aria-modal="true"
      :aria-labelledby="'dialog-title'"
    >
      <h2 id="dialog-title" class="dialog-title">{{ title }}</h2>
      <div class="dialog-body">
        <slot />
      </div>
      <div class="dialog-actions">
        <button type="button" class="action-button action-button-ghost" @click="emit('cancel')">
          {{ cancelLabel }}
        </button>
        <button
          type="button"
          class="action-button"
          :class="variant === 'danger' ? 'action-button-danger' : 'action-button-primary'"
          @click="emit('confirm')"
        >
          {{ confirmLabel }}
        </button>
      </div>
    </div>
  </div>
</template>
