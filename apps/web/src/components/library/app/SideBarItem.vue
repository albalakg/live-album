<template>
  <div
    class="side-bar-item"
    :class="{
      'is-active': item.isActive,
      'is-rail': collapsed,
      'is-expanded': !collapsed,
    }"
  >
    <span class="rail-ico" aria-hidden="true" v-html="iconSvg"></span>
    <span v-if="!collapsed" class="item-label">{{ item.text }}</span>
    <span v-if="item.badge" class="rail-badge">{{ item.badge }}</span>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";

/** Stroke-only rail icons (match event-tabs mock). Explicit fill="none" on shapes. */
const ICONS: Record<string, string> = {
  "/event": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M4 11.5 12 4l8 7.5V20a1 1 0 0 1-1 1h-5v-6H10v6H5a1 1 0 0 1-1-1z"/></svg>`,
  "/event/details": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect fill="none" x="5" y="3.5" width="14" height="17" rx="2.5"/><path fill="none" d="M8 8h8M8 12h8M8 16h5"/></svg>`,
  "/event/gallery": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect fill="none" x="3" y="5" width="18" height="12" rx="2"/><path fill="none" d="M8 21h8M12 17v4"/></svg>`,
  "/event/upload": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect fill="none" x="7" y="2.5" width="10" height="19" rx="2.5"/><path fill="none" d="M11 18.5h2"/></svg>`,
  "/event/page": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect fill="none" x="4" y="3" width="16" height="18" rx="2"/><path fill="none" d="M8 8h8M8 12h8M8 16h5"/></svg>`,
  "/event/save-the-date": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect fill="none" x="3.5" y="5" width="17" height="15" rx="2"/><path fill="none" d="M8 3.5v3M16 3.5v3M3.5 9.5h17"/><path fill="none" d="M8 14.5h3.2l.7 1.6 1.3-3.2 1.1 2.2H16"/></svg>`,
  "/event/moderation": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path fill="none" d="M12 3 5 6v5c0 5 3.2 8.6 7 10 3.8-1.4 7-5 7-10V6z"/><path fill="none" d="M9.5 12.2 11.2 14l3.5-4"/></svg>`,
  "/event/qr": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect fill="none" x="4" y="4" width="7" height="7" rx="1.2"/><rect fill="none" x="13" y="4" width="7" height="7" rx="1.2"/><rect fill="none" x="4" y="13" width="7" height="7" rx="1.2"/><path d="M14 14h2v2h-2zm3 0h3v3h-2v2h-3v-3h2z" fill="currentColor" stroke="none"/></svg>`,
  "/event/album": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect fill="none" x="3.5" y="3.5" width="7" height="7" rx="1.4"/><rect fill="none" x="13.5" y="3.5" width="7" height="7" rx="1.4"/><rect fill="none" x="3.5" y="13.5" width="7" height="7" rx="1.4"/><rect fill="none" x="13.5" y="13.5" width="7" height="7" rx="1.4"/></svg>`,
  "/event/assets": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect fill="none" x="3.5" y="3.5" width="7" height="7" rx="1.4"/><rect fill="none" x="13.5" y="3.5" width="7" height="7" rx="1.4"/><rect fill="none" x="3.5" y="13.5" width="7" height="7" rx="1.4"/><rect fill="none" x="13.5" y="13.5" width="7" height="7" rx="1.4"/></svg>`,
  "/event/plan": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path fill="none" d="M4 9.5h16v10a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 19.5z"/><path fill="none" d="M8 9.5V6.8A4 4 0 0 1 12 3a4 4 0 0 1 4 3.8v2.7"/></svg>`,
  /* Lucide message-circle-question style */
  "/event/trivia": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M7.9 20A9 9 0 1 0 4 16.1L2 22z"/><path fill="none" d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path fill="none" d="M12 17h.01"/></svg>`,
  /* People + list lines */
  "/event/guests": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle fill="none" cx="9" cy="8" r="3.2"/><path fill="none" d="M3.5 19.5a5.5 5.5 0 0 1 11 0"/><path fill="none" d="M16 7.5h4.5M16 11.5h4.5M17.5 15.5h3"/></svg>`,
  /* Checklist */
  "/event/tasks": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M9 6h11M9 12h11M9 18h11"/><path fill="none" d="M4 6.2l1.2 1.2L7 5"/><path fill="none" d="M4 12.2l1.2 1.2L7 11"/><path fill="none" d="M4 18.2l1.2 1.2L7 17"/></svg>`,
  /* Wallet / budget */
  "/event/budget": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M3.5 8.5h17v10a1.5 1.5 0 0 1-1.5 1.5h-14A1.5 1.5 0 0 1 3.5 18.5z"/><path fill="none" d="M3.5 8.5l1.8-3.2A1.5 1.5 0 0 1 6.6 4.5h10.8a1.5 1.5 0 0 1 1.3.8L20.5 8.5"/><circle fill="none" cx="16.5" cy="13.5" r="1.4"/></svg>`,
  /* Storefront / vendors */
  "/event/vendors": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M4 9.5V19a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V9.5"/><path fill="none" d="M3 9.5l1.6-4.4A1 1 0 0 1 5.5 4.5h13a1 1 0 0 1 .9.6L21 9.5a2.5 2.5 0 0 1-4.5 1.5 2.5 2.5 0 0 1-4.5 0 2.5 2.5 0 0 1-4.5 0A2.5 2.5 0 0 1 3 9.5z"/><path fill="none" d="M9.5 20v-5h5v5"/></svg>`,
  /* Round table with chairs */
  "/event/seating": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle fill="none" cx="12" cy="12" r="4.6"/><circle fill="none" cx="12" cy="3.6" r="1.4"/><circle fill="none" cx="12" cy="20.4" r="1.4"/><circle fill="none" cx="3.6" cy="12" r="1.4"/><circle fill="none" cx="20.4" cy="12" r="1.4"/></svg>`,
  /* Chat bubble with check (guest messaging) */
  "/event/messages": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M4 18.5l1.3-3.6A8 8 0 1 1 9 19.3z"/><path fill="none" d="M9 11.5l2 2 4-4"/></svg>`,
  "/event/whatsapp": `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path fill="none" d="M5 19l1.5-4A7.5 7.5 0 1 1 12 19.5H7z"/><path fill="none" d="M9 11c.5 2 2 3.5 4 4"/></svg>`,
};

