<script setup lang="ts">
defineProps<{
  title: string;
}>();

const emit = defineEmits<{
  close: [];
}>();
</script>

<template>
  <div class="dialog-backdrop" @click.self="emit('close')">
    <div class="dialog-card" role="dialog" aria-modal="true" :aria-labelledby="'info-title'">
      <h2 id="info-title" class="dialog-title">{{ title }}</h2>
      <div class="dialog-body">
        <slot />
      </div>
      <div class="dialog-actions">
        <button type="button" class="action-button action-button-primary" @click="emit('close')">
          סגירה
        </button>
      </div>
    </div>
  </div>
</template>
