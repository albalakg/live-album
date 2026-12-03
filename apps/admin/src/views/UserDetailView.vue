<script setup lang="ts">
import { computed, ref } from "vue";
import { useRouter } from "vue-router";
import { AdminApiError } from "@/api/admin-client";
import ActionButton from "@/components/ActionButton.vue";
import AuditTrailList from "@/components/AuditTrailList.vue";
import EditUserDialog from "@/components/EditUserDialog.vue";
import PageHeader from "@/components/PageHeader.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import ResetLinkDialog from "@/components/ResetLinkDialog.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { useEnvResource } from "@/composables/use-env-resource";
import { eventTypeLabel, fullName } from "@/helpers/admin-labels";
import { formatLongDate, formatNumber, formatShortDate } from "@/helpers/format-date";
import { useMutationGuardStore } from "@/stores/mutation-guard-store";
import { useSessionStore } from "@/stores/session-store";
import { useToastStore } from "@/stores/toast-store";
import type { AdminUser, AdminUserDetail, ResetLinkResult, UserEditPayload } from "@/types/admin-api";

const props = defineProps<{ id: string }>();
const router = useRouter();
const session = useSessionStore();
const guard = useMutationGuardStore();
const toast = useToastStore();

const userId = computed(() => Number(props.id));
const { data, loading, error, notFound, reload } = useEnvResource(
  () => session.api<AdminUserDetail>("GET", `/admin/users/${userId.value}`),
  [userId]
);
const user = computed(() => data.value?.user ?? null);
const isSelf = computed(() => user.value?.id === session.me?.id);

const editOpen = ref(false);
const editBusy = ref(false);
const editErrors = ref<Record<string, string[]>>({});
const editError = ref("");

const resetOpen = ref(false);
const resetBusy = ref(false);
const resetResult = ref<ResetLinkResult | null>(null);
const resetError = ref("");

const statusBusy = ref(false);

function describeChanges(current: AdminUser, next: UserEditPayload): string[] {
  const lines: string[] = [];
  if (current.first_name !== next.first_name) lines.push(`שם פרטי: ${current.first_name} ← ${next.first_name}`);
  if (current.last_name !== next.last_name) lines.push(`שם משפחה: ${current.last_name || "—"} ← ${next.last_name || "—"}`);
  if (current.email !== next.email) lines.push(`אימייל: ${current.email} ← ${next.email}`);
  return lines;
}

async function saveUser(next: UserEditPayload) {
  const current = user.value;
  if (!current) return;
  const lines = describeChanges(current, next);
  if (!lines.length) {
    editOpen.value = false;
    return;
  }
  const ok = await guard.confirm({
    title: `לשמור את השינויים אצל ${fullName(current)}?`,
    lines,
    confirmLabel: "שמירת השינויים",
  });
  if (!ok) return;

  editBusy.value = true;
  editErrors.value = {};
  editError.value = "";
  try {
    await session.api<AdminUser>("PATCH", `/admin/users/${current.id}`, next);
    editOpen.value = false;
    toast.show("פרטי המשתמש נשמרו");
    await reload();
  } catch (err) {
    if (err instanceof AdminApiError && err.status === 422) {
      editErrors.value = err.fieldErrors;
      editError.value = Object.keys(err.fieldErrors).length ? "" : err.message;
    } else {
      editError.value = err instanceof Error ? err.message : "השמירה נכשלה";
    }
  } finally {
    editBusy.value = false;
  }
}

function openReset() {
  resetResult.value = null;
  resetError.value = "";
  resetOpen.value = true;
}

async function createResetLink(sendEmail: boolean) {
  const current = user.value;
  if (!current) return;
  const ok = await guard.confirm({
    title: "ליצור קישור לאיפוס סיסמה?",
    lines: [
      `עבור ${current.email}.`,
      sendEmail ? "הקישור יישלח גם במייל למשתמש." : "לא יישלח מייל.",
    ],
    confirmLabel: "יצירת קישור",
  });
  if (!ok) return;

  resetBusy.value = true;
  resetError.value = "";
  try {
    resetResult.value = await session.api<ResetLinkResult>(
      "POST",
      `/admin/users/${current.id}/password-reset-link`,
      { send_email: sendEmail }
    );
    await reload();
  } catch (err) {
    resetError.value = err instanceof Error ? err.message : "יצירת הקישור נכשלה";
  } finally {
    resetBusy.value = false;
  }
}

async function toggleStatus() {
  const current = user.value;
  if (!current) return;
  const disabling = current.status !== "disabled";
  const ok = await guard.confirm(
    disabling
      ? {
          title: `להשבית את ${fullName(current)}?`,
          lines: [
            "המשתמש ינותק מכל המכשירים ולא יוכל להתחבר עד שיופעל מחדש.",
            "האירועים והקבצים שלו לא נמחקים.",
          ],
          confirmLabel: "השבתת המשתמש",
          destructive: true,
          typeToConfirm: current.email,
        }
      : {
          title: `להפעיל מחדש את ${fullName(current)}?`,
          lines: ["המשתמש יוכל להתחבר שוב."],
          confirmLabel: "הפעלת המשתמש",
        }
  );
  if (!ok) return;

  statusBusy.value = true;
  try {
    await session.api<AdminUser>("POST", `/admin/users/${current.id}/status`, {
      status: disabling ? "disabled" : "active",
    });
    toast.show(disabling ? "המשתמש הושבת" : "המשתמש הופעל מחדש");
    await reload();
  } catch (err) {
    toast.show(err instanceof Error ? err.message : "הפעולה נכשלה", "error");
  } finally {
    statusBusy.value = false;
  }
}
</script>

