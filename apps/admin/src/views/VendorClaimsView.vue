<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import ClaimReviewDialog from "@/components/ClaimReviewDialog.vue";
import PageHeader from "@/components/PageHeader.vue";
import PaginationBar from "@/components/PaginationBar.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { AdminApiError } from "@/api/admin-client";
import { useEnvResource } from "@/composables/use-env-resource";
import { formatDateTime, formatNumber } from "@/helpers/format-date";
import { useClaimQueueStore } from "@/stores/claim-queue-store";
import { useSessionStore } from "@/stores/session-store";
import { useToastStore } from "@/stores/toast-store";
import type { AdminClaimRequest, AdminClaimRequestList, ClaimRequestStatus, ClaimRequestType } from "@/types/admin-claims";

const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const toast = useToastStore();
const queue = useClaimQueueStore();

const STATUSES: { key: "" | ClaimRequestStatus; label: string }[] = [
  { key: "pending", label: "ממתינות" },
  { key: "approved", label: "אושרו" },
  { key: "rejected", label: "נדחו" },
  { key: "", label: "כל הסטטוסים" },
];
const TYPES: { key: "" | ClaimRequestType; label: string }[] = [
  { key: "", label: "כל הסוגים" },
  { key: "claim", label: "לקיחת בעלות" },
  { key: "removal", label: "בקשת הסרה" },
];
const TYPE_LABELS: Record<ClaimRequestType, string> = { claim: "לקיחת בעלות", removal: "בקשת הסרה" };
const STATUS_LABELS: Record<ClaimRequestStatus, string> = { pending: "ממתינה", approved: "אושרה", rejected: "נדחתה" };

const statusFilter = ref<"" | ClaimRequestStatus>("pending");
const typeFilter = ref<"" | ClaimRequestType>("");
const vendorFilter = ref<number | null>(
  typeof route.query.vendor_id === "string" && /^\d+$/.test(route.query.vendor_id) ? Number(route.query.vendor_id) : null
);
const page = ref(1);

watch([statusFilter, typeFilter, vendorFilter], () => {
  page.value = 1;
});

const params = computed(() => {
  const p = new URLSearchParams({ page: String(page.value), per_page: "25" });
  if (statusFilter.value) p.set("status", statusFilter.value);
  if (typeFilter.value) p.set("type", typeFilter.value);
  if (vendorFilter.value) p.set("vendor_id", String(vendorFilter.value));
  return p.toString();
});

const { data, loading, error, reload } = useEnvResource(
  () => session.api<AdminClaimRequestList>("GET", `/admin/vendor-claim-requests?${params.value}`),
  [params]
);

watch(data, (value) => {
  if (value && !typeFilter.value && !vendorFilter.value) queue.set(Number(value.counts?.pending ?? 0));
});

const totalAll = computed(() =>
  data.value ? Object.values(data.value.counts).reduce((a, b) => a + Number(b || 0), 0) : 0
);
function statusCount(key: "" | ClaimRequestStatus): number {
  if (!data.value) return 0;
  return key === "" ? totalAll.value : Number(data.value.counts?.[key] ?? 0);
}

const subtitle = computed(() => {
  if (!data.value) return loading.value ? "טוען…" : "";
  return `${formatNumber(totalAll.value)} בקשות · ${formatNumber(statusCount("pending"))} ממתינות לבדיקה`;
});

const vendorFilterName = computed(() => {
  if (!vendorFilter.value) return "";
  return data.value?.items.find((r) => r.vendor?.id === vendorFilter.value)?.vendor?.name ?? `#${vendorFilter.value}`;
});

function clearVendorFilter() {
  vendorFilter.value = null;
  if (route.query.vendor_id) router.replace({ query: { ...route.query, vendor_id: undefined } });
}

