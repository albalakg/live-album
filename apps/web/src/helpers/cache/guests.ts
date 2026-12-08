/**
 * The ONE shared guest list (guests + groups + stats) for the event, kept in the in-memory Vuex cache.
 * Used by Guests, Budget and smart search; seating seeds / invalidates it. Mutations update the cached
 * list from the server's own answer (no full reload after each change).
 */
import { computed } from "vue";
import store from "@/store";
import { cacheKey } from "@/helpers/cache/scope";
import { relatedKeys } from "@/helpers/cache/keys";
import { guestsApi } from "@/helpers/seating/api";
import { useCachedResource } from "@/composables/useCachedResource";
import {
  applyBulkChanges,
  BulkChanges,
  removeGroup as removeGroupFrom,
  removeGuests as removeGuestsFrom,
  upsertGroup as upsertGroupIn,
  upsertGuest as upsertGuestIn,
} from "@/helpers/cache/guestMath";
import Auth from "@/helpers/Auth";
import type { CrmGuest, GuestGroup, GuestListResponse, GuestStats, SeatingStateResponse } from "@/helpers/seating/types";

export const GUESTS_RESOURCE = "guests";
export const EMPTY_GUEST_STATS: GuestStats = {
  invitations: 0,
  people_invited: 0,
  confirmed: 0,
  declined: 0,
  maybe: 0,
  pending: 0,
  cancelled: 0,
  seated: 0,
  unseated: 0,
  without_phone: 0,
};

export const guestsKey = (eventId: number): string => cacheKey(GUESTS_RESOURCE, eventId);
const dependents = (eventId: number): string[] => relatedKeys(Auth.id(), GUESTS_RESOURCE, eventId);

/** Page-level hook: the shared list as refs. `eventId` is a reactive getter (0 / falsy = no event yet). */
export function useGuestsResource(eventId: () => number) {
  const res = useCachedResource<GuestListResponse>({
    resource: GUESTS_RESOURCE,
    key: () => (eventId() ? guestsKey(eventId()) : null),
    fetcher: () => guestsApi.list(eventId()),
  });
  return {
    ...res,
    guests: computed<CrmGuest[]>(() => res.data.value?.guests ?? []),
    groups: computed<GuestGroup[]>(() => res.data.value?.groups ?? []),
    stats: computed<GuestStats>(() => res.data.value?.stats ?? EMPTY_GUEST_STATS),
    loaded: computed(() => !!res.data.value),
  };
}

/** For non-component code (smart search): cached when fresh, otherwise fetched once and shared. */
export function loadGuestsShared(eventId: number, freshMs = 30_000): Promise<GuestListResponse> {
  return store.dispatch("cache/fetch", { key: guestsKey(eventId), fetcher: () => guestsApi.list(eventId), freshMs });
}

/** Seating's state response already contains the guest list: hand it to the cache so Guests / Budget / search open instantly. */
export function seedGuestsFromSeating(eventId: number, s: Pick<SeatingStateResponse, "guests" | "groups" | "stats">): void {
  store.dispatch("cache/seed", { key: guestsKey(eventId), data: { guests: s.guests, groups: s.groups, stats: s.stats } });
}

/** Something outside this module changed guests on the server (seating save, search action…): refetch on next use. */
export function invalidateGuests(eventId: number): void {
  store.dispatch("cache/invalidate", { keys: [guestsKey(eventId)] });
}

/** Force a quiet refetch now (after an import, where the server decides what changed). */
export function refreshGuests(eventId: number): Promise<unknown> {
  return store
    .dispatch("cache/fetch", { key: guestsKey(eventId), fetcher: () => guestsApi.list(eventId), force: true })
    .catch(() => null);
}

function patch(eventId: number, fn: (d: GuestListResponse) => void): void {
  store.dispatch("cache/patch", { key: guestsKey(eventId), fn });
}

/** The drawer saved a guest: put the server's returned row into the list. */
export function onGuestSaved(eventId: number, guest: CrmGuest): void {
  let unknownGroup = false;
  patch(eventId, (d) => {
    unknownGroup = upsertGuestIn(d, guest);
  });
  // A brand-new group was created by the drawer ("new group name"): fetch the group list quietly.
  if (unknownGroup) void refreshGuests(eventId);
  store.dispatch("cache/invalidate", { keys: dependents(eventId) });
}

export function onGuestsDeleted(eventId: number, ids: number[]): void {
  patch(eventId, (d) => removeGuestsFrom(d, ids));
  store.dispatch("cache/invalidate", { keys: dependents(eventId) });
}

/** Optimistic single status change with rollback; the server's row replaces the optimistic one. */
export function changeGuestStatus(eventId: number, guestId: number, status: number): Promise<CrmGuest> {
  return store.dispatch("cache/mutate", {
    key: guestsKey(eventId),
    optimistic: (d: GuestListResponse) => applyBulkChanges(d, [guestId], { status }),
    request: () => guestsApi.update(eventId, guestId, { status }),
    apply: (d: GuestListResponse, saved: CrmGuest) => upsertGuestIn(d, saved),
    invalidate: dependents(eventId),
  });
}

/** Optimistic bulk change with rollback. Menu changes are re-synced quietly later (the server stamps extra fields). */
export function bulkChangeGuests(eventId: number, ids: number[], changes: BulkChanges): Promise<{ updated: number }> {
  return store.dispatch("cache/mutate", {
    key: guestsKey(eventId),
    optimistic: (d: GuestListResponse) => applyBulkChanges(d, ids, changes),
    request: () => guestsApi.bulkUpdate(eventId, ids, changes),
    invalidate: dependents(eventId).concat(changes.menu ? [guestsKey(eventId)] : []),
  });
}

export function deleteGuestsBulk(eventId: number, ids: number[]): Promise<{ deleted: number }> {
  return store.dispatch("cache/mutate", {
    key: guestsKey(eventId),
    optimistic: (d: GuestListResponse) => removeGuestsFrom(d, ids),
    request: () => guestsApi.remove(eventId, ids),
    invalidate: dependents(eventId),
  });
}

export function onGroupSaved(eventId: number, group: GuestGroup): void {
  patch(eventId, (d) => upsertGroupIn(d, group));
}

export function onGroupRemoved(eventId: number, groupId: number): void {
  patch(eventId, (d) => removeGroupFrom(d, groupId));
  store.dispatch("cache/invalidate", { keys: dependents(eventId) });
}
