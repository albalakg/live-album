<script setup lang="ts">
import { AUDIT_ACTION_LABELS } from "@/helpers/admin-labels";
import { formatDateTime } from "@/helpers/format-date";
import type { AdminAuditEntry } from "@/types/admin-api";

defineProps<{
  entries: AdminAuditEntry[];
  showTarget?: boolean;
}>();

function describe(values: Record<string, unknown> | null): string {
  if (!values) return "";
  return Object.entries(values)
    .map(([key, value]) => `${key}: ${typeof value === "boolean" ? (value ? "on" : "off") : String(value ?? "—")}`)
    .join(" · ");
}
</script>

<template>
  <ul v-if="entries.length" class="audit-list">
    <li v-for="entry in entries" :key="entry.id" class="audit-item">
      <div class="audit-head">
        <strong>{{ AUDIT_ACTION_LABELS[entry.action] ?? entry.action }}</strong>
        <span v-if="showTarget && entry.target_id" class="cell-muted">
          · <router-link :to="`/${entry.target_type}s/${entry.target_id}`">
            {{ entry.target_type === "user" ? "משתמש" : entry.target_type === "vendor" ? "ספק" : "אירוע" }} {{ entry.target_id }}
          </router-link>
        </span>
        <span v-if="entry.client_environment === 'prod'" class="badge badge-env-prod">PROD</span>
      </div>
      <div class="audit-meta">
        {{ formatDateTime(entry.created_at) }} · {{ entry.admin.email ?? `אדמין ${entry.admin.id}` }}
      </div>
      <div v-if="entry.before || entry.after" class="audit-diff" dir="ltr">
        <span v-if="entry.before">{{ describe(entry.before) }}</span>
        <span v-if="entry.before && entry.after"> → </span>
        <span v-if="entry.after">{{ describe(entry.after) }}</span>
      </div>
    </li>
  </ul>
  <p v-else class="empty-state">אין עדיין פעולות ניהול מתועדות.</p>
</template>
