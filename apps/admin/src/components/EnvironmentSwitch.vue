<script setup lang="ts">
import { storeToRefs } from "pinia";
import ConfirmDialog from "@/components/ConfirmDialog.vue";
import { useEnvironmentStore } from "@/stores/environment-store";

const environment = useEnvironmentStore();
const { current, confirmOpen, meta } = storeToRefs(environment);
</script>

<template>
  <div class="env-cluster">
    <div class="env-switch" role="group" aria-label="בחירת סביבה">
      <button
        type="button"
        class="env-switch-btn"
        data-env="local"
        :class="{ 'is-active': current === 'local' }"
        :aria-pressed="current === 'local'"
        @click="environment.requestEnvironment('local')"
      >
        LOCAL
      </button>
      <button
        type="button"
        class="env-switch-btn"
        data-env="prod"
        :class="{ 'is-active': current === 'prod' }"
        :aria-pressed="current === 'prod'"
        @click="environment.requestEnvironment('prod')"
      >
        PROD
      </button>
    </div>
    <div class="env-url">{{ meta.apiUrl }}</div>
  </div>

  <ConfirmDialog
    v-if="confirmOpen"
    title="לעבור לסביבת הייצור?"
    confirm-label="מעבר ל-PROD"
    cancel-label="ביטול"
    variant="danger"
    prod-look
    @confirm="environment.confirmProd()"
    @cancel="environment.cancelProd()"
  >
    <p>סביבת הייצור תוצג במצב קריאה בלבד. פעולות שינוי יהיו כבויות עד לאישור נפרד.</p>
    <p>הכתובת: https://server.snapshare-live.com</p>
    <p>בשלב ההדגמה אין חיבור אמיתי לשרת — רק תצוגה של המצב.</p>
  </ConfirmDialog>
</template>

<style scoped>
.env-cluster {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 6px;
}
</style>
