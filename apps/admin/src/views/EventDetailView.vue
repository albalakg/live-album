<script setup lang="ts">
import { computed, ref } from "vue";
import ActionButton from "@/components/ActionButton.vue";
import AuditTrailList from "@/components/AuditTrailList.vue";
import FeatureToggle from "@/components/FeatureToggle.vue";
import PageHeader from "@/components/PageHeader.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { useEnvResource } from "@/composables/use-env-resource";
import { EVENT_STATUS_LABELS, eventTypeLabel } from "@/helpers/admin-labels";
import { formatDateTime, formatLongDate, formatMoney, formatNumber } from "@/helpers/format-date";
import { useMutationGuardStore } from "@/stores/mutation-guard-store";
import { useSessionStore } from "@/stores/session-store";
import { useToastStore } from "@/stores/toast-store";
import type { AdminEventDetail } from "@/types/admin-api";

const props = defineProps<{ id: string }>();
const session = useSessionStore();
const guard = useMutationGuardStore();
const toast = useToastStore();

const eventId = computed(() => Number(props.id));
const { data, loading, error, notFound } = useEnvResource(
  () => session.api<AdminEventDetail>("GET", `/admin/events/${eventId.value}`),
  [eventId]
);
const event = computed(() => data.value?.event ?? null);
const features = computed(() => data.value?.features ?? null);
const busy = ref(false);

const lockedTip = computed(() =>
  event.value?.protected ? "האירוע הזה מוגן ולא ניתן לשנות אותו מממשק הניהול" : ""
);

const title = computed(() => event.value?.name || `אירוע ${eventId.value}`);

async function setFeature(key: "seating_addon" | "messaging_pro", value: boolean) {
  if (!event.value) return;
  const name = key === "seating_addon" ? "הושבה (תוסף בתשלום)" : "הודעות Pro";
  const ok = await guard.confirm({
    title: `${value ? "להפעיל" : "לכבות"} את ${name}?`,
    lines: [`באירוע "${title.value}" (מספר ${event.value.id}).`],
    confirmLabel: value ? "הפעלה" : "כיבוי",
  });
  if (!ok) return;
  busy.value = true;
  try {
    data.value = await session.api<AdminEventDetail>("PATCH", `/admin/events/${event.value.id}/features`, {
      [key]: value,
    });
    toast.show(`${name}: ${value ? "פעיל" : "כבוי"}`);
  } catch (err) {
    toast.show(err instanceof Error ? err.message : "השינוי נכשל", "error");
  } finally {
    busy.value = false;
  }
}

async function archive() {
  if (!event.value) return;
  const ok = await guard.confirm({
    title: "להעביר את האירוע לארכיון?",
    lines: [
      `"${title.value}" (מספר ${event.value.id}) יירד מהאוויר: האורחים והבעלים לא יוכלו להיכנס אליו.`,
      "הקבצים לא נמחקים, ואפשר להחזיר אותו מהארכיון.",
    ],
    confirmLabel: "העברה לארכיון",
    destructive: true,
    typeToConfirm: String(event.value.id),
  });
  if (!ok) return;
  busy.value = true;
  try {
    data.value = await session.api<AdminEventDetail>("POST", `/admin/events/${event.value.id}/archive`);
    toast.show("האירוע הועבר לארכיון");
  } catch (err) {
    toast.show(err instanceof Error ? err.message : "הפעולה נכשלה", "error");
  } finally {
    busy.value = false;
  }
}

