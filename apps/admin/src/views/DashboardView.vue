<script setup lang="ts">
import { computed } from "vue";
import AuditTrailList from "@/components/AuditTrailList.vue";
import PageHeader from "@/components/PageHeader.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import StatCard from "@/components/StatCard.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { useEnvResource } from "@/composables/use-env-resource";
import { fullName } from "@/helpers/admin-labels";
import { formatMoney, formatNumber } from "@/helpers/format-date";
import { useEnvironmentStore } from "@/stores/environment-store";
import { useSessionStore } from "@/stores/session-store";
import type { AdminEvent, AdminUser, DashboardStats, Paged } from "@/types/admin-api";

const environment = useEnvironmentStore();
const session = useSessionStore();

const stats = useEnvResource(() => session.api<DashboardStats>("GET", "/admin/dashboard"));
const recentEvents = useEnvResource(() =>
  session.api<Paged<AdminEvent>>("GET", "/admin/events?per_page=5&sort=newest")
);
const recentUsers = useEnvResource(() =>
  session.api<Paged<AdminUser>>("GET", "/admin/users?per_page=5&sort=newest")
);

const s = computed(() => stats.data.value);
</script>

<template>
  <div>
    <PageHeader
      title="לוח בקרה"
      :subtitle="environment.isProd ? 'נתוני ייצור אמיתיים' : 'נתונים מהשרת המקומי'"
    />

    <p v-if="stats.error.value" class="form-error" role="alert">{{ stats.error.value }}</p>

    <section class="stat-grid" aria-label="מונים">
      <StatCard
        label="משתמשים"
        :value="s ? formatNumber(s.users.total) : '…'"
        :hint="s ? `${formatNumber(s.users.active)} פעילים · ${formatNumber(s.users.new_7d)} חדשים השבוע` : ''"
      />
      <StatCard
        label="אירועים"
        :value="s ? formatNumber(s.events.total) : '…'"
        :hint="s ? `${formatNumber(s.events.live_now)} פעילים עכשיו · ${formatNumber(s.events.upcoming_30d)} בחודש הקרוב` : ''"
      />
      <StatCard
        label="קבצים"
        :value="s ? formatNumber(s.files.total) : '…'"
        :hint="s ? `${formatNumber(s.files.images)} תמונות · ${formatNumber(s.files.videos)} סרטונים` : ''"
      />
      <StatCard
        label="הזמנות ששולמו (30 יום)"
        :value="s ? formatNumber(s.orders.paid_30d) : '…'"
        :hint="s ? `${formatMoney(s.orders.revenue_30d)} בסך הכול` : ''"
      />
    </section>

    <div class="detail-grid">
      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">אירועים אחרונים</h2>
          <router-link class="action-button action-button-ghost" to="/events">כל האירועים</router-link>
        </div>
        <ul v-if="recentEvents.data.value?.items.length" class="recent-list">
          <li v-for="event in recentEvents.data.value.items" :key="event.id">
            <router-link class="recent-item" :to="`/events/${event.id}`">
              <span>
                <strong>{{ event.name || `אירוע ${event.id}` }}</strong>
                <span class="cell-muted"> · {{ event.owner.name || event.owner.email }}</span>
              </span>
              <StatusBadge kind="event" :status="event.status" />
            </router-link>
          </li>
        </ul>
        <p v-else class="empty-state">{{ recentEvents.loading.value ? "טוען…" : "אין אירועים." }}</p>
      </section>

      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">משתמשים חדשים</h2>
          <router-link class="action-button action-button-ghost" to="/users">כל המשתמשים</router-link>
        </div>
        <ul v-if="recentUsers.data.value?.items.length" class="recent-list">
          <li v-for="user in recentUsers.data.value.items" :key="user.id">
            <router-link class="recent-item" :to="`/users/${user.id}`">
              <span>
                <strong>{{ fullName(user) }}</strong>
                <span class="cell-muted"> · <bdi dir="ltr">{{ user.email }}</bdi></span>
              </span>
              <PlanBadge :plan="user.plan" />
            </router-link>
          </li>
        </ul>
        <p v-else class="empty-state">{{ recentUsers.loading.value ? "טוען…" : "אין משתמשים." }}</p>
      </section>
    </div>

    <section class="panel" style="margin-top: 16px">
      <div class="panel-head">
        <h2 class="panel-title">פעולות ניהול אחרונות</h2>
      </div>
      <AuditTrailList v-if="s" :entries="s.recent_admin_actions" show-target />
    </section>
  </div>
</template>
