import { computed, ref } from "vue";
import { defineStore } from "pinia";
import { ENVIRONMENTS } from "@/config/environments";
import type { AdminEnvironment } from "@/types/admin-api";

/** Which server the admin app talks to. Always starts on LOCAL; PROD needs an explicit confirmation. */
export const useEnvironmentStore = defineStore("environment-store", () => {
  const current = ref<AdminEnvironment>("local");
  const confirmOpen = ref(false);

  const meta = computed(() => ENVIRONMENTS[current.value]);
  const isProd = computed(() => current.value === "prod");

  function requestEnvironment(next: AdminEnvironment) {
    if (next === current.value) return;
    if (next === "prod") {
      confirmOpen.value = true;
      return;
    }
    current.value = "local";
  }

  function confirmProd() {
    current.value = "prod";
    confirmOpen.value = false;
  }

  function cancelProd() {
    confirmOpen.value = false;
  }

  return { current, confirmOpen, meta, isProd, requestEnvironment, confirmProd, cancelProd };
});
