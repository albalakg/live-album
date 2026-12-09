/**
 * Vendors pages in the in-memory Vuex cache: meta, recommendations, "my vendors", one entry per vendor profile
 * and one per catalog query. Memory only: gone on refresh / logout.
 */
import store from "@/store";
import Auth from "@/helpers/Auth";
import { cacheKey } from "@/helpers/cache/scope";
import { buildCacheKey } from "@/helpers/cache/keys";
import { budgetKey } from "@/helpers/cache/budget";
import { vendorsApi } from "@/helpers/vendors/api";
import type { VendorsMeta, RecommendationsResponse, MyVendorsResponse, VendorDetailResponse } from "@/helpers/vendors/types";

export type VendorsKind = "meta" | "recs" | "mine" | "detail" | "catalog";

/** Longer than the 10s default where the data hardly changes on its own. */
export const VENDORS_FRESH_MS: Record<VendorsKind, number | undefined> = {
  meta: 60_000,
  recs: undefined,
  mine: undefined,
  detail: 30_000,
  catalog: undefined,
};

export const vendorsKey = (kind: VendorsKind, eventId: number, params?: string): string => cacheKey(`vendors.${kind}`, eventId, params);

/** Every catalog / vendor-profile entry of the event (their "saved" hearts and match scores can all change together). */
const prefixOf = (kind: VendorsKind, eventId: number): string => buildCacheKey(Auth.id(), `vendors.${kind}`, eventId);

type Fetchers = {
  meta: VendorsMeta;
  recs: RecommendationsResponse;
  mine: MyVendorsResponse;
  detail: VendorDetailResponse;
};

export function vendorsFetcher<K extends keyof Fetchers>(kind: K, eventId: number, vendorId?: number): () => Promise<Fetchers[K]> {
  switch (kind) {
    case "meta":
      return () => vendorsApi.meta(eventId) as Promise<Fetchers[K]>;
    case "recs":
      return () => vendorsApi.recommendations(eventId) as Promise<Fetchers[K]>;
    case "mine":
      return () => vendorsApi.mine(eventId) as Promise<Fetchers[K]>;
    default:
      return () => vendorsApi.vendor(eventId, vendorId || 0) as Promise<Fetchers[K]>;
  }
}

/** Forced quiet refetch (after a change). Rejects on failure; cached data stays on screen meanwhile. */
export function refreshVendors<K extends keyof Fetchers>(kind: K, eventId: number, vendorId?: number): Promise<Fetchers[K]> {
  return store.dispatch("cache/fetch", {
    key: vendorsKey(kind, eventId, vendorId ? String(vendorId) : undefined),
    fetcher: vendorsFetcher(kind, eventId, vendorId),
    force: true,
  });
}

/** Quiet background refetch, only when the entry exists (so a stale copy is not left to flash on the next visit). Never throws. */
export function refreshVendorsIfCached(kind: "recs" | "mine" | "meta", eventId: number): void {
  const e = store.getters["cache/entry"](vendorsKey(kind, eventId)) as { hasData: boolean } | null;
  if (e && e.hasData) void refreshVendors(kind, eventId).catch(() => null);
}

/** In-place change of a cached entry (no request). Ignored when nothing is cached. */
export function patchVendors<T>(kind: VendorsKind, eventId: number, fn: (d: T) => void, vendorId?: number): void {
  store.dispatch("cache/patch", { key: vendorsKey(kind, eventId, vendorId ? String(vendorId) : undefined), fn });
}

/** Mark entries stale: the next time somebody looks at them they refetch (cached data shows meanwhile). */
export function invalidateVendors(eventId: number, kinds: VendorsKind[], opts: { catalog?: boolean; details?: boolean } = {}): void {
  const keys = kinds.filter((k) => k !== "catalog" && k !== "detail").map((k) => vendorsKey(k, eventId));
  if (keys.length) store.dispatch("cache/invalidate", { keys });
  if (opts.catalog) store.dispatch("cache/invalidate", { prefix: prefixOf("catalog", eventId) });
  if (opts.details) store.dispatch("cache/invalidate", { prefix: prefixOf("detail", eventId) });
}

/** The budget changed because of a vendors action (an expense was created / updated). */
export function invalidateBudgetFromVendors(eventId: number): void {
  store.dispatch("cache/invalidate", { keys: [budgetKey(eventId)] });
}

/** Cache key for one catalog query (filters already reduced to their API params). */
export const catalogKey = (eventId: number, paramsJson: string): string => vendorsKey("catalog", eventId, paramsJson);
