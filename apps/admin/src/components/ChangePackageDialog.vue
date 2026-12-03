<script setup lang="ts">
import { ref, watch } from "vue";
import { PLAN_LABELS } from "@/mock/sample-data";
import type { PlanSlug } from "@/mock/types";

const props = defineProps<{
  plan: PlanSlug;
}>();

const emit = defineEmits<{
  save: [plan: PlanSlug];
  cancel: [];
}>();

const selected = ref<PlanSlug>(props.plan);
watch(
  () => props.plan,
  (plan) => {
    selected.value = plan;
  }
);
</script>

<template>
  <div class="dialog-backdrop" @click.self="emit('cancel')">
    <div class="dialog-card" role="dialog" aria-modal="true" aria-labelledby="package-title">
      <h2 id="package-title" class="dialog-title">שינוי חבילה</h2>
      <p class="dialog-body">בחירת המסלול תעדכן את מגבלת הקבצים בהדגמה בלבד.</p>
      <div class="form-grid">
        <label v-for="slug in (['demo', 'classic', 'premium'] as PlanSlug[])" :key="slug" class="plan-option">
          <input v-model="selected" type="radio" name="plan" :value="slug" />
          <span>{{ PLAN_LABELS[slug] }}</span>
        </label>
      </div>
      <div class="dialog-actions">
        <button type="button" class="action-button action-button-ghost" @click="emit('cancel')">
          ביטול
        </button>
        <button type="button" class="action-button action-button-primary" @click="emit('save', selected)">
          עדכון החבילה
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.plan-option {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--admin-sand);
  color: var(--admin-ink);
  border-radius: 12px;
  padding: 10px 12px;
  font-weight: 700;
}
</style>
