<script setup lang="ts">
import { computed, ref } from "vue";
import { useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import PageHeader from "@/components/PageHeader.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import SearchField from "@/components/SearchField.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { formatShortDate, toDateInputValue } from "@/helpers/format-date";
import {
  EVENT_STATUS_LABELS,
  EVENT_TYPE_LABELS,
  PLAN_LABELS,
} from "@/mock/sample-data";
import type { EventStatus, EventType, PlanSlug } from "@/mock/types";
import { useCatalogStore } from "@/stores/catalog-store";

const catalog = useCatalogStore();
const router = useRouter();
const { events } = storeToRefs(catalog);

const query = ref("");
const typeFilter = ref<"all" | EventType>("all");
const statusFilter = ref<"all" | EventStatus>("all");
const planFilter = ref<"all" | PlanSlug>("all");
const fromDate = ref("");
const toDate = ref("");

const types: EventType[] = [
  "wedding",
  "brit",
  "barmitzvah",
  "birthday",
  "corporate",
  "party",
  "festival",
];
const statuses: EventStatus[] = ["active", "upcoming", "ended", "archived"];
const plans: PlanSlug[] = ["demo", "classic", "premium"];

const filtered = computed(() => {
  const needle = query.value.trim().toLowerCase();
  return events.value.filter((event) => {
    if (typeFilter.value !== "all" && event.type !== typeFilter.value) return false;
    if (statusFilter.value !== "all" && event.status !== statusFilter.value) return false;
    if (planFilter.value !== "all" && event.plan !== planFilter.value) return false;
    const day = toDateInputValue(event.startsAt);
    if (fromDate.value && day < fromDate.value) return false;
    if (toDate.value && day > toDate.value) return false;
    if (!needle) return true;
    const hay = `${event.name} ${catalog.ownerName(event)}`.toLowerCase();
    return hay.includes(needle);
  });
});

function openEvent(id: number) {
  router.push(`/events/${id}`);
}
</script>

<template>
  <div>
    <PageHeader title="אירועים" :subtitle="`${filtered.length} מתוך ${events.length}`" />

    <div class="toolbar">
      <SearchField v-model="query" placeholder="חיפוש לפי שם אירוע או בעלים" />
      <label>
        <span class="field-label">מתאריך</span>
        <input v-model="fromDate" class="field-control" type="date" />
      </label>
      <label>
        <span class="field-label">עד תאריך</span>
        <input v-model="toDate" class="field-control" type="date" />
      </label>
    </div>

    <div class="toolbar">
      <div class="filter-row" role="group" aria-label="סינון לפי סוג">
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': typeFilter === 'all' }"
          @click="typeFilter = 'all'"
        >
          כל הסוגים
        </button>
        <button
          v-for="type in types"
          :key="type"
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': typeFilter === type }"
          @click="typeFilter = type"
        >
          {{ EVENT_TYPE_LABELS[type] }}
        </button>
      </div>
    </div>

    <div class="toolbar">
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
          v-for="status in statuses"
          :key="status"
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === status }"
          @click="statusFilter = status"
        >
          {{ EVENT_STATUS_LABELS[status] }}
        </button>
      </div>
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
          v-for="plan in plans"
          :key="plan"
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': planFilter === plan }"
          @click="planFilter = plan"
        >
          {{ PLAN_LABELS[plan] }}
        </button>
      </div>
    </div>

    <section class="panel">
      <table class="data-table">
        <thead>
          <tr>
            <th>אירוע</th>
            <th>בעלים</th>
            <th>סוג</th>
            <th>תאריך</th>
            <th>מסלול</th>
            <th>סטטוס</th>
            <th>קבצים</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="event in filtered"
            :key="event.id"
            tabindex="0"
            @click="openEvent(event.id)"
            @keydown.enter="openEvent(event.id)"
          >
            <td>{{ event.name }}</td>
            <td>{{ catalog.ownerName(event) }}</td>
            <td>{{ EVENT_TYPE_LABELS[event.type] }}</td>
            <td>{{ formatShortDate(event.startsAt) }}</td>
            <td><PlanBadge :plan="event.plan" /></td>
            <td><StatusBadge :status="event.status" /></td>
            <td>{{ event.fileCount }} מתוך {{ event.fileLimit }}</td>
          </tr>
        </tbody>
      </table>
      <p v-if="!filtered.length" class="empty-state">לא נמצאו אירועים לפי הסינון הזה.</p>
    </section>
  </div>
</template>
