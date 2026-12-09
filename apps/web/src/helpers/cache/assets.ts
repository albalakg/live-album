/**
 * Event assets + recognised people for the Assets page.
 *
 * The photo list itself already lives in the Vuex `event` module (it is shared by moderation, gallery, search…),
 * so the cache only remembers WHEN it was last fetched ("assets" marker) and skips a redundant request on a quick
 * revisit; the recognised people (+ which photos they appear in) are cached with their data.
 */
import store from "@/store";
import axios from "axios";
import { cacheKey } from "@/helpers/cache/scope";

export const assetsKey = (eventId: number): string => cacheKey("assets", eventId);
export const peopleKey = (eventId: number): string => cacheKey("people", eventId);

export interface PeopleData {
  people: Array<Record<string, unknown> & { id: number }>;
  enabled: boolean;
  status: string;
  /** Raw `{ assetId: personId[] }` map from the API (normalised by the page). */
  map: unknown;
}

/** Quiet (re)load of the event's assets into the event store; `force` ignores the freshness window. */
export function loadAssetsCached(eventId: number, force = false): Promise<unknown> {
  return store
    .dispatch("cache/fetch", {
      key: assetsKey(eventId),
      force,
      fetcher: () =>
        store.dispatch("event/getEventAssets").then((res: unknown) => {
          // The action resolves null after it showed its own error toast: do not remember that as "fresh".
          if (res === null) throw new Error("assets");
          return { at: Date.now() };
        }),
    })
    .catch(() => null);
}

export function fetchPeople(eventId: number): Promise<PeopleData> {
  return Promise.all([axios.get(`events/${eventId}/people`), axios.get(`events/${eventId}/people/asset-map`)]).then(([peopleRes, mapRes]) => {
    const data = peopleRes.data?.data ?? {};
    return {
      people: Array.isArray(data.people) ? data.people : [],
      enabled: Boolean(data.face_recognition?.enabled),
      status: data.face_recognition?.status || "disabled",
      map: mapRes.data?.data?.assets,
    };
  });
}

/** What is cached right now (no request), so a revisit can render the people strip at once. */
export function cachedPeople(eventId: number): PeopleData | null {
  const e = store.getters["cache/entry"](peopleKey(eventId)) as { hasData: boolean; data: unknown } | null;
  return e && e.hasData ? (e.data as PeopleData) : null;
}

export function loadPeopleCached(eventId: number, force = false): Promise<PeopleData> {
  return store.dispatch("cache/fetch", { key: peopleKey(eventId), force, fetcher: () => fetchPeople(eventId) });
}

/** A person was renamed / hidden here: keep the cached copy in step. */
export function patchCachedPerson(eventId: number, id: number, patch: Record<string, unknown>): void {
  store.dispatch("cache/patch", {
    key: peopleKey(eventId),
    fn: (d: PeopleData) => {
      const i = d.people.findIndex((p) => p.id === id);
      if (i >= 0) d.people.splice(i, 1, { ...d.people[i], ...patch });
    },
  });
}

export function invalidatePeople(eventId: number): void {
  store.dispatch("cache/invalidate", { keys: [peopleKey(eventId)] });
}
