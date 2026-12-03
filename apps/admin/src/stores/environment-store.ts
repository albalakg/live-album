import { computed, ref } from "vue";
import { defineStore } from "pinia";
import { ENVIRONMENT_META } from "@/mock/sample-data";
import type { AdminEnvironment } from "@/mock/types";

export const useEnvironmentStore = defineStore("environment-store", () => {
  const current = ref<AdminEnvironment>("local");
  const confirmOpen = ref(false);

  const meta = computed(() => ENVIRONMENT_META[current.value]);
  const isProd = computed(() => current.value === "prod");
  const isReadOnly = computed(() => current.value === "prod");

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

  return {
    current,
    confirmOpen,
    meta,
    isProd,
    isReadOnly,
    requestEnvironment,
    confirmProd,
    cancelProd,
  };
});
