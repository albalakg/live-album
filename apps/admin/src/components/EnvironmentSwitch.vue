<script setup lang="ts">
import { storeToRefs } from "pinia";
import ConfirmDialog from "@/components/ConfirmDialog.vue";
import { ENVIRONMENTS } from "@/config/environments";
import { useEnvironmentStore } from "@/stores/environment-store";

const prodUrl = ENVIRONMENTS.prod.apiUrl;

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
    <p>בסביבת הייצור הנתונים אמיתיים, ושינויים נשמרים אצל לקוחות אמיתיים.</p>
    <p>כל פעולת שינוי תבקש אישור, ופעולות הרסניות ידרשו הקלדה לאישור.</p>
    <p dir="ltr">{{ prodUrl }}</p>
    <p>ל־PROD יש התחברות נפרדת מ־LOCAL.</p>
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
