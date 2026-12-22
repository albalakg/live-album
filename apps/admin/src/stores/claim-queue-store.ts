import { ref } from "vue";
import { defineStore } from "pinia";
import { useSessionStore } from "@/stores/session-store";
import { useEnvironmentStore } from "@/stores/environment-store";
import type { AdminClaimRequestList } from "@/types/admin-claims";

/** Pending claim / removal requests count, shown as a badge next to the sidebar link. */
export const useClaimQueueStore = defineStore("claim-queue-store", () => {
  const pending = ref<number | null>(null);
  let ticket = 0;

  async function refresh() {
    const session = useSessionStore();
    const environment = useEnvironmentStore();
    const env = environment.current;
    if (!session.isSignedIn) {
      pending.value = null;
      return;
    }
    const mine = ++ticket;
    try {
      const res = await session.api<AdminClaimRequestList>("GET", "/admin/vendor-claim-requests?per_page=1");
      if (mine === ticket && env === environment.current) pending.value = Number(res.counts?.pending ?? 0);
    } catch {
      if (mine === ticket) pending.value = null;
    }
  }

  function set(value: number | null) {
    pending.value = value;
  }

  return { pending, refresh, set };
});
