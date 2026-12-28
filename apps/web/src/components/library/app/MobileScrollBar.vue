<template>
  <div class="mobile-scroll-bar" role="tablist">
    <router-link
      v-for="(item, index) in items"
      :key="index"
      :to="item.path"
      class="mobile-scroll-bar-item"
      :class="{ 'is-active': item.isActive }"
      role="tab"
      :aria-selected="item.isActive"
    >
      <span>{{ item.text }}</span>
      <span
        v-if="item.badge"
        class="mobile-scroll-bar-badge"
        :aria-label="`${item.badge} ממתינים`"
        >{{ item.badge }}</span
      >
    </router-link>
    <button
      type="button"
      class="mobile-scroll-bar-item mobile-scroll-bar-edit"
      @click="$emit('edit-tools')"
    >
      <span>עריכת כלים</span>
    </button>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import { IMobileScrollBarItem } from "@/helpers/interfaces";

export default defineComponent({
  name: "MobileScrollBar",

  emits: ["edit-tools"],

  props: {
    items: {
      type: Array as PropType<IMobileScrollBarItem[]>,
      required: true,
    },
  },

  watch: {
    activeIndex() {
      this.$nextTick(() => this.revealActive());
    },
  },

  computed: {
    activeIndex(): number {
      return this.items.findIndex((i) => i.isActive);
    },
  },

  mounted() {
    this.revealActive();
  },

  methods: {
    /** Keep the current page's pill in view in the scrolling bar. */
    revealActive() {
      const root = this.$el as HTMLElement | null;
      const el = root?.querySelector?.(".is-active") as HTMLElement | null;
      if (el && typeof el.scrollIntoView === "function") {
        el.scrollIntoView({ block: "nearest", inline: "center" });
      }
    },
  },
});
</script>

<style lang="scss" scoped>
/* The app ships a global `* { color }` reset; labels inherit the pill colour. */
.mobile-scroll-bar-item > span:not(.mobile-scroll-bar-badge) {
  color: inherit;
}

.mobile-scroll-bar {
  display: flex;
  align-items: center;
  gap: 6px;
  width: 100%;
  max-width: 100vw;
  overflow-x: auto;
  padding: 10px 12px;
  background: rgba(243, 238, 230, 0.92);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  border-bottom: 1px solid var(--line, rgba(22, 19, 16, 0.11));
  scrollbar-width: none;

  &::-webkit-scrollbar {
    display: none;
  }
}

.mobile-scroll-bar-item {
  flex: 0 0 auto;
  text-decoration: none;
  color: var(--muted, #5e564e);
  border-radius: 999px;
  padding: 8px 14px;
  font-weight: 600;
  font-size: 0.9rem;
  white-space: nowrap;
  transition: background 0.15s ease, color 0.15s ease;

  &:hover {
    color: var(--ink, #161310);
    background: rgba(22, 19, 16, 0.05);
  }

  &.is-active {
    color: #fff;
    background: var(--deep, #12100e);
    font-weight: 800;
  }

  &.is-active:hover {
    color: #fff;
    background: #2a2521;
  }
}

.mobile-scroll-bar-item {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.mobile-scroll-bar-badge {
  min-width: 20px;
  height: 20px;
  padding: 0 6px;
  border-radius: 999px;
  background: #9a3036;
  color: #fff;
  font-size: 0.72rem;
  font-weight: 800;
  display: grid;
  place-items: center;
  line-height: 1;
}
.mobile-scroll-bar-edit {
  border: 1px dashed rgba(22, 19, 16, 0.35);
  background: #fffcfa;
  color: #161310;
  cursor: pointer;
}

.mobile-scroll-bar-edit:hover,
.mobile-scroll-bar-edit:focus-visible {
  background: #161310;
  color: #f7f1e8;
  border-color: #161310;
}
</style>
