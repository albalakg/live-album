<template>
  <div v-if="open" class="modal-back" @click.self="$emit('close')">
    <div class="modal" role="dialog" aria-modal="true" :aria-labelledby="titleId">
      <h2 :id="titleId">{{ title }}</h2>
      <p v-if="lede" class="modal-lede" v-html="lede" />
      <slot />
      <p v-if="error" class="form-err" role="alert">{{ error }}</p>
      <div class="modal-actions">
        <button
          v-if="deletable"
          type="button"
          class="btn btn-danger"
          @click="$emit('delete')"
        >
          <span v-html="ICONS.trash" />
          מחיקה
        </button>
        <span class="grow" />
        <button type="button" class="btn btn-ghost" @click="$emit('close')">ביטול</button>
        <button
          v-if="secondaryLabel"
          type="button"
          class="btn btn-danger"
          :disabled="busy"
          @click="$emit('secondary')"
        >
          {{ secondaryLabel }}
        </button>
        <button
          type="button"
          :class="['btn', dangerConfirm ? 'btn-danger-solid' : 'btn-dark']"
          :disabled="busy"
          @click="$emit('submit')"
        >
          {{ submitLabel }}
        </button>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, onMounted, onUnmounted } from "vue";
import { ICONS } from "@/helpers/budget/constants";

export default defineComponent({
  name: "BudgetModal",
  props: {
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    lede: { type: String, default: "" },
    submitLabel: { type: String, default: "שמירה" },
    secondaryLabel: { type: String, default: "" },
    error: { type: String, default: "" },
    deletable: { type: Boolean, default: false },
    dangerConfirm: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    titleId: { type: String, default: "budget-modal-title" },
  },
  emits: ["close", "submit", "delete", "secondary"],
  setup(props, { emit }) {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape" && props.open) emit("close");
    };
    onMounted(() => document.addEventListener("keydown", onKey));
    onUnmounted(() => document.removeEventListener("keydown", onKey));
    return { ICONS };
  },
});
</script>