<template>
  <div v-if="user && data">
    <PageHeader :title="fullName(user)" :subtitle="user.email">
      <template #back>
        <router-link class="back-link" to="/users">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
          </svg>
          חזרה למשתמשים
        </router-link>
      </template>
    </PageHeader>

    <div class="detail-grid">
      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">פרופיל</h2>
          <StatusBadge kind="user" :status="user.status" />
        </div>
        <div class="kv-list" style="padding: 8px 18px 18px">
          <div class="kv-row">
            <span class="kv-label">שם</span>
            <span class="kv-value">{{ fullName(user) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">אימייל</span>
            <span class="kv-value" dir="ltr">{{ user.email }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">תפקיד</span>
            <span class="kv-value">{{ user.role === "admin" ? "אדמין" : "משתמש" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">התחברות</span>
            <span class="kv-value">{{ user.google_only ? "Google בלבד" : user.auth_provider === "google" ? "Google + סיסמה" : "אימייל וסיסמה" }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">תאריך הרשמה</span>
            <span class="kv-value">{{ formatLongDate(user.created_at) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מסלול</span>
            <span class="kv-value"><PlanBadge :plan="user.plan" /></span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מספר אירועים</span>
            <span class="kv-value">{{ formatNumber(user.events_count) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מספר משתמש</span>
            <span class="kv-value">{{ user.id }}</span>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">פעולות</h2>
        </div>
        <div class="actions-stack" style="padding: 16px 18px 22px">
          <ActionButton label="עריכת שם ואימייל" variant="primary" @click="editOpen = true" />
          <ActionButton
            label="קישור לאיפוס סיסמה"
            :disabled="user.status !== 'active'"
            tooltip="רק משתמש פעיל יכול לאפס סיסמה"
            @click="openReset"
          />
          <ActionButton
            :label="user.status === 'disabled' ? 'הפעלת משתמש' : 'השבתת משתמש'"
            :variant="user.status === 'disabled' ? 'primary' : 'danger'"
            :busy="statusBusy"
            :disabled="isSelf && user.status !== 'disabled'"
            tooltip="אי אפשר להשבית את החשבון שלך"
            @click="toggleStatus"
          />
          <ActionButton
            label="תצוגת התחזות"
            variant="ghost"
            disabled
            tooltip="עוד לא מחובר. יגיע בשלב הבא, אחרי אישור"
          />
        </div>
      </section>
    </div>

    <section class="panel" style="margin-top: 16px">
      <div class="panel-head">
        <h2 class="panel-title">האירועים של המשתמש</h2>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>אירוע</th>
            <th>סוג</th>
            <th>תאריך</th>
            <th>מסלול</th>
            <th>סטטוס</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="event in data.events"
            :key="event.id"
            tabindex="0"
            @click="router.push(`/events/${event.id}`)"
            @keydown.enter="router.push(`/events/${event.id}`)"
          >
            <td>{{ event.name || `אירוע ${event.id}` }}</td>
            <td>{{ eventTypeLabel(event.event_type) }}</td>
            <td>{{ formatShortDate(event.starts_at) }}</td>
            <td><PlanBadge :plan="event.plan" /></td>
            <td><StatusBadge kind="event" :status="event.status" /></td>
          </tr>
        </tbody>
      </table>
      <p v-if="!data.events.length" class="empty-state">למשתמש הזה אין אירועים.</p>
    </section>

    <section class="panel" style="margin-top: 16px">
      <div class="panel-head">
        <h2 class="panel-title">יומן פעולות ניהול</h2>
      </div>
      <AuditTrailList :entries="data.audit" />
    </section>

    <EditUserDialog
      v-if="editOpen"
      :user="user"
      :busy="editBusy"
      :errors="editErrors"
      :error-message="editError"
      @save="saveUser"
      @cancel="editOpen = false"
    />

    <ResetLinkDialog
      v-if="resetOpen"
      :user="user"
      :busy="resetBusy"
      :result="resetResult"
      :error-message="resetError"
      @create="createResetLink"
      @close="resetOpen = false"
    />
  </div>

  <div v-else class="missing-page">
    <PageHeader
      :title="notFound ? 'משתמש לא נמצא' : loading ? 'טוען…' : 'לא ניתן לטעון את המשתמש'"
      :subtitle="notFound ? 'ייתכן שהוא קיים רק בסביבה האחרת' : error"
    >
      <template #back>
        <router-link class="back-link" to="/users">חזרה למשתמשים</router-link>
      </template>
    </PageHeader>
  </div>
</template>
