/**
 * In-memory stale-while-revalidate cache. Data lives ONLY in this Vuex module: nothing is written to
 * localStorage / sessionStorage / IndexedDB, so a refresh or closing the tab starts clean (by design).
 *
 *  - fetch:   show cached data instantly, refetch in the background when older than `freshMs`;
 *             one request per key at a time (in-flight dedupe); a change made while a request was in the
 *             air wins over the (older) response.
 *  - mutate:  optimistic update → request → apply the server's answer → invalidate related keys;
 *             on failure the pre-change snapshot is restored (or the key is marked stale if something
 *             else touched it meanwhile).
 *  - clear:   everything is dropped on logout, login (user switch) and a 401.
 */
import type { ActionContext } from "vuex";

export interface CacheEntry<T = unknown> {
  data: T | null;
  hasData: boolean;
  /** ms epoch of the last successful fetch / seed. */
  fetchedAt: number;
  /** An invalidation (or a skipped response) asked for a refetch the next time somebody looks. */
  stale: boolean;
  refreshing: boolean;
  error: string | null;
  /** Bumped on every local change; lets a fetch notice that the user changed data while it was running. */
  version: number;
}

export interface CacheState {
  entries: Record<string, CacheEntry>;
}

export interface FetchParams<T = unknown> {
  key: string;
  fetcher: () => Promise<T>;
  /** Data younger than this is served without any request. Default 10s. */
  freshMs?: number;
  /** Always go to the network (still shows cached data meanwhile). */
  force?: boolean;
}

export interface MutateParams<D = unknown, R = unknown> {
  key: string;
  /** Applied to the cached data immediately (in place). */
  optimistic?: (data: D) => void;
  request: () => Promise<R>;
  /** Applied to the cached data once the server answered (in place), e.g. upsert the returned object. */
  apply?: (data: D, result: R) => void;
  /** Keys that depend on this one and should be refetched next time they are used. */
  invalidate?: string[];
}

export const DEFAULT_FRESH_MS = 10_000;

// Not reactive on purpose: promises and counters must not be wrapped by the Vuex state.
const inflight = new Map<string, Promise<unknown>>();
let generation = 0;

type Ctx = ActionContext<CacheState, unknown>;

function clone<T>(v: T): T {
  return v === null || v === undefined ? v : (JSON.parse(JSON.stringify(v)) as T);
}

function emptyEntry(): CacheEntry {
  return { data: null, hasData: false, fetchedAt: 0, stale: false, refreshing: false, error: null, version: 0 };
}

function messageOf(err: unknown): string {
  const e = err as { response?: { data?: { message?: string } }; message?: string };
  return e?.response?.data?.message || e?.message || "הטעינה נכשלה";
}

