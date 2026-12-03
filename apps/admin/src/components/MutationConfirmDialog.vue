<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { useMutationGuardStore } from "@/stores/mutation-guard-store";
import { useEnvironmentStore } from "@/stores/environment-store";

const guard = useMutationGuardStore();
const environment = useEnvironmentStore();
const { pending } = storeToRefs(guard);
const typed = ref("");
const typeInput = ref<HTMLInputElement | null>(null);

watch(pending, async (value) => {
  typed.value = "";
  if (value?.requireTyping) {
    await nextTick();
    typeInput.value?.focus();
  }
});

const canConfirm = computed(() => {
  const value = pending.value;
  if (!value) return false;
  if (!value.requireTyping) return true;
  return typed.value.trim() === (value.typeToConfirm ?? "").trim();
});

function confirm() {
  if (canConfirm.value) guard.settle(true);
}
</script>

<template>
  <div v-if="pending" class="dialog-backdrop" @click.self="guard.settle(false)" @keydown.esc="guard.settle(false)">
    <div
      class="dialog-card"
      :class="{ 'is-prod-confirm': pending.isProd }"
      role="dialog"
      aria-modal="true"
      aria-labelledby="mutation-title"
    >
      <p v-if="pending.isProd" class="prod-dialog-tag">PROD · {{ environment.meta.apiUrl }}</p>
      <h2 id="mutation-title" class="dialog-title">{{ pending.title }}</h2>
      <div class="dialog-body">
        <p v-for="(line, index) in pending.lines" :key="index">{{ line }}</p>
        <p v-if="pending.isProd">השינוי יישמר בשרת הייצור ויתועד ביומן הפעולות.</p>
        <label v-if="pending.requireTyping" class="type-confirm">
          <span class="field-label">
            כדי לאשר, צריך להקליד <strong dir="ltr">{{ pending.typeToConfirm }}</strong>
          </span>
          <input
            ref="typeInput"
            v-model="typed"
            class="field-control"
            type="text"
            dir="ltr"
            autocomplete="off"
            spellcheck="false"
            @keydown.enter.prevent="confirm"
          />
        </label>
      </div>
      <div class="dialog-actions">
        <button type="button" class="action-button action-button-ghost" @click="guard.settle(false)">
          ביטול
        </button>
        <button
          type="button"
          class="action-button"
          :class="pending.destructive || pending.isProd ? 'action-button-danger' : 'action-button-primary'"
          :disabled="!canConfirm"
          :aria-disabled="canConfirm ? 'false' : 'true'"
          @click="confirm"
        >
          {{ pending.confirmLabel }}
        </button>
      </div>
    </div>
  </div>
</template>
