<script setup lang="ts">
import { computed } from "vue";
import { storeToRefs } from "pinia";
import PageHeader from "@/components/PageHeader.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import StatCard from "@/components/StatCard.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { formatStorage } from "@/helpers/format-date";
import { fullName } from "@/mock/sample-data";
import { useCatalogStore } from "@/stores/catalog-store";
import { useEnvironmentStore } from "@/stores/environment-store";

const catalog = useCatalogStore();
const environment = useEnvironmentStore();
const { dashboardStats, users, events } = storeToRefs(catalog);

const recentEvents = computed(() =>
  events.value.slice().sort((a, b) => b.startsAt.localeCompare(a.startsAt)).slice(0, 5)
);

const recentUsers = computed(() =>
  users.value.slice().sort((a, b) => b.signedUpAt.localeCompare(a.signedUpAt)).slice(0, 5)
);
</script>

<template>
  <div>
    <PageHeader
      title="לוח בקרה"
      :subtitle="environment.isProd ? 'תצוגת ייצור לדוגמה, קריאה בלבד' : 'תצוגה מקומית לדוגמה'"
    />

    <section class="stat-grid" aria-label="מונים">
      <StatCard
        label="משתמשים"
        :value="dashboardStats.users.toLocaleString('he-IL')"
        hint="בסביבה הנוכחית"
      />
      <StatCard
        label="אירועים"
        :value="dashboardStats.events.toLocaleString('he-IL')"
        hint="כל הסטטוסים"
      />
      <StatCard
        label="אירועים פעילים"
        :value="dashboardStats.activeEvents.toLocaleString('he-IL')"
        hint="סטטוס פעיל בלבד"
      />
      <StatCard
        label="אחסון"
        :value="formatStorage(dashboardStats.storageMb)"
        :hint="`${dashboardStats.files.toLocaleString('he-IL')} קבצים`"
      />
    </section>

    <div class="detail-grid">
      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">אירועים אחרונים</h2>
          <router-link class="action-button action-button-ghost" to="/events">כל האירועים</router-link>
        </div>
        <ul class="recent-list">
          <li v-for="event in recentEvents" :key="event.id">
            <router-link class="recent-item" :to="`/events/${event.id}`">
              <span>
                <strong>{{ event.name }}</strong>
                <span class="cell-muted"> · {{ catalog.ownerName(event) }}</span>
              </span>
              <StatusBadge :status="event.status" />
            </router-link>
          </li>
        </ul>
      </section>

      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">משתמשים חדשים</h2>
          <router-link class="action-button action-button-ghost" to="/users">כל המשתמשים</router-link>
        </div>
        <ul class="recent-list">
          <li v-for="user in recentUsers" :key="user.id">
            <router-link class="recent-item" :to="`/users/${user.id}`">
              <span>
                <strong>{{ fullName(user) }}</strong>
                <span class="cell-muted"> · {{ user.email }}</span>
              </span>
              <PlanBadge :plan="user.plan" />
            </router-link>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>
