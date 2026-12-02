<template>
  <teleport to="body">
    <div class="gm-ui gm-sheet-root">
      <div class="scrim" @click.self="$emit('close')">
        <div class="sheet" :class="'sheet-' + size" :style="sheetStyle" role="dialog" aria-modal="true" :aria-label="title" @keydown.esc="$emit('close')">
          <div class="sheet-head">
            <span v-if="ico" class="tl-ico" style="width: 36px; height: 36px; font-size: 18px">{{ ico }}</span>
            <h3>{{ title }}</h3>
            <button ref="closeBtn" class="x" type="button" aria-label="סגירה" @click="$emit('close')"><MessagesIcon name="x" /></button>
          </div>
          <div class="sheet-body" :style="size === 'wide' ? '' : 'padding-bottom:20px'">
            <slot />
          </div>
          <div v-if="$slots.foot" class="sheet-foot">
            <slot name="foot" />
          </div>
        </div>
      </div>
    </div>
  </teleport>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesIcon from "./MessagesIcon.vue";

export default defineComponent({
  name: "MessagesSheetFrame",
  components: { MessagesIcon },
  props: {
    title: { type: String, required: true },
    ico: { type: String, default: "" },
    /** wide = editor/caterer (side panel on desktop); narrow/medium = centred dialog-like sheet */
    size: { type: String as () => "wide" | "medium" | "narrow", default: "wide" },
  },
  emits: ["close"],
  computed: {
    sheetStyle(): string {
      if (this.size === "narrow") return "max-width:560px;margin-inline:auto";
      if (this.size === "medium") return "max-width:620px;margin-inline:auto";
      return "";
    },
  },
  mounted() {
    document.body.style.overflow = "hidden";
    (this.$refs.closeBtn as HTMLElement | undefined)?.focus();
    document.addEventListener("keydown", this.onKey);
  },
  beforeUnmount() {
    document.body.style.overflow = "";
    document.removeEventListener("keydown", this.onKey);
  },
  methods: {
    onKey(e: KeyboardEvent) {
      if (e.key === "Escape") this.$emit("close");
    },
  },
});
</script>
