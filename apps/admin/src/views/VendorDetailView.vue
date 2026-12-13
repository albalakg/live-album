<script setup lang="ts">
import { computed, ref } from "vue";
import { useRouter } from "vue-router";
import AuditTrailList from "@/components/AuditTrailList.vue";
import PageHeader from "@/components/PageHeader.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import VendorEditorForm from "@/components/VendorEditorForm.vue";
import VendorReasonDialog from "@/components/VendorReasonDialog.vue";
import { AdminApiError } from "@/api/admin-client";
import { useEnvResource } from "@/composables/use-env-resource";
import { LISTING_SOURCE_LABELS, VENDOR_STATUS_LABELS } from "@/helpers/admin-labels";
import { formatDateTime, formatNumber } from "@/helpers/format-date";
import { useMutationGuardStore } from "@/stores/mutation-guard-store";
import { useSessionStore } from "@/stores/session-store";
import { useToastStore } from "@/stores/toast-store";
import type { AdminVendorDetail, AdminVendorMeta, VendorStatus } from "@/types/admin-vendors";

const props = defineProps<{ id: string }>();

const router = useRouter();
const session = useSessionStore();
const guard = useMutationGuardStore();
const toast = useToastStore();

const creating = computed(() => props.id === "new");
const vendorId = computed(() => (creating.value ? 0 : Number(props.id)));

const { data: meta } = useEnvResource(() => session.api<AdminVendorMeta>("GET", "/admin/vendors/meta"));
const { data, loading, error, notFound } = useEnvResource(
  () =>
    creating.value
      ? Promise.resolve(null as AdminVendorDetail | null)
      : session.api<AdminVendorDetail>("GET", `/admin/vendors/${vendorId.value}`),
  [vendorId]
);

const vendor = computed(() => data.value?.vendor ?? null);
const editing = ref(false);
const busy = ref(false);
const errors = ref<Record<string, string[]>>({});
const formError = ref("");
const reasonFor = ref<"" | "rejected" | "suspended">("");

const title = computed(() => (creating.value ? "ספק חדש" : vendor.value?.name ?? "ספק"));

function price(): string {
  const v = vendor.value;
  if (!v) return "";
  if (v.price_on_request || v.price_from === null) return "לפי הצעה";
  return `₪${formatNumber(v.price_from)} ${v.price_unit === "head" ? "לסועד" : "לאירוע"}`;
}

async function save(payload: Record<string, unknown>) {
  busy.value = true;
  errors.value = {};
  formError.value = "";
  try {
    if (creating.value) {
      const res = await session.api<AdminVendorDetail>("POST", "/admin/vendors", payload);
      toast.show("הספק נוסף");
      router.replace(`/vendors/${res.vendor.id}`);
    } else {
      const ok = await guard.confirm({
        title: "שמירת שינויים בספק",
        lines: [`${vendor.value?.name ?? ""}: עדכון פרטי הספק`],
        confirmLabel: "שמירה",
      });
      if (!ok) return;
      data.value = await session.api<AdminVendorDetail>("PATCH", `/admin/vendors/${vendorId.value}`, payload);
      editing.value = false;
      toast.show("הספק עודכן");
    }
  } catch (err) {
    if (err instanceof AdminApiError) errors.value = err.fieldErrors ?? {};
    formError.value = err instanceof Error ? err.message : "השמירה נכשלה";
  } finally {
    busy.value = false;
  }
}

async function setStatus(status: VendorStatus, reason = "") {
  if (!vendor.value) return;
  const ok = await guard.confirm({
    title: `שינוי סטטוס ל«${VENDOR_STATUS_LABELS[status]}»`,
    lines: [
      `${vendor.value.name}: ${VENDOR_STATUS_LABELS[vendor.value.status]} → ${VENDOR_STATUS_LABELS[status]}`,
      status === "active" ? "הספק יופיע למארגני אירועים בקטלוג." : "הספק לא יופיע יותר בקטלוג.",
    ],
    confirmLabel: "אישור",
    destructive: status === "suspended" || status === "rejected",
    typeToConfirm: vendor.value.name,
  });
  if (!ok) return;
  busy.value = true;
  try {
    data.value = await session.api<AdminVendorDetail>("POST", `/admin/vendors/${vendor.value.id}/status`, {
      status,
      ...(reason ? { reason } : {}),
    });
    reasonFor.value = "";
    toast.show(`הסטטוס עודכן: ${VENDOR_STATUS_LABELS[status]}`);
  } catch (err) {
    toast.show(err instanceof Error ? err.message : "הפעולה נכשלה", "error");
  } finally {
    busy.value = false;
  }
}

