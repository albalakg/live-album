<template>
  <notifications class="snap-toast-host" :position="toastPosition" :max="3" width="360px">
    <template #body="{ item, close }">
      <div
        v-if="toastHasContent(item)"
        class="snap-toast"
        :class="[`snap-toast--${item.type || 'info'}`, { 'snap-toast--closing': item.closed }]"
        role="status"
        @click="close"
      >
        <span class="snap-toast__icon material-symbols-outlined" aria-hidden="true">
          {{ toastIcon(item.type) }}
        </span>
        <div class="snap-toast__body">
          <strong v-if="item.title">{{ item.title }}</strong>
          <p v-if="item.text">{{ item.text }}</p>
        </div>
      </div>
    </template>
  </notifications>
  <HostAssist v-if="!isFullScreen && !hideHostAssist" />
  <router-view v-if="isFullScreen" />
  <div class="app-wrapper" v-else>
    <template v-if="$bp.isMobile">
      <MobileBar />
      <AppMenu />
    </template>
    <DesktopBar v-else />
    <div class="app-content">
      <template v-if="loading">
        <LoadingPage />
      </template>
      <template v-else>
        <transition name="fade" mode="out-in">
          <router-view />
        </transition>
      </template>
    </div>
    <Footer />
  </div>
</template>
<script lang="ts">
import DesktopBar from "@/components/library/app/DesktopBar.vue";
import MobileBar from "@/components/library/app/MobileBar.vue";
import AppMenu from "@/components/library/app/AppMenu.vue";
import Footer from "@/components/library/app/Footer.vue";
import LoadingPage from "@/components/library/app/LoadingPage.vue";
import HostAssist from "@/components/library/app/HostAssist.vue";
import { defineComponent } from "vue";
import Auth from "@/helpers/Auth";
import { isAssistantEnabled } from "@/helpers/features";
import { perfMark, perfMeasure } from "@/helpers/cache/perf";

export default defineComponent({
  name: "App",

  components: {
    DesktopBar,
    MobileBar,
    AppMenu,
    Footer,
    LoadingPage,
    HostAssist,
  },

  created() {
    this.setInitialSettings();
  },

  data() {
    return {
      links: ["uploads", "full-screen"],
      loading: true,
    };
  },

  computed: {
    isFullScreen(): boolean {
      const path = this.$route.path;
      // Public event landing / builder preview frame — no marketing/app chrome
      if (path === "/h-preview" || path === "/h" || path.startsWith("/h/")) return true;
      // Personal RSVP link (WhatsApp / SMS) — public, no app chrome
      if (path.startsWith("/rsvp/")) return true;
      // Personal "your table" page + add-on payment pages — no app chrome
      if (path.startsWith("/t/") || path.startsWith("/addons/")) return true;
      if (path.includes("/event/trivia/")) return true;
      // Event page builder: focus mode, its own full-height workspace (no app bars, footer or side menu).
      if (path === "/event/page" || path.startsWith("/event/page/")) return true;
      if (path === "/event/save-the-date" || path.startsWith("/event/save-the-date/")) return true;
      if (path === "/event/setup" || path.startsWith("/event/setup/")) return true;
      if (path.includes("open-album") || path.includes("open-gallery")) return true;
      if (path.startsWith("/preview/")) return true;
      for (let index = 0; index < this.links.length; index++) {
        if (path.includes(this.links[index])) return true;
      }
      return false;
    },

    /**
     * Hide floating «צור קשר» on the logged-in host dashboard (every child of the "event"
     * route: overview, builder, assets, QR, trivia…) so it never covers cards, the builder
     * action bar or the mobile tab bar. Public pages (/order, /login, /contact-us, and the guest
     * /event/* routes, which are not children of event) are unaffected.
     */
    hideHostAssist(): boolean {
      const path = this.$route.path;
      return (
        this.assistantOwnsCorner ||
        path === "/event/page" ||
        path.startsWith("/event/page/") ||
        path === "/event/save-the-date" ||
        path.startsWith("/event/save-the-date/") ||
        path === "/event/setup" ||
        path.startsWith("/event/setup/")
      );
    },

    /** Event dashboard pages with the AI assistant: its FAB owns the bottom-left corner and the drawer links to human help. */
    assistantOwnsCorner(): boolean {
      const path = this.$route.path;
      if (!(path === "/event" || path.startsWith("/event/"))) return false;
      if (path.includes("uploads") || path.includes("full-screen")) return false;
      return isAssistantEnabled() && Number(this.$store.getters["event/getEvent"]?.id || 0) > 0 && !this.$store.getters["event/isPreview"];
    },

    toastPosition(): string {
      return this.$bp.isMobile ? "bottom center" : "bottom right";
    },
  },

  methods: {
    toastHasContent(item: { title?: string; text?: string }): boolean {
      const title = typeof item?.title === "string" ? item.title.trim() : "";
      const text = typeof item?.text === "string" ? item.text.trim() : "";
      return Boolean(title || text);
    },

    toastIcon(type?: string): string {
      if (type === "error" || type === "warn") return "error";
      if (type === "success") return "check_circle";
      return "info";
    },

    async setInitialSettings() {
      // Only the very first load of the tab waits for the profile; route changes never come back here.
      perfMark("app:profile:start");
      try {
        if (
          this.$route.name !== "googleAuthCallback" &&
          this.$route.name !== "facebookAuthCallback" &&
          Auth.isLogged()
        ) {
          await Promise.all([
            this.$store.dispatch("user/setUserAsLoggedIn"),
            this.$store.dispatch("user/getProfile"),
          ]);
        }
      } finally {
        this.loading = false;
        perfMark("app:profile:ready");
        perfMeasure("app:time-to-profile", "app:profile:start", "app:profile:ready");
      }
    },
  },
});
</script>

<style lang="scss" scoped>
.app-content {
  padding-top: 99px;

  @media only screen and (max-width: 600px) {
    padding-top: 72px;
  }
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.5s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
