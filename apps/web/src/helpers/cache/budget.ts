/**
 * The event budget (server-computed state: totals, expenses, payments, gifts) in the in-memory Vuex cache.
 * Totals are computed by the server, so after a change the view still asks the server for the new state
 * (a quiet refetch: the cached numbers stay on screen meanwhile and there is no full-page spinner).
 */
import store from "@/store";
import Auth from "@/helpers/Auth";
import { cacheKey } from "@/helpers/cache/scope";
import { relatedKeys } from "@/helpers/cache/keys";
import { budgetApi } from "@/helpers/budget/api";
import { useCachedResource } from "@/composables/useCachedResource";
import type { BudgetStateResponse } from "@/helpers/budget/types";

export const BUDGET_RESOURCE = "budget";
export const budgetKey = (eventId: number): string => cacheKey(BUDGET_RESOURCE, eventId);
const dependents = (eventId: number): string[] => relatedKeys(Auth.id(), BUDGET_RESOURCE, eventId);

/** Page-level hook: `eventId` is a reactive getter (0 / falsy = no event yet). */
export function useBudgetResource(eventId: () => number) {
  return useCachedResource<BudgetStateResponse>({
    resource: BUDGET_RESOURCE,
    key: () => (eventId() ? budgetKey(eventId()) : null),
    fetcher: () => budgetApi.state(eventId()),
  });
}

/** Forced refetch after a change (rejects on failure so the caller can show its error). Cached data stays visible meanwhile. */
export function refreshBudget(eventId: number): Promise<BudgetStateResponse> {
  return store
    .dispatch("cache/fetch", { key: budgetKey(eventId), fetcher: () => budgetApi.state(eventId), force: true })
    .then((s: BudgetStateResponse) => {
      store.dispatch("cache/invalidate", { keys: dependents(eventId) });
      return s;
    });
}

/** An endpoint already returned the full budget state (update total / forecast): store it, no extra request. */
export function seedBudget(eventId: number, state: BudgetStateResponse): void {
  store.dispatch("cache/seed", { key: budgetKey(eventId), data: state });
  store.dispatch("cache/invalidate", { keys: dependents(eventId) });
}

/** Something outside the budget page changed budget data on the server (e.g. a vendor linked to the budget). */
export function invalidateBudget(eventId: number): void {
  store.dispatch("cache/invalidate", { keys: [budgetKey(eventId)] });
}
