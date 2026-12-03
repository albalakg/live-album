<script setup lang="ts">
import { reactive } from "vue";
import type { AdminUser, UserEditPayload } from "@/types/admin-api";

const props = defineProps<{
  user: AdminUser;
  busy?: boolean;
  errors?: Record<string, string[]>;
  errorMessage?: string;
}>();

const emit = defineEmits<{
  save: [value: UserEditPayload];
  cancel: [];
}>();

const form = reactive({
  first_name: props.user.first_name,
  last_name: props.user.last_name,
  email: props.user.email,
});

function submit() {
  if (!form.first_name.trim() || !form.email.trim()) return;
  emit("save", {
    first_name: form.first_name.trim(),
    last_name: form.last_name.trim(),
    email: form.email.trim(),
  });
}

function fieldError(key: keyof UserEditPayload): string {
  return props.errors?.[key]?.[0] ?? "";
}
</script>

<template>
  <div class="dialog-backdrop" @click.self="emit('cancel')">
    <div class="dialog-card" role="dialog" aria-modal="true" aria-labelledby="edit-user-title">
      <h2 id="edit-user-title" class="dialog-title">עריכת פרטי משתמש</h2>
      <form class="form-grid" @submit.prevent="submit">
        <label>
          <span class="field-label">שם פרטי</span>
          <input v-model="form.first_name" class="field-control" type="text" required maxlength="100" />
          <span v-if="fieldError('first_name')" class="field-error">{{ fieldError("first_name") }}</span>
        </label>
        <label>
          <span class="field-label">שם משפחה</span>
          <input v-model="form.last_name" class="field-control" type="text" maxlength="100" />
          <span v-if="fieldError('last_name')" class="field-error">{{ fieldError("last_name") }}</span>
        </label>
        <label>
          <span class="field-label">אימייל</span>
          <input v-model="form.email" class="field-control" type="email" required dir="ltr" maxlength="255" />
          <span v-if="fieldError('email')" class="field-error">{{ fieldError("email") }}</span>
        </label>
        <p v-if="errorMessage" class="form-error" role="alert">{{ errorMessage }}</p>
        <div class="dialog-actions">
          <button type="button" class="action-button action-button-ghost" @click="emit('cancel')">
            ביטול
          </button>
          <button
            type="submit"
            class="action-button action-button-primary"
            :disabled="busy"
            :aria-disabled="busy ? 'true' : 'false'"
          >
            {{ busy ? "שומר…" : "שמירה" }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
