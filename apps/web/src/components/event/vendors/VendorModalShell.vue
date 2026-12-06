<template>
  <div v-if="open" class="modal-bg" @click.self="$emit('close')">
    <div class="modal" role="dialog" aria-modal="true" :aria-labelledby="titleId">
      <button type="button" class="x" aria-label="סגירה" @click="$emit('close')"><span v-html="ICONS.close" /></button>
      <h2 :id="titleId">{{ title }}</h2>
      <p v-if="lede" class="sub">{{ lede }}</p>
      <slot />
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, onMounted, onUnmounted } from "vue";
import { ICONS } from "@/helpers/vendors/icons";

export default defineComponent({
  name: "VendorModalShell",
  props: {
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    lede: { type: String, default: "" },
    titleId: { type: String, default: "vendor-modal-title" },
  },
  emits: ["close"],
  setup(props, { emit }) {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape" && props.open) emit("close");
    };
    onMounted(() => window.addEventListener("keydown", onKey));
    onUnmounted(() => window.removeEventListener("keydown", onKey));
    return { ICONS };
  },
});
</script>
