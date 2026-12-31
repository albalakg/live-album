<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRouter } from "vue-router";
import PageHeader from "@/components/PageHeader.vue";
import PaginationBar from "@/components/PaginationBar.vue";
import SearchField from "@/components/SearchField.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { useEnvResource } from "@/composables/use-env-resource";
import { VENDOR_STATUS_LABELS } from "@/helpers/admin-labels";
import { formatNumber, formatShortDate } from "@/helpers/format-date";
import { useSessionStore } from "@/stores/session-store";
import { useClaimQueueStore } from "@/stores/claim-queue-store";
import type { AdminVendorList, AdminVendorMeta, VendorListingSource, VendorStatus } from "@/types/admin-vendors";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

const router = useRouter();
const session = useSessionStore();
const claimQueue = useClaimQueueStore();

const STATUSES: VendorStatus[] = ["pending", "active", "suspended", "rejected", "draft"];

const query = ref("");
const debounced = ref("");
const statusFilter = ref<"" | VendorStatus>("pending");
const categoryFilter = ref("");
const demoFilter = ref<"" | "0" | "1">("");
const listingFilter = ref<"" | VendorListingSource>("");
const page = ref(1);

let timer: ReturnType<typeof setTimeout> | undefined;
watch(query, (value) => {
  if (timer) clearTimeout(timer);
  timer = setTimeout(() => {
    debounced.value = value.trim();
  }, 300);
});
watch([debounced, statusFilter, categoryFilter, demoFilter, listingFilter], () => {
  page.value = 1;
});

const params = computed(() => {
  const p = new URLSearchParams({ page: String(page.value), per_page: "25" });
  if (debounced.value) p.set("q", debounced.value);
  if (statusFilter.value) p.set("status", statusFilter.value);
  if (categoryFilter.value) p.set("category", categoryFilter.value);
  if (demoFilter.value) p.set("demo", demoFilter.value);
  if (listingFilter.value) p.set("listing_source", listingFilter.value);
  return p.toString();
});

const { data, loading, error } = useEnvResource(
  () => session.api<AdminVendorList>("GET", `/admin/vendors?${params.value}`),
  [params]
);
const { data: meta } = useEnvResource(() => session.api<AdminVendorMeta>("GET", "/admin/vendors/meta"));
useEnvResource(() => claimQueue.refresh().then(() => null), []);

const totalAll = computed(() =>
  data.value ? Object.values(data.value.counts).reduce((a, b) => a + Number(b || 0), 0) : 0
);

const subtitle = computed(() => {
  if (!data.value) return loading.value ? "טוען…" : "";
  const pending = Number(data.value.counts.pending || 0);
  return `${formatNumber(totalAll.value)} ספקים · ${formatNumber(pending)} ממתינים לאישור`;
});

function price(row: AdminVendorList["items"][number]): string {
  if (row.price_on_request || row.price_from === null) return "לפי הצעה";
  return `₪${formatNumber(row.price_from)}${row.price_unit === "head" ? " לסועד" : ""}`;
}

function openVendor(id: number) {
  router.push(`/vendors/${id}`);
}
</script>

<template>
  <div>
    <PageHeader title="ספקים" :subtitle="subtitle">
      <template #actions>
        <router-link class="action-button action-button-secondary" to="/vendor-claims">
          בקשות בעלות והסרה
          <span v-if="claimQueue.pending" class="nav-count nav-count-inline">{{ formatNumber(claimQueue.pending) }}</span>
        </router-link>
        <router-link class="action-button action-button-primary" to="/vendors/new">הוספת ספק</router-link>
      </template>
    </PageHeader>

    <div class="toolbar">
      <SearchField v-model="query" placeholder="חיפוש לפי שם, עיר, טלפון, אימייל או מספר" />
      <label>
        <span class="field-label">קטגוריה</span>
        <DsSelect v-model="categoryFilter" class="field-control">
          <option value="">כל הקטגוריות</option>
          <option v-for="c in meta?.categories ?? []" :key="c.key" :value="c.key">{{ c.name }}</option>
        </DsSelect>
      </label>
      <label>
        <span class="field-label">מקור הפרופיל</span>
        <DsSelect v-model="listingFilter" class="field-control" data-filter="listing_source">
          <option value="">כל המקורות</option>
          <option value="self_registered">רישום עצמי</option>
          <option value="public_index">פרופיל אינדקס (לא מאומת)</option>
        </DsSelect>
      </label>
      <label>
        <span class="field-label">ספקי דוגמה</span>
        <DsSelect v-model="demoFilter" class="field-control">
          <option value="">הכל</option>
          <option value="0">אמיתיים בלבד</option>
          <option value="1">דוגמה בלבד</option>
        </DsSelect>
      </label>
    </div>

    <div class="toolbar">
      <div class="filter-row" role="group" aria-label="סינון לפי סטטוס">
        <button
          v-for="status in STATUSES"
          :key="status"
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === status }"
          :aria-pressed="statusFilter === status"
          @click="statusFilter = status"
        >
          {{ VENDOR_STATUS_LABELS[status] }}
          <span class="chip-count">{{ formatNumber(Number(data?.counts?.[status] ?? 0)) }}</span>
        </button>
        <button
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === '' }"
          :aria-pressed="statusFilter === ''"
          @click="statusFilter = ''"
        >
          כל הסטטוסים <span class="chip-count">{{ formatNumber(totalAll) }}</span>
        </button>
      </div>
    </div>

    <p v-if="error" class="form-error" role="alert">{{ error }}</p>

    <section class="panel">
      <table class="data-table">
        <thead>
          <tr>
            <th>ספק</th>
            <th>קטגוריה</th>
            <th>עיר</th>
            <th>מחיר</th>
            <th>דירוג</th>
            <th>סטטוס</th>
            <th>{{ statusFilter === "pending" ? "נשלח" : "נוצר" }}</th>
          </tr>
        </thead>
        <tbody v-if="data">
          <tr
            v-for="row in data.items"
            :key="row.id"
            tabindex="0"
            @click="openVendor(row.id)"
            @keydown.enter="openVendor(row.id)"
          >
            <td>
              {{ row.name }}
              <span v-if="row.is_demo" class="badge badge-demo">דוגמה</span>
              <span v-if="row.listing_source === 'public_index'" class="badge badge-index">אינדקס · לא מאומת</span>
              <div v-if="row.owner" class="cell-muted">{{ row.owner.email }}</div>
            </td>
            <td>{{ row.category?.name ?? "—" }}</td>
            <td>{{ row.city || row.region_name || "—" }}</td>
            <td>{{ price(row) }}</td>
            <td>{{ row.rating ? `${row.rating} (${row.reviews})` : "—" }}</td>
            <td><StatusBadge kind="vendor" :status="row.status" /></td>
            <td>{{ formatShortDate(statusFilter === "pending" ? row.submitted_at : row.created_at) }}</td>
          </tr>
        </tbody>
      </table>
      <p v-if="loading && !data" class="empty-state">טוען…</p>
      <p v-else-if="data && !data.items.length" class="empty-state">
        {{ statusFilter === "pending" ? "אין בקשות שממתינות לאישור." : "לא נמצאו ספקים לפי הסינון הזה." }}
      </p>
      <PaginationBar v-if="data" :meta="data.meta" @page="page = $event" />
    </section>
  </div>
</template>
