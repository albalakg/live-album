<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRouter } from "vue-router";
import PageHeader from "@/components/PageHeader.vue";
import PaginationBar from "@/components/PaginationBar.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import SearchField from "@/components/SearchField.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { useEnvResource } from "@/composables/use-env-resource";
import {
  EVENT_STATUS_FILTERS,
  EVENT_STATUS_LABELS,
  EVENT_TYPE_LABELS,
  PLAN_FILTERS,
  eventTypeLabel,
} from "@/helpers/admin-labels";
import { formatNumber, formatShortDate } from "@/helpers/format-date";
import { useSessionStore } from "@/stores/session-store";
import type { AdminEvent, EventStatus, Paged } from "@/types/admin-api";

const router = useRouter();
const session = useSessionStore();

const query = ref("");
const debounced = ref("");
const typeFilter = ref("");
const statusFilter = ref<"" | EventStatus>("");
const planFilter = ref<number | null>(null);
const fromDate = ref("");
const toDate = ref("");
const page = ref(1);

let timer: ReturnType<typeof setTimeout> | undefined;
watch(query, (value) => {
  if (timer) clearTimeout(timer);
  timer = setTimeout(() => {
    debounced.value = value.trim();
  }, 300);
});
watch([debounced, typeFilter, statusFilter, planFilter, fromDate, toDate], () => {
  page.value = 1;
});

const types = Object.keys(EVENT_TYPE_LABELS);

const params = computed(() => {
  const p = new URLSearchParams({ page: String(page.value), per_page: "25" });
  if (debounced.value) p.set("q", debounced.value);
  if (typeFilter.value) p.set("event_type", typeFilter.value);
  if (statusFilter.value) p.set("status", statusFilter.value);
  if (planFilter.value) p.set("plan", String(planFilter.value));
  if (fromDate.value) p.set("starts_from", fromDate.value);
  if (toDate.value && (!fromDate.value || toDate.value >= fromDate.value)) p.set("starts_to", toDate.value);
  return p.toString();
});

const { data, loading, error } = useEnvResource(
  () => session.api<Paged<AdminEvent>>("GET", `/admin/events?${params.value}`),
  [params]
);

const subtitle = computed(() =>
  data.value ? `${formatNumber(data.value.meta.total)} אירועים לפי הסינון` : loading.value ? "טוען…" : ""
);

function openEvent(id: number) {
  router.push(`/events/${id}`);
}
</script>

<template>
  <div>
    <PageHeader title="אירועים" :subtitle="subtitle" />

    <div class="toolbar">
      <SearchField v-model="query" placeholder="חיפוש לפי שם, קוד, מספר או אימייל בעלים" />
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
          :class="{ 'is-selected': typeFilter === '' }"
          @click="typeFilter = ''"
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
          :class="{ 'is-selected': statusFilter === '' }"
          @click="statusFilter = ''"
        >
          כל הסטטוסים
        </button>
        <button
          v-for="status in EVENT_STATUS_FILTERS"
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
    </div>

    <p v-if="error" class="form-error" role="alert">{{ error }}</p>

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
        <tbody v-if="data">
          <tr
            v-for="event in data.items"
            :key="event.id"
            tabindex="0"
            @click="openEvent(event.id)"
            @keydown.enter="openEvent(event.id)"
          >
            <td>{{ event.name || `אירוע ${event.id}` }}</td>
            <td>{{ event.owner.name || event.owner.email }}</td>
            <td>{{ eventTypeLabel(event.event_type) }}</td>
            <td>{{ formatShortDate(event.starts_at) }}</td>
            <td><PlanBadge :plan="event.plan" /></td>
            <td><StatusBadge kind="event" :status="event.status" /></td>
            <td>
              {{ formatNumber(event.files.total) }}
              <template v-if="event.files.limit"> מתוך {{ formatNumber(event.files.limit) }}</template>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-if="loading && !data" class="empty-state">טוען…</p>
      <p v-else-if="data && !data.items.length" class="empty-state">לא נמצאו אירועים לפי הסינון הזה.</p>
      <PaginationBar v-if="data" :meta="data.meta" @page="page = $event" />
    </section>
  </div>
</template>
