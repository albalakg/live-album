<template>
  <div v-if="!hasEvent" class="host-empty">
    <p class="kicker">האירועים שלי</p>
    <h1>עוד אין אירוע.</h1>
    <p>מתחילים בהקמה מהירה של האירוע — סוג האירוע, פרטים ומיקום, וכלים מומלצים — וממשיכים בחינם בלי כרטיס אשראי.</p>
    <router-link class="host-empty-cta" to="/event/setup">התחלת הקמת האירוע</router-link>
  </div>
  <template v-else-if="$store.getters['event/getEvent']">
    <template v-if="isFullScreen">
      <transition name="fade" mode="out-in">
        <router-view></router-view>
      </transition>
    </template>
    <div
      class="event-main"
      v-else
      :class="{
        'is-sidebar-collapsed': sidebarCollapsed,
        'is-builder-page': isBuilderPage,
        'is-seating-page': isSeatingPage,
      }"
      :style="mainStyle"
    >
      <aside class="event-sidebar">
        <Sidebar
          :items="items"
          :collapsed="sidebarCollapsed"
          @toggle="toggleSidebar"
          @edit-tools="toolsModalOpen = true"
        />
      </aside>
      <nav class="event-mobile-nav" aria-label="ניווט האירוע">
        <MobileScrollBar :items="items" @edit-tools="toolsModalOpen = true" />
      </nav>
      <div class="event-content">
        <!-- Desktop (≥ 901px): the trigger is teleported into the top bar's left corner
             (DesktopBar #event-topbar-search) so it no longer takes a row above the content.
             Below 901px it stays here, above the page content, as before. -->
        <Teleport defer to="#event-topbar-search" :disabled="!searchInTopbar">
          <SearchTriggerButton
            v-if="searchOn && !isSeatingPage"
            :topbar="searchInTopbar"
            @open="openSearch"
          />
        </Teleport>
        <transition name="fade" mode="out-in">
          <router-view></router-view>
        </transition>
      </div>
      <!-- Teleported: fixed positioning must be relative to the viewport, not a transformed page wrapper. -->
      <Teleport v-if="assistantOn" to="body">
        <EventAssistantFab />
        <EventAssistantDrawer :event-id="eventId" />
      </Teleport>
    </div>
    <SearchCommandPalette
      v-if="searchOn"
      ref="search"
      :event-id="eventId"
      :nav="searchNav"
      :seating="seatingOn"
      :messaging="messagingOn"
    />
    <EventToolsModal
      :open="toolsModalOpen"
      :event-type="eventType"
      :selected-tools="chosenTools"
      @close="toolsModalOpen = false"
      @save="onSaveChosenTools"
    />
  </template>
</template>

<script lang="ts">
import Sidebar from "@/components/library/app/SideBar.vue";
import MobileScrollBar from "@/components/library/app/MobileScrollBar.vue";
import { defineComponent } from "vue";
import { isAssistantEnabled, isGiftPaymentsEnabled, isSearchEnabled, isSeatingEnabled, isWhatsAppMessagingEnabled } from "@/helpers/features";
import EventAssistantFab from "@/components/assistant/EventAssistantFab.vue";
import EventAssistantDrawer from "@/components/assistant/EventAssistantDrawer.vue";
import SearchCommandPalette from "@/components/search/SearchCommandPalette.vue";
import SearchTriggerButton from "@/components/search/SearchTriggerButton.vue";
import { IMobileScrollBarItem } from "@/helpers/interfaces";
import { ALBUM_TABS, isAlbumPath } from "@/helpers/eventAlbum";
import EventToolsModal from "@/components/event/EventToolsModal.vue";
import {
  applyPendingPaidSetupDraft,
  encodeChosenTools,
  isToolVisible,
  resolveChosenTools,
  saveChosenTools,
  setChosenToolsState,
  type EventToolId,
} from "@/helpers/eventTools";

const DESKTOP_MEDIA = "(min-width: 901px)";
const SIDEBAR_STORAGE_KEY = "snapshare.sidebarCollapsed";
const SIDEBAR_EXPANDED_PX = 236;
const SIDEBAR_COLLAPSED_PX = 72;

function readSidebarCollapsed(): boolean {
  if (typeof window === "undefined") return false;
  try {
    const raw = window.localStorage?.getItem(SIDEBAR_STORAGE_KEY);
    if (raw === null || raw === undefined) return false;
    return raw === "true";
  } catch {
    return false;
  }
}

function writeSidebarCollapsed(value: boolean): void {
  if (typeof window === "undefined") return;
  try {
    window.localStorage?.setItem(SIDEBAR_STORAGE_KEY, value ? "true" : "false");
  } catch {
    /* ignore quota / private mode */
  }
}

export default defineComponent({
  name: "EventIndexView",

  components: {
    Sidebar,
    MobileScrollBar,
    SearchCommandPalette,
    SearchTriggerButton,
    EventAssistantFab,
    EventAssistantDrawer,
    EventToolsModal,
  },

  data() {
    return {
      sidebarCollapsed: false as boolean,
      /* Viewport ≥ 901px (matches .event-sidebar / event shell desktop breakpoint). */
      desktopViewport: false as boolean,
      topbarSearchTarget: null as HTMLElement | null,
      desktopMedia: null as MediaQueryList | null,
      chosenTools: null as EventToolId[] | null,
      toolsModalOpen: false as boolean,
    };
  },

  created() {
    this.sidebarCollapsed = readSidebarCollapsed();
    this.syncHostSidebarCssVar();
    // Single source of truth for pending = getPendingAssets (API status=PENDING).
    // Login/base-info often omits pending assets; load the full list once here.
    const evId = Number(this.$store.getters["event/getEvent"]?.id || 0);
    this.chosenTools = resolveChosenTools(this.$store.getters["event/getEvent"]);
    this.publishChosenTools();
    if (evId) {
      this.applyPaidSetupDraft();
      this.$store.dispatch("event/getEventAssets");
    }
  },

  beforeMount() {
    if (typeof window === "undefined") return;
    // Runs after the parent App has put the desktop bar (and its slot) in the DOM, so the
    // first paint already has the trigger in the top bar (no jump from the content row).
    this.desktopMedia = window.matchMedia(DESKTOP_MEDIA);
    this.desktopViewport = this.desktopMedia.matches;
    this.desktopMedia.addEventListener("change", this.onDesktopMediaChange);
    this.topbarSearchTarget = document.getElementById("event-topbar-search");
  },

  beforeUnmount() {
    if (typeof document !== "undefined") {
      document.documentElement.style.removeProperty("--host-sidebar");
    }
    if (this.desktopMedia) {
      this.desktopMedia.removeEventListener("change", this.onDesktopMediaChange);
      this.desktopMedia = null;
    }
  },

  computed: {
    eventId(): number {
      return Number(this.$store.getters["event/getEvent"]?.id || 0);
    },
    serverChosenToolsKey(): string {
      const raw = this.$store.getters["event/getEvent"]?.config?.chosen_tools;
      if (raw === null || raw === undefined) return "";
      return typeof raw === "string" ? raw : JSON.stringify(raw);
    },
    eventType(): string {
      return String(this.$store.getters["event/getEvent"]?.event_type || "");
    },
    /** Desktop + the top-bar slot exists (App hides the desktop bar in full-screen modes). */
    searchInTopbar(): boolean {
      return this.desktopViewport && Boolean(this.topbarSearchTarget);
    },
    searchOn(): boolean {
      return isSearchEnabled() && this.eventId > 0 && !this.$store.getters["event/isPreview"];
    },
    /** AI assistant: FAB + drawer on the regular dashboard pages (not full-screen modes or host preview). */
    assistantOn(): boolean {
      return isAssistantEnabled() && this.eventId > 0 && !this.$store.getters["event/isPreview"];
    },
    seatingOn(): boolean {
      return isSeatingEnabled();
    },
    messagingOn(): boolean {
      return isWhatsAppMessagingEnabled();
    },
    searchNav(): { text: string; path: string }[] {
      const nav = this.items.map((i) => ({ text: i.text, path: i.path }));
      // Album tabs stay searchable by name even though they share one menu item.
      ALBUM_TABS.forEach((t) => {
        if (!nav.some((n) => n.path === t.path && n.text === t.label)) {
          nav.push({ text: t.label, path: t.path });
        }
      });
      return nav;
    },
    hasEvent(): boolean {
      return Boolean(this.$store.getters["event/getEvent"]);
    },
    isFullScreen(): boolean {
      return (
        this.$route.path.includes("uploads") ||
        this.$route.path.includes("full-screen") ||
        // Event page builder = focus mode (its own full-height workspace, no side menu).
        this.isBuilderPage
      );
    },
    /** Event-page wizard owns the bottom chrome (action bar + preview FAB). */
    isBuilderPage(): boolean {
      const path = this.$route.path;
      return (
        path === "/event/page" ||
        path.startsWith("/event/page/") ||
        path === "/event/save-the-date" ||
        path.startsWith("/event/save-the-date/")
      );
    },
    /** Seating floor plan: full-height canvas inside the normal host chrome. */
    isSeatingPage(): boolean {
      return this.$route.path === "/event/seating";
    },
    pendingCount(): number {
      return (this.$store.getters["event/getPendingAssets"] || []).length;
    },
    sidebarWidthPx(): number {
      return this.sidebarCollapsed ? SIDEBAR_COLLAPSED_PX : SIDEBAR_EXPANDED_PX;
    },
    mainStyle(): Record<string, string> {
      return {
        "--host-sidebar": `${this.sidebarWidthPx}px`,
      };
    },

    items(): IMobileScrollBarItem[] {
      const pending = this.pendingCount;
      const show = (id: EventToolId) => isToolVisible(id, this.chosenTools);
      const albumVisible = show("album") || show("live") || show("qr");
      const items: IMobileScrollBarItem[] = [
        { text: "סקירה", path: "/event", isActive: false },
        { text: "פרטי האירוע", path: "/event/details", isActive: false },
        ...(show("guests") ? [{ text: "אורחים", path: "/event/guests", isActive: false }] : []),
        ...(show("tasks") ? [{ text: "משימות", path: "/event/tasks", isActive: false }] : []),
        ...(show("budget") ? [{ text: "תקציב", path: "/event/budget", isActive: false }] : []),
        ...(isGiftPaymentsEnabled() ? [{ text: "מתנות", path: "/event/gifts", isActive: false }] : []),
        ...(show("vendors") ? [{ text: "ספקים", path: "/event/vendors", isActive: false }] : []),
        ...(show("page") ? [{ text: "דף אירוע", path: "/event/page", isActive: false }] : []),
        ...(show("std") ? [{ text: "Save the Date", path: "/event/save-the-date", isActive: false }] : []),
        ...(isWhatsAppMessagingEnabled() && show("msg")
          ? [{ text: "הודעות לאורחים", path: "/event/messages", isActive: false }]
          : []),
        ...(isSeatingEnabled() && show("seat")
          ? [{ text: "הושבה", path: "/event/seating", isActive: false }]
          : []),
        ...(albumVisible
          ? [
              {
                text: "אלבום האירוע",
                path: "/event/assets",
                isActive: false,
                badge: pending > 0 ? pending : undefined,
              },
            ]
          : []),
        ...(show("trivia") ? [{ text: "טריוויה", path: "/event/trivia", isActive: false }] : []),
        { text: "חבילה", path: "/event/plan", isActive: false },
      ];

      return items.map((item) => {
        if (item.path === "/event") {
          item.isActive =
            this.$route.path === "/event" || this.$route.path === "/event/";
        } else if (item.path === "/event/assets") {
          // One item for the whole album: files, upload page, QR and live screen tabs.
          item.isActive = isAlbumPath(this.$route.path);
        } else {
          item.isActive =
            this.$route.path === item.path ||
            this.$route.path.startsWith(item.path + "/");
        }
        return item;
      });
    },
  },

  watch: {
    sidebarWidthPx: {
      immediate: true,
      handler() {
        this.syncHostSidebarCssVar();
      },
    },
    eventId(nextId: number) {
      if (nextId > 0) {
        this.chosenTools = resolveChosenTools(this.$store.getters["event/getEvent"]);
        this.publishChosenTools();
        this.applyPaidSetupDraft();
      }
    },
    /** Server copy of the chosen tools (arrives/changes when the event is reloaded or updated). */
    serverChosenToolsKey(nextKey: string, prevKey: string) {
      if (nextKey !== prevKey && this.eventId > 0) {
        this.chosenTools = resolveChosenTools(this.$store.getters["event/getEvent"]);
        this.publishChosenTools();
      }
    },
  },

  methods: {
    publishChosenTools() {
      setChosenToolsState(this.eventId, this.chosenTools);
    },
    async applyPaidSetupDraft() {
      const result = await applyPendingPaidSetupDraft(this.$store);
      if (result === "applied") {
        this.chosenTools = resolveChosenTools(this.$store.getters["event/getEvent"]);
        this.publishChosenTools();
      }
    },
    onSaveChosenTools(nextTools: EventToolId[]) {
      this.chosenTools = nextTools;
      this.publishChosenTools();
      saveChosenTools(nextTools, this.eventId || null);
      if (this.eventId > 0) {
        // Only chosen_tools is sent; the API updates just the config keys it receives.
        this.$store
          .dispatch("event/update", {
            config: { chosen_tools: encodeChosenTools(nextTools) },
          })
          .catch(() => {
            /* localStorage already holds the choice; the next save retries the sync */
          });
      }
    },
    onDesktopMediaChange(e: MediaQueryListEvent) {
      this.desktopViewport = e.matches;
      // The desktop bar is v-if'd by App on $bp.isMobile (< 600px); re-check the slot.
      this.topbarSearchTarget =
        typeof document !== "undefined" ? document.getElementById("event-topbar-search") : null;
    },
    syncHostSidebarCssVar() {
      if (typeof document === "undefined") return;
      const mobile =
        typeof window !== "undefined" && window.matchMedia("(max-width: 900px)").matches;
      document.documentElement.style.setProperty(
        "--host-sidebar",
        mobile ? "0px" : `${this.sidebarWidthPx}px`
      );
    },
    openSearch() {
      (this.$refs.search as { open?: (q?: string) => void } | undefined)?.open?.("");
    },
    toggleSidebar() {
      this.sidebarCollapsed = !this.sidebarCollapsed;
      writeSidebarCollapsed(this.sidebarCollapsed);
      this.syncHostSidebarCssVar();
    },
  },
});
</script>

<style lang="scss" scoped>
.event-main {
  --host-sidebar: 236px;
  --host-nav: 72px;
  /* Shared cap for every host event page. Per-view max-widths should use this variable. */
  --event-content-max: 1440px;
  --event-col-pad-start: calc(var(--host-sidebar) + 16px);
  --event-col-pad-end: 24px;
  /* When the column beside the sidebar is wider than the cap, center the content. */
  --event-col-slack: max(
    0px,
    calc(100vw - var(--event-col-pad-start) - var(--event-col-pad-end) - var(--event-content-max))
  );
  --event-shell-start: calc(var(--event-col-pad-start) + var(--event-col-slack) / 2);
  --event-shell-end: calc(var(--event-col-pad-end) + var(--event-col-slack) / 2);
  min-height: calc(100vh - 72px);
  width: 100%;
  max-width: none;
  margin: 0;
  position: relative;
  z-index: 11;
  display: block;
  padding-block: 12px 96px;
  padding-inline-start: var(--event-shell-start);
  padding-inline-end: var(--event-shell-end);
  box-sizing: border-box;
  background: #f3eee6;
  transition: padding-inline-start 0.2s ease, padding-inline-end 0.2s ease;

  /* Collapsed rail: leave room for teleported tooltips (~8px gap + tip width) */
  &.is-sidebar-collapsed {
    --event-col-pad-start: calc(var(--host-sidebar) + 148px);
  }

  /* Seating canvas uses the full column beside the sidebar, not the 1440 cap. */
  &.is-seating-page {
    --event-col-slack: 0px;
  }
}

.event-sidebar {
  position: fixed;
  top: var(--host-nav);
  inset-inline-start: 0;
  width: var(--host-sidebar);
  height: calc(100vh - var(--host-nav));
  z-index: 20;
  overflow: visible;
  transition: width 0.2s ease;
}

.event-mobile-nav {
  display: none;
}

.event-content {
  min-width: 0;
  width: 100%;
  background: transparent;
  border: 0;
  border-radius: 0;
  padding: 8px 16px 32px;
  box-shadow: none;
  box-sizing: border-box;
  overflow-x: hidden;
}

@media (prefers-reduced-motion: reduce) {
  .event-main,
  .event-sidebar {
    transition: none;
  }
}

/* Mobile: keep current bottom nav; hide desktop sidebar + collapse toggle */
@media (max-width: 900px) {
  .event-main {
    width: 100%;
    --event-col-slack: 0px;
    --event-shell-start: 12px;
    --event-shell-end: 12px;
    padding: 8px 12px 120px;
    transition: none;
  }

  .event-sidebar {
    display: none;
  }

  .event-mobile-nav {
    display: block;
    position: fixed;
    inset-inline: 0;
    bottom: 0;
    z-index: 40;
    background: rgba(243, 238, 230, 0.94);
    backdrop-filter: blur(12px);
    border-top: 1px solid rgba(22, 19, 16, 0.11);
    padding: 8px 10px calc(8px + env(safe-area-inset-bottom));
  }

  /* Wizard action bar replaces the host bottom tabs on דף אירוע */
  .event-main.is-builder-page .event-mobile-nav {
    display: none;
  }
  .event-main.is-builder-page {
    padding-bottom: 24px;
  }
  /* Seating canvas owns the screen height on mobile (its own bottom sheets) */
  .event-main.is-seating-page {
    padding-bottom: 76px;
  }
}

.event-main.is-seating-page {
  padding-bottom: 12px;
}
.event-main.is-seating-page .event-content {
  padding-bottom: 0;
  overflow: visible;
}

.host-empty {
  width: min(640px, calc(100% - 32px));
  margin: 48px auto;
  background: #fffcfa;
  border-radius: 28px;
  padding: 36px 28px;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);
  text-align: center;
}
.host-empty .kicker {
  color: #dc5b66;
  font-weight: 800;
}
.host-empty h1 {
  font-weight: 900;
  margin: 8px 0;
}
.host-empty p {
  color: #5e564e;
}
.host-empty-cta {
  display: inline-flex;
  margin-top: 16px;
  background: linear-gradient(135deg, #dc5b66, #c9a36a);
  color: #fff !important;
  font-weight: 800;
  text-decoration: none;
  border-radius: 999px;
  padding: 12px 22px;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.35s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