export default defineComponent({
  name: "SideBarItem",

  props: {
    item: {
      type: Object,
      required: true,
    },
    collapsed: {
      type: Boolean,
      default: false,
    },
  },

  computed: {
    iconSvg(): string {
      const path = (this.item as { path?: string }).path || "";
      return (
        ICONS[path] ||
        `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle fill="none" cx="12" cy="12" r="7"/></svg>`
      );
    },
  },
});
</script>

<style lang="scss" scoped>
.side-bar-item {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 42px;
  padding: 10px 14px;
  border-radius: 999px;
  color: var(--muted, #5e564e);
  transition: background 0.15s ease, color 0.15s ease;
  position: relative;

  .item-label {
    font-weight: 600;
    font-size: 0.92rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  &:hover {
    color: var(--ink, #161310);
    background: rgba(22, 19, 16, 0.05);
  }

  &.is-active {
    color: var(--ink, #161310);
    background: rgba(220, 91, 102, 0.14);
    font-weight: 800;

    .item-label {
      font-weight: 800;
    }
  }

  &.is-rail {
    min-height: 0;
    width: 100%;
    height: 100%;
    padding: 0;
    gap: 0;
    border-radius: 0;
    justify-content: center;
    background: transparent !important;
    color: inherit;

    &:hover,
    &.is-active {
      background: transparent !important;
      color: inherit;
    }
  }

  &.is-expanded {
    width: 100%;
    box-sizing: border-box;
    border-radius: 14px;
    padding: 10px 12px;
    min-height: 44px;
  }

  &.is-expanded.is-active {
    background: var(--deep, #12100e);
    color: #fff !important;

    .item-label {
      color: #fff !important;
    }

    .rail-ico,
    .rail-ico :deep(svg),
    .rail-ico :deep(svg *) {
      color: #fff !important;
    }

    .rail-ico :deep(svg) {
      stroke: #fff !important;
    }

    .rail-ico :deep(svg [fill="currentColor"]) {
      fill: #fff !important;
      stroke: none;
    }
  }
}

.rail-ico {
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  flex: none;
  color: inherit;

  :deep(svg) {
    width: 22px;
    height: 22px;
    display: block;
    color: inherit;
    fill: none;
    stroke: currentColor;
  }

  :deep(svg *) {
    color: inherit;
  }

  :deep(svg [fill="none"]) {
    fill: none;
  }

  :deep(svg [fill="currentColor"]) {
    fill: currentColor;
    stroke: none;
  }
}

.rail-badge {
  position: absolute;
  z-index: 2;
  pointer-events: none;
  min-width: 16px;
  height: 16px;
  padding: 0 4px;
  border-radius: 999px;
  /* deep rose: white text stays ≥ 7:1 (brand #dc5b66 was 3.6:1) */
  background: #9a3036;
  color: #fff;
  font-size: 9px;
  font-weight: 800;
  display: grid;
  place-items: center;
  line-height: 1;
  box-sizing: border-box;
}

/* Collapsed rail: park on the physical top-left of the 46×46 hit area, outside the glyph */
.is-rail .rail-badge {
  top: 0;
  left: 0;
  right: auto;
  transform: translate(-35%, -35%);
}

.is-expanded .rail-badge {
  top: 6px;
  left: auto;
  right: auto;
  inset-inline-end: 8px;
  transform: none;
}
</style>
