<script setup lang="ts">
import { computed, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import EnvironmentSwitch from "@/components/EnvironmentSwitch.vue";
import MutationConfirmDialog from "@/components/MutationConfirmDialog.vue";
import { useEnvironmentStore } from "@/stores/environment-store";
import { useSessionStore } from "@/stores/session-store";
import { useToastStore } from "@/stores/toast-store";

const route = useRoute();
const router = useRouter();
const environment = useEnvironmentStore();
const session = useSessionStore();
const toast = useToastStore();
const { isProd, meta, current } = storeToRefs(environment);
const { isSignedIn, me } = storeToRefs(session);

const section = computed(() => {
  if (route.path.startsWith("/users")) return "users";
  if (route.path.startsWith("/events")) return "events";
  if (route.path.startsWith("/login")) return "login";
  return "dashboard";
});

// Switching environment (or a 401) without a session for it sends you to that environment's sign-in.
watch([isSignedIn, current], () => {
  toast.clear();
  if (!isSignedIn.value && route.name !== "login") {
    router.replace({ name: "login", query: { redirect: route.fullPath } });
  }
});

async function signOut() {
  await session.logout();
  router.replace({ name: "login" });
}
</script>

<template>
  <div class="admin-shell" :data-env="environment.current" :data-section="section">
    <div v-if="isProd" class="prod-banner">
      <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path
          d="M12 4.5L21 20H3L12 4.5Z"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linejoin="round"
        />
        <path d="M12 10v5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
        <circle cx="12" cy="17.2" r="1" fill="currentColor" />
      </svg>
      <span>סביבת ייצור · כל שינוי נשמר בשרת האמיתי ודורש אישור · {{ meta.apiUrl }}</span>
    </div>

    <aside class="admin-sidebar">
      <div class="brand-lockup">
        <div class="brand-name">Snap<span>Share</span></div>
        <div class="brand-sub">ממשק ניהול פנימי</div>
      </div>

      <nav v-if="isSignedIn" class="side-nav" aria-label="ניווט ראשי">
        <router-link
          class="nav-link"
          :class="{ 'is-active': section === 'dashboard' }"
          to="/"
        >
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect x="3.5" y="3.5" width="7.5" height="7.5" rx="1.6" stroke="currentColor" stroke-width="1.8" />
            <rect x="13" y="3.5" width="7.5" height="7.5" rx="1.6" stroke="currentColor" stroke-width="1.8" />
            <rect x="3.5" y="13" width="7.5" height="7.5" rx="1.6" stroke="currentColor" stroke-width="1.8" />
            <rect x="13" y="13" width="7.5" height="7.5" rx="1.6" stroke="currentColor" stroke-width="1.8" />
          </svg>
          לוח בקרה
        </router-link>
        <router-link
          class="nav-link"
          :class="{ 'is-active': section === 'users' }"
          to="/users"
        >
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.8" />
            <path
              d="M5 19c.8-3.2 3.4-5 7-5s6.2 1.8 7 5"
              stroke="currentColor"
              stroke-width="1.8"
              stroke-linecap="round"
            />
          </svg>
          משתמשים
        </router-link>
        <router-link
          class="nav-link"
          :class="{ 'is-active': section === 'events' }"
          to="/events"
        >
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect x="3.5" y="5" width="17" height="15" rx="2.2" stroke="currentColor" stroke-width="1.8" />
            <path d="M3.5 10h17" stroke="currentColor" stroke-width="1.8" />
            <path d="M8 3.5v3M16 3.5v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
          </svg>
          אירועים
        </router-link>
      </nav>

      <p class="sidebar-foot">
        שימוש פנימי בלבד, למשתמשים עם תפקיד אדמין. רץ מקומית בשלב הזה.
        כל פעולת שינוי מתועדת ביומן הפעולות בשרת.
      </p>
    </aside>

    <div class="admin-main">
      <div class="top-bar">
        <div v-if="isSignedIn && me" class="session-pill">
          <span>מחובר/ת ל־{{ meta.label }} כ־<bdi dir="ltr">{{ me.email }}</bdi></span>
          <button type="button" class="session-logout" @click="signOut">יציאה</button>
        </div>
        <div v-else class="session-pill">לא מחובר/ת ל־{{ meta.label }}</div>
        <EnvironmentSwitch />
      </div>
      <div class="page-body">
        <router-view />
      </div>
    </div>

    <div v-if="toast.message" class="toast-stack">
      <div class="toast-card" :class="{ 'is-error': toast.tone === 'error' }" role="status">
        {{ toast.message }}
      </div>
    </div>

    <MutationConfirmDialog />
  </div>
</template>
