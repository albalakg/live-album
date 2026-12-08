import { computed, getCurrentInstance, onBeforeUnmount, onMounted, watch } from "vue";
import { useStore } from "vuex";
import type { CacheEntry } from "@/store/modules/CacheModule";
import { perfMark, perfMeasure } from "@/helpers/cache/perf";

export interface CachedResourceOptions<T> {
  /** Name used for performance marks, e.g. "guests". */
  resource: string;
  /** Reactive getter for the cache key; null while it is not known yet (e.g. no event loaded). */
  key: () => string | null;
  fetcher: () => Promise<T>;
  /** Data younger than this is not refetched (default 10s). */
  freshMs?: number;
  /** Refetch quietly when the tab regains focus / the network comes back (default true). */
  revalidateOnFocus?: boolean;
}

/**
 * Shared, in-memory stale-while-revalidate data for a page.
 *  - cached data is returned immediately; a refetch runs in the background when it is old;
 *  - `isLoading` is true only when there is NO data to show (the only time a page needs a spinner);
 *  - `isRefreshing` is true during a quiet background refetch.
 */
export function useCachedResource<T>(opts: CachedResourceOptions<T>) {
  const store = useStore();
  const entry = computed<CacheEntry<T> | null>(() => {
    const k = opts.key();
    return k ? ((store.state.cache.entries[k] as CacheEntry<T> | undefined) ?? null) : null;
  });
  const data = computed<T | null>(() => (entry.value && entry.value.hasData ? (entry.value.data as T) : null));
  const isLoading = computed(() => !!opts.key() && !data.value && !entry.value?.error);
  const isRefreshing = computed(() => !!entry.value?.refreshing && !!data.value);
  const error = computed(() => (data.value ? null : entry.value?.error ?? null));

  const mark = (what: string) => `cache:${opts.resource}:${what}`;
  let sawContent = false;

  function load(force = false): Promise<T | null> {
    const key = opts.key();
    if (!key) return Promise.resolve(null);
    return store
      .dispatch("cache/fetch", { key, fetcher: opts.fetcher, freshMs: opts.freshMs, force })
      .then((d: T) => {
        perfMark(mark("fresh"));
        perfMeasure(mark("time-to-fresh"), mark("mount"), mark("fresh"));
        return d;
      })
      .catch(() => null);
  }

  /** Forced refetch (retry button, after an import…). Cached data stays visible meanwhile. */
  const refresh = () => load(true);
  /** Refetch only when the data is older than `freshMs` or marked stale. */
  const revalidate = () => load(false);

  perfMark(mark("mount"));
  watch(
    () => opts.key(),
    (k) => {
      sawContent = false;
      if (k) void load(false);
    },
    { immediate: true }
  );

  watch(
    data,
    (d) => {
      if (d && !sawContent) {
        sawContent = true;
        perfMark(mark("content"));
        perfMeasure(mark("time-to-content"), mark("mount"), mark("content"));
      }
    },
    { immediate: true, flush: "sync" }
  );

  const onVisible = () => {
    if (typeof document === "undefined" || document.visibilityState === "visible") revalidate();
  };
  if (getCurrentInstance()) {
    onMounted(() => {
      if (opts.revalidateOnFocus === false) return;
      window.addEventListener("focus", onVisible);
      window.addEventListener("online", onVisible);
      document.addEventListener("visibilitychange", onVisible);
    });
    onBeforeUnmount(() => {
      window.removeEventListener("focus", onVisible);
      window.removeEventListener("online", onVisible);
      document.removeEventListener("visibilitychange", onVisible);
    });
  }

  return { data, isLoading, isRefreshing, error, refresh, revalidate };
}
