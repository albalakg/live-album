import { ref } from "vue";
import { defineStore } from "pinia";
import { useEnvironmentStore } from "@/stores/environment-store";

export interface MutationRequest {
  title: string;
  lines: string[];
  confirmLabel: string;
  /** Destructive actions (disable, archive): in PROD the admin must type this exact text. */
  destructive?: boolean;
  typeToConfirm?: string;
}

interface PendingRequest extends MutationRequest {
  isProd: boolean;
  requireTyping: boolean;
  resolve: (ok: boolean) => void;
}

/**
 * Every mutating action asks here first.
 * PROD: always a red confirmation dialog; destructive actions also need type-to-confirm.
 * LOCAL: destructive actions get a plain confirmation; other changes run directly.
 */
export const useMutationGuardStore = defineStore("mutation-guard-store", () => {
  const environment = useEnvironmentStore();
  const pending = ref<PendingRequest | null>(null);

  function confirm(request: MutationRequest): Promise<boolean> {
    const isProd = environment.isProd;
    if (!isProd && !request.destructive) return Promise.resolve(true);

    pending.value?.resolve(false);
    return new Promise<boolean>((resolve) => {
      pending.value = {
        ...request,
        isProd,
        requireTyping: isProd && Boolean(request.destructive && request.typeToConfirm),
        resolve,
      };
    });
  }

  function settle(ok: boolean) {
    const current = pending.value;
    pending.value = null;
    current?.resolve(ok);
  }

  return { pending, confirm, settle };
});
