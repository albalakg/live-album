import { onMounted, ref, watch, type Ref } from "vue";
import { storeToRefs } from "pinia";
import { AdminApiError } from "@/api/admin-client";
import { useEnvironmentStore } from "@/stores/environment-store";
import { useSessionStore } from "@/stores/session-store";

/** Loads data from the current environment and reloads it when the environment (or a dependency) changes. */
export function useEnvResource<T>(loader: () => Promise<T>, deps: Ref<unknown>[] = []) {
  const environment = useEnvironmentStore();
  const session = useSessionStore();
  const { current } = storeToRefs(environment);
  const { isSignedIn } = storeToRefs(session);

  const data = ref<T | null>(null) as Ref<T | null>;
  const loading = ref(false);
  const error = ref("");
  const notFound = ref(false);
  let ticket = 0;

  async function reload() {
    if (!isSignedIn.value) return;
    const mine = ++ticket;
    loading.value = true;
    error.value = "";
    notFound.value = false;
    try {
      const result = await loader();
      if (mine === ticket) data.value = result;
    } catch (err) {
      if (mine !== ticket) return;
      data.value = null;
      if (err instanceof AdminApiError && err.status === 404) notFound.value = true;
      else error.value = err instanceof Error ? err.message : "שגיאה לא צפויה";
    } finally {
      if (mine === ticket) loading.value = false;
    }
  }

  onMounted(reload);
  watch([current, isSignedIn, ...deps], () => {
    data.value = null;
    reload();
  });

  return { data, loading, error, notFound, reload };
}
