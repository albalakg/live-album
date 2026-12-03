<script setup lang="ts">
import { ref } from "vue";
import { formatDateTime } from "@/helpers/format-date";
import type { AdminUser, ResetLinkResult } from "@/types/admin-api";

defineProps<{
  user: AdminUser;
  busy?: boolean;
  result: ResetLinkResult | null;
  errorMessage?: string;
}>();

const emit = defineEmits<{
  create: [sendEmail: boolean];
  close: [];
}>();

const sendEmail = ref(false);
const copied = ref(false);

async function copy(url: string) {
  try {
    await navigator.clipboard.writeText(url);
    copied.value = true;
  } catch {
    copied.value = false;
  }
}
</script>

<template>
  <div class="dialog-backdrop" @click.self="emit('close')">
    <div class="dialog-card" role="dialog" aria-modal="true" aria-labelledby="reset-title">
      <h2 id="reset-title" class="dialog-title">קישור לאיפוס סיסמה</h2>
      <div v-if="!result" class="dialog-body">
        <p>
          ייווצר קישור חד־פעמי לעמוד איפוס הסיסמה הרגיל, בתוקף לשעה, עבור
          <strong dir="ltr">{{ user.email }}</strong>. קישורים קודמים יפסיקו לעבוד.
        </p>
        <p v-if="user.google_only">המשתמש נרשם עם Google. אחרי האיפוס תהיה לו גם סיסמה.</p>
        <label class="check-row">
          <input v-model="sendEmail" type="checkbox" />
          <span>לשלוח את הקישור גם במייל למשתמש</span>
        </label>
        <p v-if="errorMessage" class="form-error" role="alert">{{ errorMessage }}</p>
      </div>
      <div v-else class="dialog-body">
        <p>{{ result.emailed ? "הקישור נוצר ונשלח במייל." : "הקישור נוצר. לא נשלח מייל." }}</p>
        <p class="link-box" dir="ltr">{{ result.url }}</p>
        <p>בתוקף עד {{ formatDateTime(result.expires_at) }} (שעון ישראל).</p>
      </div>
      <div class="dialog-actions">
        <button type="button" class="action-button action-button-ghost" @click="emit('close')">
          {{ result ? "סגירה" : "ביטול" }}
        </button>
        <button
          v-if="!result"
          type="button"
          class="action-button action-button-primary"
          :disabled="busy"
          :aria-disabled="busy ? 'true' : 'false'"
          @click="emit('create', sendEmail)"
        >
          {{ busy ? "יוצר…" : "יצירת קישור" }}
        </button>
        <button
          v-else
          type="button"
          class="action-button action-button-primary"
          @click="copy(result.url)"
        >
          {{ copied ? "הועתק" : "העתקת הקישור" }}
        </button>
      </div>
    </div>
  </div>
</template>
