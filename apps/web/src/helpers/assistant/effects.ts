/**
 * What happens in the app after the host confirms an assistant card: refresh the in-memory cache entries that the
 * change touched (so open pages update without a reload), and hand drafts / deep links to the right screen.
 */
import store from "@/store";
import { onGuestSaved, invalidateGuests } from "@/helpers/cache/guests";
import { budgetKey, invalidateBudget, refreshBudget } from "@/helpers/cache/budget";
import { invalidateVendors, refreshVendorsIfCached } from "@/helpers/cache/vendors";
import type { ActionResult } from "./types";
import type { CrmGuest } from "@/helpers/seating/types";

/** Window event the tasks page listens to (tasks are not in the Vuex cache). */
export const ASSISTANT_DATA_EVENT = "snapshare:assistant-data-changed";

export function emitDataChanged(resource: string, eventId: number): void {
  if (typeof window === "undefined") return;
  window.dispatchEvent(new CustomEvent(ASSISTANT_DATA_EVENT, { detail: { resource, eventId } }));
}

function isCached(key: string): boolean {
  const e = store.getters["cache/entry"](key) as { hasData: boolean } | null;
  return !!(e && e.hasData);
}

export function applyActionResult(eventId: number, result: ActionResult): void {
  switch (result.resource) {
    case "guests":
      if (result.guest) onGuestSaved(eventId, result.guest as unknown as CrmGuest);
      else invalidateGuests(eventId);
      break;
    case "budget":
      // Totals are server-computed: refetch quietly when a page holds the budget (numbers stay on screen meanwhile).
      if (isCached(budgetKey(eventId))) void refreshBudget(eventId).catch(() => invalidateBudget(eventId));
      invalidateVendors(eventId, ["mine", "recs"]);
      break;
    case "vendors":
      invalidateVendors(eventId, ["mine", "recs"], { catalog: true, details: true });
      refreshVendorsIfCached("mine", eventId);
      break;
    case "tasks":
      break;
    default:
      return;
  }
  emitDataChanged(result.resource, eventId);
}
