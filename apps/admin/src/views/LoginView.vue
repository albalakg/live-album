<script setup lang="ts">
import { reactive, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { AdminApiError } from "@/api/admin-client";
import { useEnvironmentStore } from "@/stores/environment-store";
import { useSessionStore } from "@/stores/session-store";

const route = useRoute();
const router = useRouter();
const environment = useEnvironmentStore();
const session = useSessionStore();
const { meta, isProd } = storeToRefs(environment);

const form = reactive({ email: "", password: "" });
const busy = ref(false);
const error = ref("");

async function submit() {
  if (busy.value) return;
  error.value = "";
  busy.value = true;
  try {
    await session.login(form.email.trim(), form.password);
    form.password = "";
    const redirect = typeof route.query.redirect === "string" ? route.query.redirect : "/";
    router.replace(redirect.startsWith("/") && !redirect.startsWith("//") ? redirect : "/");
  } catch (err) {
    if (err instanceof AdminApiError && (err.status === 400 || err.status === 401)) {
      error.value = "האימייל או הסיסמה שגויים, או שהחשבון לא פעיל.";
    } else if (err instanceof AdminApiError && err.status === 422) {
      error.value = "צריך למלא אימייל וסיסמה תקינים.";
    } else {
      error.value = err instanceof Error ? err.message : "ההתחברות נכשלה.";
    }
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="login-page">
    <section class="panel login-card" :class="{ 'is-prod-login': isProd }">
      <p class="login-env" :data-env="environment.current">{{ meta.label }}</p>
      <h1 class="page-title">כניסה לממשק הניהול</h1>
      <p class="page-sub">
        עם החשבון הרגיל של SnapShare. רק משתמשים עם תפקיד אדמין יכולים להיכנס.
      </p>
      <p class="login-url" dir="ltr">{{ meta.apiUrl }}</p>
      <form class="form-grid" @submit.prevent="submit">
        <label>
          <span class="field-label">אימייל</span>
          <input
            v-model="form.email"
            class="field-control"
            type="email"
            name="email"
            autocomplete="username"
            required
            dir="ltr"
          />
        </label>
        <label>
          <span class="field-label">סיסמה</span>
          <input
            v-model="form.password"
            class="field-control"
            type="password"
            name="password"
            autocomplete="current-password"
            required
            dir="ltr"
          />
        </label>
        <p v-if="error" class="form-error" role="alert">{{ error }}</p>
        <button
          type="submit"
          class="action-button"
          :class="isProd ? 'action-button-danger' : 'action-button-primary'"
          :disabled="busy"
          :aria-disabled="busy ? 'true' : 'false'"
        >
          {{ busy ? "מתחבר…" : `כניסה ל־${meta.label}` }}
        </button>
      </form>
    </section>
  </div>
</template>