async function remove() {
  if (!vendor.value) return;
  const ok = await guard.confirm({
    title: "מחיקת ספק",
    lines: [
      `${vendor.value.name} יוסר מהקטלוג.`,
      "מארגנים ששמרו אותו ימשיכו לראות את השורה אצלם (מחיקה רכה).",
    ],
    confirmLabel: "מחיקה",
    destructive: true,
    typeToConfirm: vendor.value.name,
  });
  if (!ok) return;
  busy.value = true;
  try {
    await session.api("DELETE", `/admin/vendors/${vendor.value.id}`);
    toast.show("הספק נמחק");
    router.replace("/vendors");
  } catch (err) {
    toast.show(err instanceof Error ? err.message : "המחיקה נכשלה", "error");
  } finally {
    busy.value = false;
  }
}

function regionName(key: string): string {
  return meta.value?.regions.find((r) => r.key === key)?.name ?? key;
}
function styleName(key: string): string {
  return meta.value?.styles.find((s) => s.key === key)?.name ?? key;
}
function typeName(key: string): string {
  return meta.value?.event_types.find((t) => t.key === key)?.name ?? key;
}
</script>

<template>
  <div>
    <PageHeader :title="title" :subtitle="vendor ? `${vendor.category?.name ?? ''} · ${vendor.city ?? ''}` : ''">
      <template #back>
        <router-link class="back-link" to="/vendors">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
          </svg>
          חזרה לספקים
        </router-link>
      </template>
      <template v-if="vendor && !editing" #actions>
        <button type="button" class="action-button action-button-secondary" @click="editing = true">עריכה</button>
      </template>
    </PageHeader>

    <p v-if="error" class="form-error" role="alert">{{ error }}</p>
    <p v-if="notFound" class="empty-state">הספק לא נמצא.</p>

    <section v-if="creating || editing" class="panel">
      <div class="panel-head">
        <h2 class="panel-title">{{ creating ? "פרטי הספק החדש" : "עריכת הספק" }}</h2>
      </div>
      <p v-if="formError" class="form-error" role="alert" style="margin: 0 18px 12px">{{ formError }}</p>
      <VendorEditorForm
        v-if="meta"
        :meta="meta"
        :vendor="vendor"
        :busy="busy"
        :errors="errors"
        :creating="creating"
        @submit="save"
        @cancel="creating ? router.push('/vendors') : (editing = false)"
      />
      <p v-else class="empty-state">טוען…</p>
    </section>

    <div v-else-if="vendor && data" class="detail-grid">
      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">פרטי הספק</h2>
          <span class="panel-head-badges">
            <span v-if="vendor.listing_source === 'public_index'" class="badge badge-index">אינדקס · לא מאומת</span>
            <StatusBadge kind="vendor" :status="vendor.status" />
          </span>
        </div>
        <p v-if="vendor.is_demo" class="vendor-note">ספק דוגמה (נתונים מזויפים לפיתוח מקומי).</p>
        <p v-if="vendor.listing_source === 'public_index'" class="vendor-note vendor-note-index">
          <span class="badge badge-index">אינדקס · לא מאומת</span>
          הפרופיל נבנה ממידע פומבי ובעל העסק לא נרשם בעצמו.
        </p>
        <p v-if="vendor.pending_claim_requests" class="vendor-note">
          יש {{ formatNumber(vendor.pending_claim_requests) }} בקשות בעלות / הסרה שממתינות לבדיקה ·
          <router-link :to="{ path: '/vendor-claims', query: { vendor_id: String(vendor.id) } }">לבקשות של הספק</router-link>
        </p>
        <p v-if="vendor.rejection_reason" class="vendor-note">סיבה: {{ vendor.rejection_reason }}</p>
        <div class="kv-list" style="padding: 8px 18px 18px">
          <div class="kv-row">
            <span class="kv-label">שורת תיאור</span><span class="kv-value">{{ vendor.tagline || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מחיר</span><span class="kv-value">{{ price() }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">עיר / אזור</span>
            <span class="kv-value">{{ vendor.city || "—" }} · {{ vendor.region_name || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">אזורי שירות</span>
            <span class="kv-value">{{ vendor.areas.map(regionName).join(", ") || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">סגנונות</span>
            <span class="kv-value">{{ vendor.styles.map(styleName).join(", ") || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">סוגי אירועים</span>
            <span class="kv-value">{{ vendor.event_types.map(typeName).join(", ") || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">טלפון</span><span class="kv-value" dir="ltr">{{ vendor.phone || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">אימייל</span><span class="kv-value" dir="ltr">{{ vendor.email || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">אתר</span><span class="kv-value" dir="ltr">{{ vendor.website || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">דירוג</span>
            <span class="kv-value">{{ vendor.rating ? `${vendor.rating} (${vendor.reviews} ביקורות)` : "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">חבילות</span>
            <span class="kv-value">{{ vendor.packages.map((p) => p.name).join(" · ") || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">סוג הפרופיל</span>
            <span class="kv-value">
              {{ LISTING_SOURCE_LABELS[vendor.listing_source] ?? vendor.listing_source }}
              <template v-if="vendor.verified"> · מאומת</template>
            </span>
          </div>
          <div class="kv-row">
            <span class="kv-label">הערת מקור (פנימי)</span>
            <span class="kv-value">{{ vendor.public_source_note || "—" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מקור</span>
            <span class="kv-value">
              {{ vendor.source === "signup" ? "בקשת הצטרפות" : vendor.source === "seed" ? "סידר" : "אדמין" }}
              <template v-if="vendor.owner"> · {{ vendor.owner.name || vendor.owner.email }}</template>
            </span>
          </div>
          <div class="kv-row">
            <span class="kv-label">נשלח / אושר</span>
            <span class="kv-value">{{ formatDateTime(vendor.submitted_at) }} / {{ formatDateTime(vendor.approved_at) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">שימוש</span>
            <span class="kv-value">
              נשמר ב-{{ formatNumber(data.usage.events) }} אירועים · נסגר ב-{{ formatNumber(data.usage.booked) }} ·
              {{ formatNumber(data.usage.inquiries) }} פניות
            </span>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">אישור ופעולות</h2>
        </div>
        <div class="vendor-actions">
          <button
            v-if="vendor.status !== 'active'"
            type="button"
            class="action-button action-button-primary"
            :disabled="busy"
            @click="setStatus('active')"
          >
            {{ vendor.status === "pending" ? "אישור ופרסום" : "הפעלה" }}
          </button>
          <button
            v-if="vendor.status === 'pending'"
            type="button"
            class="action-button action-button-danger"
            :disabled="busy"
            @click="reasonFor = 'rejected'"
          >
            דחייה
          </button>
          <button
            v-if="vendor.status === 'active'"
            type="button"
            class="action-button action-button-secondary"
            :disabled="busy"
            @click="reasonFor = 'suspended'"
          >
            השהיה
          </button>
          <button
            v-if="vendor.status === 'rejected' || vendor.status === 'suspended'"
            type="button"
            class="action-button action-button-secondary"
            :disabled="busy"
            @click="setStatus('pending')"
          >
            החזרה לתור האישור
          </button>
          <button type="button" class="action-button action-button-ghost" :disabled="busy" @click="remove">מחיקה</button>
        </div>
        <div class="panel-head">
          <h2 class="panel-title">יומן פעולות</h2>
        </div>
        <div style="padding: 0 18px 18px">
          <AuditTrailList :entries="data.audit" />
        </div>
      </section>
    </div>
    <p v-else-if="loading" class="empty-state">טוען…</p>

    <VendorReasonDialog
      v-if="reasonFor"
      :title="reasonFor === 'rejected' ? 'דחיית בקשת הספק' : 'השהיית הספק'"
      :confirm-label="reasonFor === 'rejected' ? 'דחייה' : 'השהיה'"
      :required="reasonFor === 'rejected'"
      :busy="busy"
      @cancel="reasonFor = ''"
      @confirm="setStatus(reasonFor || 'suspended', $event)"
    />
  </div>
</template>
