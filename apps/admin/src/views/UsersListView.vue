<script setup lang="ts">
import { computed, ref } from "vue";
import { useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import PageHeader from "@/components/PageHeader.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import SearchField from "@/components/SearchField.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { formatShortDate } from "@/helpers/format-date";
import { PLAN_LABELS, fullName } from "@/mock/sample-data";
import type { PlanSlug, UserStatus } from "@/mock/types";
import { useCatalogStore } from "@/stores/catalog-store";

const catalog = useCatalogStore();
const router = useRouter();
const { users } = storeToRefs(catalog);

const query = ref("");
const planFilter = ref<"all" | PlanSlug>("all");
const statusFilter = ref<"all" | UserStatus>("all");

const filtered = computed(() => {
  const needle = query.value.trim().toLowerCase();
  return users.value.filter((user) => {
    if (planFilter.value !== "all" && user.plan !== planFilter.value) return false;
    if (statusFilter.value !== "all" && user.status !== statusFilter.value) return false;
    if (!needle) return true;
    const hay = `${fullName(user)} ${user.email}`.toLowerCase();
    return hay.includes(needle);
  });
});

function openUser(id: number) {
  router.push(`/users/${id}`);
}
</script>

<template>
  <div>
    <PageHeader title="משתמשים" :subtitle="`${filtered.length} מתוך ${users.length}`" />

    <div class="toolbar">
      <SearchField v-model="query" placeholder="חיפוש לפי שם או אימייל" />
      <div class="filter-row" role="group" aria-label="סינון לפי מסלול">
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': planFilter === 'all' }"
          @click="planFilter = 'all'"
        >
          כל המסלולים
        </button>
        <button
          v-for="slug in (['demo', 'classic', 'premium'] as PlanSlug[])"
          :key="slug"
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': planFilter === slug }"
          @click="planFilter = slug"
        >
          {{ PLAN_LABELS[slug] }}
        </button>
      </div>
      <div class="filter-row" role="group" aria-label="סינון לפי סטטוס">
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === 'all' }"
          @click="statusFilter = 'all'"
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
          :class="{ 'is-selected': statusFilter === 'disabled' }"
          @click="statusFilter = 'disabled'"
        >
          מושבת
        </button>
      </div>
    </div>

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
        <tbody>
          <tr
            v-for="user in filtered"
            :key="user.id"
            tabindex="0"
            @click="openUser(user.id)"
            @keydown.enter="openUser(user.id)"
          >
            <td>{{ fullName(user) }}</td>
            <td class="cell-muted" dir="ltr">{{ user.email }}</td>
            <td>{{ formatShortDate(user.signedUpAt) }}</td>
            <td>{{ catalog.eventsForUser(user.id).length }}</td>
            <td><PlanBadge :plan="user.plan" /></td>
            <td><StatusBadge :status="user.status" /></td>
          </tr>
        </tbody>
      </table>
      <p v-if="!filtered.length" class="empty-state">לא נמצאו משתמשים לפי הסינון הזה.</p>
    </section>
  </div>
</template>
