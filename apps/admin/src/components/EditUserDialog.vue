<script setup lang="ts">
import { reactive, watch } from "vue";
import type { AdminUser } from "@/mock/types";

const props = defineProps<{
  user: AdminUser;
}>();

const emit = defineEmits<{
  save: [value: { firstName: string; lastName: string; email: string }];
  cancel: [];
}>();

const form = reactive({
  firstName: props.user.firstName,
  lastName: props.user.lastName,
  email: props.user.email,
});

watch(
  () => props.user,
  (user) => {
    form.firstName = user.firstName;
    form.lastName = user.lastName;
    form.email = user.email;
  }
);

function submit() {
  if (!form.firstName.trim() || !form.lastName.trim() || !form.email.trim()) return;
  emit("save", {
    firstName: form.firstName,
    lastName: form.lastName,
    email: form.email,
  });
}
</script>

<template>
  <div class="dialog-backdrop" @click.self="emit('cancel')">
    <div class="dialog-card" role="dialog" aria-modal="true" aria-labelledby="edit-user-title">
      <h2 id="edit-user-title" class="dialog-title">עריכת פרטי משתמש</h2>
      <form class="form-grid" @submit.prevent="submit">
        <label>
          <span class="field-label">שם פרטי</span>
          <input v-model="form.firstName" class="field-control" type="text" required />
        </label>
        <label>
          <span class="field-label">שם משפחה</span>
          <input v-model="form.lastName" class="field-control" type="text" required />
        </label>
        <label>
          <span class="field-label">אימייל</span>
          <input v-model="form.email" class="field-control" type="email" required dir="ltr" />
        </label>
        <div class="dialog-actions">
          <button type="button" class="action-button action-button-ghost" @click="emit('cancel')">
            ביטול
          </button>
          <button type="submit" class="action-button action-button-primary">שמירה בהדגמה</button>
        </div>
      </form>
    </div>
  </div>
</template>
