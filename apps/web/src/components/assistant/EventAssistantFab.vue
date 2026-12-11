<template>
  <button
    class="ea-fab assistant-ui"
    :class="{ 'is-hidden': open, compact }"
    type="button"
    :aria-expanded="open"
    aria-controls="event-assistant-drawer"
    aria-label="דברו עם ליאור, מפיקת האירוע שלך" title="ליאור · מפיקת האירוע שלך"
    @click="toggle"
  >
    <EventAssistantIcon name="spark" :size="22" />
    <span class="ea-fab-label">ליאור · מפיקת האירוע שלך</span>
    <span v-if="badge > 0" class="ea-fab-badge" :aria-label="badge + ' תובנות חדשות'">{{ badge }}</span>
  </button>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import EventAssistantIcon from "./EventAssistantIcon.vue";

/** Floating "ליאור · מפיקת האירוע שלך" button: bottom-left in RTL, above the mobile bottom tabs, honours --fab-bottom. */
export default defineComponent({
  name: "EventAssistantFab",
  components: { EventAssistantIcon },
  data() {
    return { compact: false };
  },
  computed: {
    open(): boolean {
      return this.$store.state.assistant.open;
    },
    badge(): number {
      const s = this.$store.state.assistant;
      return s.booted ? s.insights.filter((i: { severity: string }) => i.severity === "urgent" || i.severity === "warn").length : 0;
    },
  },
  mounted() {
    window.addEventListener("scroll", this.onScroll, { passive: true });
  },
  beforeUnmount() {
    window.removeEventListener("scroll", this.onScroll);
  },
  methods: {
    toggle() {
      this.$store.commit("assistant/SET_OPEN", !this.open);
    },
    onScroll() {
      this.compact = window.scrollY > 240;
    },
  },
});
</script>

<style lang="scss">
/* Global on purpose: page-level bars move the button through --fab-bottom (see the body:has rules below). */
body {
  --fab-bottom: calc(22px + env(safe-area-inset-bottom, 0px));
}
@media (max-width: 900px) {
  body {
    --fab-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
  }
}
body:has(.gm-ui .bbar),
body:has(.event-details .details-save-bar) {
  --fab-bottom: calc(112px + env(safe-area-inset-bottom, 0px));
}
@media (max-width: 900px) {
  body:has(.gm-ui .bbar),
  body:has(.event-details .details-save-bar) {
    --fab-bottom: calc(176px + env(safe-area-inset-bottom, 0px));
  }
}

.ea-fab.assistant-ui,
.ea-fab.assistant-ui * {
  color: #f3eee6;
}
.ea-fab {
  position: fixed;
  z-index: 80;
  left: 22px;
  right: auto;
  bottom: var(--fab-bottom);
  display: inline-flex;
  align-items: center;
  gap: 10px;
  height: 56px;
  padding: 0 20px 0 18px;
  border-radius: 999px;
  border: 1px solid rgba(233, 201, 143, 0.45);
  background: #12100e;
  color: #f3eee6;
  font-family: Heebo, "Segoe UI", Tahoma, sans-serif;
  font-weight: 800;
  font-size: 15px;
  cursor: pointer;
  box-shadow: 0 14px 34px rgba(18, 16, 14, 0.32);
  transition: transform 0.18s ease, box-shadow 0.18s ease, bottom 0.25s ease, opacity 0.2s;
}
.ea-fab.assistant-ui .ea-ico {
  color: #e9c98f;
}
.ea-fab:hover {
  background: #2a231c;
  transform: translateY(-2px);
}
.ea-fab:focus-visible {
  outline: 2px solid #12100e;
  outline-offset: 3px;
  box-shadow: 0 0 0 5px #f3eee6;
}
.ea-fab-label {
  max-width: 220px;
  overflow: hidden;
  white-space: nowrap;
  transition: max-width 0.35s ease, opacity 0.25s;
}
.ea-fab.compact {
  padding: 0 17px;
  gap: 0;
}
.ea-fab.compact .ea-fab-label {
  max-width: 0;
  opacity: 0;
}
.ea-fab-badge {
  position: absolute;
  top: -6px;
  right: -6px;
  min-width: 22px;
  height: 22px;
  border-radius: 999px;
  background: #c9a36a;
  display: grid;
  place-items: center;
  font-size: 12px;
  font-weight: 900;
  border: 2px solid #f3eee6;
}
.ea-fab.assistant-ui .ea-fab-badge {
  color: #161310;
}
.ea-fab.is-hidden {
  opacity: 0;
  pointer-events: none;
  transform: scale(0.9);
}
body.lightbox-open .ea-fab {
  visibility: hidden !important;
  pointer-events: none !important;
}
@media (max-width: 900px) {
  .ea-fab {
    left: 14px;
    height: 52px;
  }
}
@media (prefers-reduced-motion: reduce) {
  .ea-fab,
  .ea-fab-label {
    transition: none;
  }
}
</style>