const CacheModule = {
  namespaced: true,

  state: (): CacheState => ({ entries: {} }),

  getters: {
    entry: (state: CacheState) => (key: string): CacheEntry | null => state.entries[key] || null,
    size: (state: CacheState): number => Object.keys(state.entries).length,
  },

  mutations: {
    FETCH_START(state: CacheState, key: string) {
      const e = state.entries[key] || (state.entries[key] = emptyEntry());
      e.refreshing = true;
      e.error = null;
    },
    SET(state: CacheState, p: { key: string; data: unknown; bump?: boolean }) {
      const e = state.entries[p.key] || (state.entries[p.key] = emptyEntry());
      if (p.bump) e.version += 1; // seeded data must beat an older response that is still in flight
      e.data = p.data;
      e.hasData = true;
      e.fetchedAt = Date.now();
      e.stale = false;
      e.refreshing = false;
      e.error = null;
    },
    /** A response was ignored because the data changed locally while it was in flight. */
    FETCH_SKIPPED(state: CacheState, key: string) {
      const e = state.entries[key];
      if (!e) return;
      e.refreshing = false;
      e.stale = true;
    },
    FETCH_FAIL(state: CacheState, p: { key: string; error: string }) {
      const e = state.entries[p.key];
      if (!e) return;
      e.refreshing = false;
      e.error = p.error;
    },
    /** In-place local change. Ignored when there is nothing cached yet. */
    PATCH(state: CacheState, p: { key: string; fn: (data: never) => void }) {
      const e = state.entries[p.key];
      if (!e || !e.hasData) return;
      p.fn(e.data as never);
      e.version += 1;
    },
    RESTORE(state: CacheState, p: { key: string; data: unknown }) {
      const e = state.entries[p.key];
      if (!e) return;
      e.data = p.data;
      e.version += 1;
    },
    INVALIDATE(state: CacheState, p: { keys?: string[]; prefix?: string }) {
      const keys = p.keys || [];
      Object.keys(state.entries).forEach((k) => {
        if (keys.includes(k) || (p.prefix !== undefined && k.startsWith(p.prefix))) state.entries[k].stale = true;
      });
    },
    CLEAR(state: CacheState) {
      state.entries = {};
    },
  },

  actions: {
    fetch(ctx: Ctx, p: FetchParams): Promise<unknown> {
      const { state, commit } = ctx;
      const e = state.entries[p.key];
      const freshMs = p.freshMs ?? DEFAULT_FRESH_MS;
      if (e && e.hasData && !p.force && !e.stale && Date.now() - e.fetchedAt < freshMs) {
        return Promise.resolve(e.data);
      }
      const running = inflight.get(p.key);
      if (running) return running;

      const gen = generation;
      const startVersion = e ? e.version : 0;
      commit("FETCH_START", p.key);
      const promise = Promise.resolve()
        .then(() => p.fetcher())
        .then(
          (data) => {
            inflight.delete(p.key);
            if (gen !== generation) return data; // logged out / switched user while waiting: drop it
            const cur = state.entries[p.key];
            if (cur && cur.hasData && cur.version !== startVersion) {
              commit("FETCH_SKIPPED", p.key);
              return cur.data;
            }
            commit("SET", { key: p.key, data });
            return data;
          },
          (err) => {
            inflight.delete(p.key);
            if (gen === generation) commit("FETCH_FAIL", { key: p.key, error: messageOf(err) });
            throw err;
          }
        );
      inflight.set(p.key, promise);
      return promise;
    },

    async mutate(ctx: Ctx, p: MutateParams): Promise<unknown> {
      const { state, commit } = ctx;
      const gen = generation;
      const before = state.entries[p.key];
      let snapshot: unknown = null;
      let hasSnapshot = false;
      let myVersion = -1;
      if (before && before.hasData && p.optimistic) {
        snapshot = clone(before.data);
        hasSnapshot = true;
        commit("PATCH", { key: p.key, fn: p.optimistic });
        myVersion = state.entries[p.key].version;
      }
      let result: unknown;
      try {
        result = await p.request();
      } catch (err) {
        if (hasSnapshot && gen === generation) {
          const cur = state.entries[p.key];
          if (cur && cur.version === myVersion) commit("RESTORE", { key: p.key, data: snapshot });
          else commit("INVALIDATE", { keys: [p.key] }); // somebody else changed it too: can't undo safely
        }
        throw err;
      }
      if (gen === generation) {
        if (p.apply) commit("PATCH", { key: p.key, fn: (d: unknown) => p.apply?.(d as never, result as never) });
        if (p.invalidate?.length) commit("INVALIDATE", { keys: p.invalidate });
      }
      return result;
    },

    /** Local-only change (no request), e.g. a child component edited a row. */
    patch({ commit }: Ctx, p: { key: string; fn: (data: never) => void }) {
      commit("PATCH", p);
    },

    /** Store data we already received from another endpoint (a deep copy, so nobody shares object references). */
    seed({ commit }: Ctx, p: { key: string; data: unknown }) {
      commit("SET", { key: p.key, data: clone(p.data), bump: true });
    },

    invalidate({ commit }: Ctx, p: { keys?: string[]; prefix?: string }) {
      commit("INVALIDATE", p);
    },

    clear({ commit }: Ctx) {
      generation += 1;
      inflight.clear();
      commit("CLEAR");
    },
  },
};

export default CacheModule;