async function unarchive() {
  if (!event.value) return;
  const ok = await guard.confirm({
    title: "להחזיר את האירוע מהארכיון?",
    lines: ["האירוע יחזור לסטטוס שהיה לו לפני ההעברה לארכיון."],
    confirmLabel: "החזרה מהארכיון",
  });
  if (!ok) return;
  busy.value = true;
  try {
    data.value = await session.api<AdminEventDetail>("POST", `/admin/events/${event.value.id}/unarchive`, {});
    toast.show(`האירוע הוחזר: ${EVENT_STATUS_LABELS[data.value.event.status]}`);
  } catch (err) {
    toast.show(err instanceof Error ? err.message : "הפעולה נכשלה", "error");
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div v-if="event && features && data">
    <PageHeader :title="title" :subtitle="eventTypeLabel(event.event_type)">
      <template #back>
        <router-link class="back-link" to="/events">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
          </svg>
          חזרה לאירועים
        </router-link>
      </template>
    </PageHeader>

    <p v-if="event.protected" class="protected-note" role="note">
      האירוע הזה מוגן. אפשר לצפות בו, אבל השרת לא יאפשר לשנות אותו מכאן.
    </p>

    <div class="detail-grid">
      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">פרטי האירוע</h2>
          <StatusBadge kind="event" :status="event.status" />
        </div>
        <div class="kv-list" style="padding: 8px 18px 18px">
          <div class="kv-row">
            <span class="kv-label">בעלים</span>
            <span class="kv-value">
              <router-link :to="`/users/${event.owner.id}`">{{ event.owner.name || event.owner.email }}</router-link>
            </span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מסלול / חבילה</span>
            <span class="kv-value"><PlanBadge :plan="event.plan" /></span>
          </div>
          <div v-if="event.order" class="kv-row">
            <span class="kv-label">הזמנה</span>
            <span class="kv-value">
              {{ event.order.order_number }} · {{ formatMoney(event.order.price) }} ·
              {{ event.order.status === "paid" ? "שולמה" : "לא שולמה" }}
            </span>
          </div>
          <div class="kv-row">
            <span class="kv-label">תאריך האירוע</span>
            <span class="kv-value">{{ formatLongDate(event.starts_at) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">תפוגה (מחיקת קבצים)</span>
            <span class="kv-value">{{ formatLongDate(event.expires_at) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">קבצים</span>
            <span class="kv-value">
              {{ formatNumber(event.files.total) }}
              <template v-if="event.files.limit"> מתוך {{ formatNumber(event.files.limit) }}</template>
              · {{ formatNumber(event.files.images) }} תמונות · {{ formatNumber(event.files.videos) }} סרטונים
            </span>
          </div>
          <div class="kv-row">
            <span class="kv-label">העלאה אחרונה</span>
            <span class="kv-value">{{ formatDateTime(event.last_upload_at) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">קוד אירוע</span>
            <span class="kv-value" dir="ltr">{{ event.path }}</span>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">פיצ’רים ופעולות</h2>
        </div>
        <div style="padding: 4px 18px 18px">
          <FeatureToggle
            label="הושבה"
            hint="פתיחת תוסף ההושבה לאירוע (כמו רכישה)"
            :note="features.seating.feature_enabled ? '' : 'ההושבה כבויה בשרת הזה (SEATING_ENABLED)'"
            :model-value="features.seating.addon_unlocked"
            :disabled="event.protected || busy"
            :tooltip="lockedTip"
            @update:model-value="setFeature('seating_addon', $event)"
          />
          <FeatureToggle
            label="הודעות Pro"
            hint="שדרוג ההודעות לאורחים באירוע"
            :note="features.messaging.feature_enabled ? '' : 'ההודעות כבויות בשרת הזה (WHATSAPP_MESSAGING_ENABLED)'"
            :model-value="features.messaging.pro_addon"
            :disabled="event.protected || busy"
            :tooltip="lockedTip"
            @update:model-value="setFeature('messaging_pro', $event)"
          />
          <div class="actions-stack" style="margin-top: 16px">
            <ActionButton
              label="שינוי חבילה"
              disabled
              tooltip="עוד לא מחובר. דורש החלטה על חיוב והזמנות"
            />
            <ActionButton
              label="הארכת תוקף"
              disabled
              tooltip="עוד לא מחובר. דורש החלטה איך לשמור תוקף מותאם"
            />
            <ActionButton
              v-if="!event.archived"
              label="העברה לארכיון"
              variant="danger"
              :busy="busy"
              :disabled="event.protected"
              :tooltip="lockedTip"
              @click="archive"
            />
            <ActionButton
              v-else
              label="החזרה מהארכיון"
              variant="primary"
              :busy="busy"
              :disabled="event.protected"
              :tooltip="lockedTip"
              @click="unarchive"
            />
          </div>
        </div>
      </section>
    </div>

    <section class="panel" style="margin-top: 16px">
      <div class="panel-head">
        <h2 class="panel-title">יומן פעולות ניהול</h2>
      </div>
      <AuditTrailList :entries="data.audit" />
    </section>
  </div>

  <div v-else class="missing-page">
    <PageHeader
      :title="notFound ? 'אירוע לא נמצא' : loading ? 'טוען…' : 'לא ניתן לטעון את האירוע'"
      :subtitle="notFound ? 'ייתכן שהוא קיים רק בסביבה האחרת' : error"
    >
      <template #back>
        <router-link class="back-link" to="/events">חזרה לאירועים</router-link>
      </template>
    </PageHeader>
  </div>
</template>