/** Only http(s) links become clickable; anything else (e.g. an @handle) is shown as plain text. */
function httpLink(value: string | null | undefined): string | null {
  const v = (value ?? "").trim();
  return /^https?:\/\/[^\s]+$/i.test(v) ? v : null;
}
function instagramLink(value: string | null | undefined): string | null {
  const v = (value ?? "").trim();
  if (!v) return null;
  if (/^https?:\/\//i.test(v)) return httpLink(v);
  const handle = v.replace(/^@/, "");
  return /^[A-Za-z0-9._]{1,60}$/.test(handle) ? `https://www.instagram.com/${handle}/` : null;
}

const review = ref<{ request: AdminClaimRequest; decision: "approve" | "reject" } | null>(null);
const busy = ref(false);
const reviewError = ref("");

function openReview(request: AdminClaimRequest, decision: "approve" | "reject") {
  reviewError.value = "";
  review.value = { request, decision };
}

async function submitReview(note: string) {
  const current = review.value;
  if (!current) return;
  busy.value = true;
  reviewError.value = "";
  try {
    await session.api<AdminClaimRequest>(
      "POST",
      `/admin/vendor-claim-requests/${current.request.id}/${current.decision}`,
      note ? { note } : {}
    );
    review.value = null;
    const removal = current.request.type === "removal";
    if (current.decision === "approve") {
      toast.show(removal ? "בקשת ההסרה אושרה · הספק הושהה והוסר מהקטלוג" : "בקשת הבעלות אושרה · עכשיו אפשר לעדכן ולאמת את פרופיל הספק");
    } else {
      toast.show("הבקשה נדחתה");
    }
    await reload();
    queue.refresh();
  } catch (err) {
    const message = err instanceof Error ? err.message : "הפעולה נכשלה";
    if (err instanceof AdminApiError && (err.status === 409 || err.status === 404)) {
      review.value = null;
      toast.show(err.status === 409 ? "הבקשה כבר נבדקה קודם. הרשימה רועננה." : "הבקשה לא נמצאה. הרשימה רועננה.", "error");
      await reload();
      queue.refresh();
    } else {
      reviewError.value = message;
    }
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div>
    <PageHeader title="בקשות בעלות והסרה" :subtitle="subtitle">
      <template #actions>
        <router-link class="action-button action-button-secondary" to="/vendors">לרשימת הספקים</router-link>
      </template>
    </PageHeader>

    <p class="claim-intro">
      בקשות של בעלי עסקים לקחת בעלות על פרופיל אינדקס לא מאומת, או להסיר אותו. אישור בקשת הסרה משהה את הספק ומסיר אותו מהקטלוג.
      אישור בקשת בעלות רק מסמן את הבקשה כמאושרת; אחריו מעדכנים את הספק ל«רישום עצמי» ומסמנים אותו כמאומת.
    </p>

    <div class="toolbar">
      <div class="filter-row" role="group" aria-label="סינון לפי סטטוס">
        <span class="filter-group-label">סטטוס:</span>
        <button
          v-for="s in STATUSES"
          :key="s.key || 'all'"
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': statusFilter === s.key }"
          :aria-pressed="statusFilter === s.key"
          :data-status="s.key || 'all'"
          @click="statusFilter = s.key"
        >
          {{ s.label }} <span class="chip-count">{{ formatNumber(statusCount(s.key)) }}</span>
        </button>
      </div>
    </div>
    <div class="toolbar">
      <div class="filter-row" role="group" aria-label="סינון לפי סוג">
        <span class="filter-group-label">סוג:</span>
        <button
          v-for="t in TYPES"
          :key="t.key || 'all'"
          type="button"
          class="filter-chip"
          :class="{ 'is-selected': typeFilter === t.key }"
          :aria-pressed="typeFilter === t.key"
          :data-type="t.key || 'all'"
          @click="typeFilter = t.key"
        >
          {{ t.label }}
        </button>
      </div>
      <span v-if="vendorFilter" class="claim-vendor-filter">
        רק בקשות של הספק: {{ vendorFilterName }}
        <button type="button" class="action-button action-button-ghost claim-small-button" @click="clearVendorFilter">הצגת הכל</button>
      </span>
    </div>

    <p v-if="error" class="form-error" role="alert">{{ error }}</p>

    <div v-if="data && data.items.length" class="claim-list">
      <article v-for="row in data.items" :key="row.id" class="panel claim-card" :data-request-id="row.id" :data-status="row.status" :data-type="row.type">
        <header class="claim-card-head">
          <div class="claim-card-title">
            <router-link v-if="row.vendor" class="claim-vendor-link" :to="`/vendors/${row.vendor.id}`">{{ row.vendor.name }}</router-link>
            <span v-else class="claim-vendor-link">ספק שנמחק</span>
            <span class="badge" :class="row.type === 'removal' ? 'badge-claim-removal' : 'badge-claim-claim'">{{ TYPE_LABELS[row.type] }}</span>
            <span class="badge" :class="`badge-claim-${row.status}`">{{ STATUS_LABELS[row.status] }}</span>
            <span v-if="row.vendor?.listing_source === 'public_index'" class="badge badge-index">אינדקס · לא מאומת</span>
          </div>
          <div v-if="row.vendor" class="claim-card-meta">
            {{ row.vendor.category?.name ?? "—" }}<template v-if="row.vendor.city"> · {{ row.vendor.city }}</template>
            · סטטוס הספק: <StatusBadge kind="vendor" :status="row.vendor.status" />
          </div>
        </header>

        <div class="claim-grid">
          <div class="claim-field">
            <span class="kv-label">שם הפונה</span>
            <span class="kv-value">{{ row.contact_name }}</span>
          </div>
          <div class="claim-field">
            <span class="kv-label">אימייל</span>
            <span class="kv-value"><a :href="`mailto:${row.contact_email}`" dir="ltr">{{ row.contact_email }}</a></span>
          </div>
          <div class="claim-field">
            <span class="kv-label">טלפון</span>
            <span class="kv-value" dir="ltr">{{ row.contact_phone || "—" }}</span>
          </div>
          <div class="claim-field">
            <span class="kv-label">קישור לאימות</span>
            <span class="kv-value">
              <a v-if="httpLink(row.proof_url)" :href="httpLink(row.proof_url)!" target="_blank" rel="noopener noreferrer" dir="ltr">{{ row.proof_url }}</a>
              <bdi v-else-if="row.proof_url">{{ row.proof_url }}</bdi>
              <template v-else>—</template>
            </span>
          </div>
          <div class="claim-field">
            <span class="kv-label">נשלחה</span>
            <span class="kv-value">{{ formatDateTime(row.created_at) }}</span>
          </div>
          <div class="claim-field">
            <span class="kv-label">נשלחה על ידי</span>
            <span class="kv-value">
              <template v-if="row.submitted_by">{{ row.submitted_by.name || row.submitted_by.email }} · <bdi dir="ltr">{{ row.submitted_by.email }}</bdi></template>
              <template v-else>אורח/ת (בלי חשבון)</template>
            </span>
          </div>
          <div v-if="row.vendor && (row.vendor.website || row.vendor.instagram)" class="claim-field">
            <span class="kv-label">קישורים של הספק</span>
            <span class="kv-value claim-links">
              <a v-if="httpLink(row.vendor.website)" :href="httpLink(row.vendor.website)!" target="_blank" rel="noopener noreferrer" dir="ltr">{{ row.vendor.website }}</a>
              <bdi v-else-if="row.vendor.website">{{ row.vendor.website }}</bdi>
              <a v-if="instagramLink(row.vendor.instagram)" :href="instagramLink(row.vendor.instagram)!" target="_blank" rel="noopener noreferrer" dir="ltr">{{ row.vendor.instagram }}</a>
              <bdi v-else-if="row.vendor.instagram">{{ row.vendor.instagram }}</bdi>
            </span>
          </div>
          <div v-if="row.vendor?.public_source_note" class="claim-field">
            <span class="kv-label">הערת מקור (פנימי)</span>
            <span class="kv-value">{{ row.vendor.public_source_note }}</span>
          </div>
        </div>

        <p v-if="row.notes" class="claim-message"><span class="kv-label">הודעת הפונה:</span> {{ row.notes }}</p>

        <footer class="claim-card-foot">
          <p v-if="row.status !== 'pending'" class="claim-review-info">
            {{ STATUS_LABELS[row.status] }} ב־{{ formatDateTime(row.reviewed_at) }}
            <template v-if="row.status === 'approved' && row.type === 'removal'"> · הספק הושהה</template>
            <template v-if="row.status === 'approved' && row.type === 'claim'">
              · להשלמת ההעברה:
              <router-link v-if="row.vendor" :to="`/vendors/${row.vendor.id}`">לעריכת הספק</router-link>
            </template>
          </p>
          <div v-if="row.status === 'pending'" class="claim-actions">
            <button type="button" class="action-button action-button-primary" data-action="approve" @click="openReview(row, 'approve')">אישור</button>
            <button type="button" class="action-button action-button-danger" data-action="reject" @click="openReview(row, 'reject')">דחייה</button>
          </div>
          <router-link v-if="row.vendor" class="action-button action-button-ghost claim-small-button" :to="`/vendors/${row.vendor.id}`">לדף הספק</router-link>
        </footer>
      </article>
    </div>

    <section v-else class="panel">
      <p v-if="loading && !data" class="empty-state">טוען…</p>
      <p v-else-if="data" class="empty-state">
        {{ statusFilter === "pending" ? "אין בקשות שממתינות לבדיקה לפי הסינון הזה." : "לא נמצאו בקשות לפי הסינון הזה." }}
      </p>
    </section>

    <section v-if="data && data.meta.last_page > 1" class="panel claim-pagination">
      <PaginationBar :meta="data.meta" @page="page = $event" />
    </section>

    <ClaimReviewDialog
      v-if="review"
      :request="review.request"
      :decision="review.decision"
      :busy="busy"
      :error="reviewError"
      @cancel="review = null"
      @confirm="submitReview"
    />
  </div>
</template>
