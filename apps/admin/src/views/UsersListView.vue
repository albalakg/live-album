<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRouter } from "vue-router";
import PageHeader from "@/components/PageHeader.vue";
import PaginationBar from "@/components/PaginationBar.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import SearchField from "@/components/SearchField.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { useEnvResource } from "@/composables/use-env-resource";
import { PLAN_FILTERS, fullName } from "@/helpers/admin-labels";
import { formatNumber, formatShortDate } from "@/helpers/format-date";
import { useSessionStore } from "@/stores/session-store";
import type { AdminUser, Paged } from "@/types/admin-api";

const router = useRouter();
const session = useSessionStore();

const query = ref("");
const debounced = ref("");
const planFilter = ref<number | null>(null);
const statusFilter = ref<"" | "active" | "pending" | "disabled">("");
const roleFilter = ref<"" | "admin">("");
const page = ref(1);

let timer: ReturnType<typeof setTimeout> | undefined;
watch(query, (value) => {
  if (timer) clearTimeout(timer);
  timer = setTimeout(() => {
    debounced.value = value.trim();
  }, 300);
});
watch([debounced, planFilter, statusFilter, roleFilter], () => {
  page.value = 1;
});

const params = computed(() => {
  const p = new URLSearchParams({ page: String(page.value), per_page: "25" });
  if (debounced.value) p.set("q", debounced.value);
  if (planFilter.value) p.set("plan", String(planFilter.value));
  if (statusFilter.value) p.set("status", statusFilter.value);
  if (roleFilter.value) p.set("role", roleFilter.value);
  return p.toString();
});

const { data, loading, error } = useEnvResource(
  () => session.api<Paged<AdminUser>>("GET", `/admin/users?${params.value}`),
  [params]
);

const subtitle = computed(() =>
  data.value ? `${formatNumber(data.value.meta.total)} משתמשים לפי הסינון` : loading.value ? "טוען…" : ""
);

function openUser(id: number) {
  router.push(`/users/${id}`);
}
</script>

<template>
  <div>
    <PageHeader title="משתמשים" :subtitle="subtitle" />

    <div class="toolbar">
      <SearchField v-model="query" placeholder="חיפוש לפי שם, אימייל או מספר" />
      <div class="filter-row" role="group" aria-label="סינון לפי מסלול">
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': planFilter === null }"
          @click="planFilter = null"
        >
          כל המסלולים
        </button>
        <button
          v-for="plan in PLAN_FILTERS"
          :key="plan.id"
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': planFilter === plan.id }"
          @click="planFilter = plan.id"
        >
          {{ plan.label }}
        </button>
      </div>
      <div class="filter-row" role="group" aria-label="סינון לפי סטטוס">
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === '' }"
          @click="statusFilter = ''"
        >
          כל הסטטוסים
        </button>
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === 'active' }"
          @click="statusFilter = 'active'"
        >
          פעיל
        </button>
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === 'pending' }"
          @click="statusFilter = 'pending'"
        >
          ממתין לאימות
        </button>
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === 'disabled' }"
          @click="statusFilter = 'disabled'"
        >
          מושבת
        </button>
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': roleFilter === 'admin' }"
          @click="roleFilter = roleFilter === 'admin' ? '' : 'admin'"
        >
          אדמינים בלבד
        </button>
      </div>
    </div>

    <p v-if="error" class="form-error" role="alert">{{ error }}</p>

    <section class="panel">
      <table class="data-table">
        <thead>
          <tr>
            <th>שם</th>
            <th>אימייל</th>
            <th>תאריך הרשמה</th>
            <th>אירועים</th>
            <th>מסלול</th>
            <th>סטטוס</th>
          </tr>
        </thead>
        <tbody v-if="data">
          <tr
            v-for="user in data.items"
            :key="user.id"
            tabindex="0"
            @click="openUser(user.id)"
            @keydown.enter="openUser(user.id)"
          >
            <td>
              {{ fullName(user) }}
              <span v-if="user.role === 'admin'" class="badge badge-role-admin">אדמין</span>
            </td>
            <td class="cell-muted" dir="ltr">{{ user.email }}</td>
            <td>{{ formatShortDate(user.created_at) }}</td>
            <td>{{ formatNumber(user.events_count) }}</td>
            <td><PlanBadge :plan="user.plan" /></td>
            <td><StatusBadge kind="user" :status="user.status" /></td>
          </tr>
        </tbody>
      </table>
      <p v-if="loading && !data" class="empty-state">טוען…</p>
      <p v-else-if="data && !data.items.length" class="empty-state">לא נמצאו משתמשים לפי הסינון הזה.</p>
      <PaginationBar v-if="data" :meta="data.meta" @page="page = $event" />
    </section>
  </div>
</template>
