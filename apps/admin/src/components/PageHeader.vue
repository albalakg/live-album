<script setup lang="ts">
defineProps<{
  title: string;
  subtitle?: string;
}>();
</script>

<template>
  <header class="page-header">
    <div>
      <p v-if="$slots.back" class="back-wrap">
        <slot name="back" />
      </p>
      <h1 class="page-title">{{ title }}</h1>
      <p v-if="subtitle" class="page-sub">{{ subtitle }}</p>
    </div>
    <div v-if="$slots.actions" class="actions-stack">
      <slot name="actions" />
    </div>
  </header>
</template>

<style scoped>
.back-wrap {
  margin: 0;
}
</style>
