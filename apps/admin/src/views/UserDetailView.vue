<script setup lang="ts">
import { computed, ref } from "vue";
import { useRouter } from "vue-router";
import ActionButton from "@/components/ActionButton.vue";
import ConfirmDialog from "@/components/ConfirmDialog.vue";
import EditUserDialog from "@/components/EditUserDialog.vue";
import InfoDialog from "@/components/InfoDialog.vue";
import PageHeader from "@/components/PageHeader.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { formatLongDate, formatShortDate } from "@/helpers/format-date";
import { EVENT_TYPE_LABELS, fullName } from "@/mock/sample-data";
import { useCatalogStore } from "@/stores/catalog-store";

const props = defineProps<{ id: string }>();
const catalog = useCatalogStore();
const router = useRouter();

const user = computed(() => catalog.userById.get(Number(props.id)));
const events = computed(() => (user.value ? catalog.eventsForUser(user.value.id) : []));

const editOpen = ref(false);
const resetOpen = ref(false);
const impersonateOpen = ref(false);
const statusOpen = ref(false);

function saveUser(patch: { firstName: string; lastName: string; email: string }) {
  if (!user.value) return;
  if (catalog.updateUser(user.value.id, patch)) editOpen.value = false;
}

function confirmStatus() {
  if (!user.value) return;
  const next = user.value.status === "active" ? "disabled" : "active";
  if (catalog.setUserStatus(user.value.id, next)) statusOpen.value = false;
}
</script>

<template>
  <div v-if="user">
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
          <StatusBadge :status="user.status" />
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
            <span class="kv-label">טלפון לדוגמה</span>
            <span class="kv-value" dir="ltr">{{ user.phone }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">תאריך הרשמה</span>
            <span class="kv-value">{{ formatLongDate(user.signedUpAt) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מסלול</span>
            <span class="kv-value"><PlanBadge :plan="user.plan" /></span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מספר אירועים</span>
            <span class="kv-value">{{ events.length }}</span>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">פעולות</h2>
        </div>
        <div class="actions-stack" style="padding: 16px 18px 22px">
          <ActionButton label="עריכת שם ואימייל" variant="primary" @click="editOpen = true" />
          <ActionButton label="שליחת קישור לאיפוס סיסמה" @click="resetOpen = true" />
          <ActionButton
            :label="user.status === 'active' ? 'השבתת משתמש' : 'הפעלת משתמש'"
            :variant="user.status === 'active' ? 'danger' : 'primary'"
            @click="statusOpen = true"
          />
          <ActionButton label="תצוגת התחזות" variant="ghost" @click="impersonateOpen = true" />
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
            v-for="event in events"
            :key="event.id"
            tabindex="0"
            @click="router.push(`/events/${event.id}`)"
            @keydown.enter="router.push(`/events/${event.id}`)"
          >
            <td>{{ event.name }}</td>
            <td>{{ EVENT_TYPE_LABELS[event.type] }}</td>
            <td>{{ formatShortDate(event.startsAt) }}</td>
            <td><PlanBadge :plan="event.plan" /></td>
            <td><StatusBadge :status="event.status" /></td>
          </tr>
        </tbody>
      </table>
      <p v-if="!events.length" class="empty-state">למשתמש הזה אין אירועים בסביבה הנוכחית.</p>
    </section>

    <EditUserDialog
      v-if="editOpen"
      :user="user"
      @save="saveUser"
      @cancel="editOpen = false"
    />

    <InfoDialog v-if="resetOpen" title="קישור לאיפוס סיסמה" @close="resetOpen = false">
      <p>
        בהדגמה הזו לא נשלח מייל אמיתי. בפיתוח האמיתי יישלח קישור לאיפוס אל
        <strong>{{ user.email }}</strong>.
      </p>
    </InfoDialog>

    <InfoDialog v-if="impersonateOpen" title="תצוגת התחזות" @close="impersonateOpen = false">
      <p>הפעולה הזו תופיע בגרסה הבאה, אחרי אישור הממשק.</p>
      <p>
        בפיתוח האמיתי היא תיפתח רק אחרי אישור, תתועד ביומן פעולות, ותוגבל לאירועים של המשתמש הזה
        בלבד.
      </p>
    </InfoDialog>

    <ConfirmDialog
      v-if="statusOpen"
      :title="user.status === 'active' ? 'להשבית את המשתמש?' : 'להפעיל את המשתמש מחדש?'"
      :confirm-label="user.status === 'active' ? 'השבתה' : 'הפעלה'"
      :variant="user.status === 'active' ? 'danger' : 'primary'"
      @confirm="confirmStatus"
      @cancel="statusOpen = false"
    >
      <p>
        זו פעולת הדגמה בלבד. בגרסה האמיתית השינוי יישמר בשרת ויתועד ביומן הפעולות.
      </p>
    </ConfirmDialog>
  </div>

  <div v-else class="missing-page">
    <PageHeader title="משתמש לא נמצא" subtitle="ייתכן שהוא קיים רק בסביבה האחרת">
      <template #back>
        <router-link class="back-link" to="/users">חזרה למשתמשים</router-link>
      </template>
    </PageHeader>
  </div>
</template>
