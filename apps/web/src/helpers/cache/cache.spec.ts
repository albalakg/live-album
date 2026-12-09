/**
 * Unit checks for the in-memory cache (Vuex module) and the guest-list math.
 * The web package has no Jest/Vitest: run `node apps/web/scripts/run-cache-checks.mjs` from the repo root
 * (bundles this file with esbuild and calls runCacheChecks). Fixture data is fake placeholder data.
 */
import { createStore } from "vuex";
import CacheModule from "@/store/modules/CacheModule";
import { buildCacheKey, relatedKeys } from "@/helpers/cache/keys";
import {
  applyBulkChanges,
  computeGuestStats,
  recountGroups,
  removeGroup,
  removeGuests,
  upsertGroup,
  upsertGuest,
} from "@/helpers/cache/guestMath";
import type { CrmGuest, GuestGroup, GuestListResponse } from "@/helpers/seating/types";

function guest(id: number, over: Partial<CrmGuest> = {}): CrmGuest {
  return {
    id,
    full_name: `אורח ${id}`,
    phone: `050-000-${1000 + id}`,
    email: null,
    status: 1,
    party_size: 2,
    kids_count: 0,
    vegetarian_count: 0,
    vegan_count: 0,
    allergies: null,
    menu_answered: false,
    menu_source: null,
    legacy_meal: null,
    side: null,
    group_id: null,
    notes: null,
    table_id: null,
    table_label: null,
    seat: null,
    ...over,
  } as CrmGuest;
}

function list(): GuestListResponse {
  const groups: GuestGroup[] = [{ id: 1, name: "משפחה", side: null, color: null, sort_order: 0, guests: 0, people: 0 } as GuestGroup];
  const guests = [guest(1, { group_id: 1, table_id: 9, table_label: "שולחן 9" }), guest(2, { status: 0 }), guest(3, { phone: null, party_size: 3 })];
  return { guests, groups: recountGroups(groups, guests), stats: computeGuestStats(guests) };
}

const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));
const deferred = <T>() => {
  let resolve!: (v: T) => void;
  let reject!: (e: unknown) => void;
  const promise = new Promise<T>((res, rej) => ((resolve = res), (reject = rej)));
  return { promise, resolve, reject };
};

export async function runCacheChecks(): Promise<{ ok: boolean; errors: string[]; passed: number }> {
  const errors: string[] = [];
  let passed = 0;
  const eq = (a: unknown, b: unknown, what: string) => {
    if (JSON.stringify(a) !== JSON.stringify(b)) errors.push(`${what}: expected ${JSON.stringify(b)}, got ${JSON.stringify(a)}`);
    else passed += 1;
  };
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const fresh = () => createStore<any>({ modules: { cache: CacheModule } });
  type Store = ReturnType<typeof fresh>;
  const entry = (s: Store, k: string) => s.state.cache.entries[k];

  // ── keys ──
  eq(buildCacheKey(3, "guests", 7), "3:7:guests", "key: user + event + resource");
  eq(buildCacheKey(null, "guests", null), "anon:-:guests", "key: anonymous / no event");
  eq(buildCacheKey(3, "vendors", 7, "catalog"), "3:7:vendors:catalog", "key: params");
  eq(relatedKeys(3, "guests", 7).includes("3:7:seating"), true, "guests invalidate seating");

  // ── related keys + prefix invalidation (budget / vendors) ──
  eq(relatedKeys(3, "budget", 7), ["3:7:vendors.mine", "3:7:vendors.recs"], "budget changes invalidate vendors mine / recs");
  eq(relatedKeys(3, "guests", 7).includes("3:7:budget"), true, "guests changes invalidate the budget");
  eq(buildCacheKey(3, "vendors.detail", 7, "12"), "3:7:vendors.detail:12", "key: vendor profile");
  {
    const s = fresh();
    ["3:7:vendors.catalog:{}", "3:7:vendors.catalog:{\"page\":2}", "3:7:vendors.detail:12", "3:7:vendors.mine", "3:8:vendors.catalog:{}", "9:7:vendors.catalog:{}"].forEach((k) =>
      s.commit("cache/SET", { key: k, data: 1 })
    );
    s.commit("cache/INVALIDATE", { prefix: buildCacheKey(3, "vendors.catalog", 7) });
    const stale = Object.keys(s.state.cache.entries).filter((k) => s.state.cache.entries[k].stale).sort();
    eq(stale, ['3:7:vendors.catalog:{"page":2}', "3:7:vendors.catalog:{}"].sort(), "prefix invalidation: only this user's / event's catalog entries");
  }

  // ── a forced refetch that fails keeps the cached screen and rejects (budget reload after a change) ──
  {
    const s = fresh();
    s.commit("cache/SET", { key: "b", data: { total: 10 } });
    let rejected = false;
    try {
      await s.dispatch("cache/fetch", { key: "b", fetcher: async () => Promise.reject(new Error("down")), force: true });
    } catch {
      rejected = true;
    }
    eq([rejected, entry(s, "b").data, entry(s, "b").hasData], [true, { total: 10 }, true], "forced refetch failure: old numbers stay, caller sees the error");
    await s.dispatch("cache/fetch", { key: "b", fetcher: async () => ({ total: 20 }), force: true });
    eq(entry(s, "b").data, { total: 20 }, "forced refetch replaces the data");
    // "assets" marker: a fetcher that throws (the store action resolved null after its error toast) is not remembered as fresh
    let calls = 0;
    const flaky = async () => {
      calls += 1;
      if (calls === 1) throw new Error("assets");
      return { at: calls };
    };
    await s.dispatch("cache/fetch", { key: "a", fetcher: flaky }).catch(() => null);
    await s.dispatch("cache/fetch", { key: "a", fetcher: flaky }).catch(() => null);
    eq([calls, entry(s, "a").hasData], [2, true], "marker: failed load is retried, success then counts as fresh");
    await s.dispatch("cache/fetch", { key: "a", fetcher: flaky }).catch(() => null);
    eq(calls, 2, "marker: fresh → no request");
  }

  // ── fetch: fresh data is served without a request, stale data is refetched ──
  {
    const s = fresh();
    let calls = 0;
    const fetcher = async () => ({ n: ++calls });
    await s.dispatch("cache/fetch", { key: "k", fetcher, freshMs: 1000 });
    await s.dispatch("cache/fetch", { key: "k", fetcher, freshMs: 1000 });
    eq(calls, 1, "fetch: second call within freshMs makes no request");
    await s.dispatch("cache/fetch", { key: "k", fetcher, freshMs: 0 });
    eq(calls, 2, "fetch: freshMs 0 refetches");
    await s.dispatch("cache/fetch", { key: "k", fetcher, freshMs: 100000, force: true });
    eq(calls, 3, "fetch: force refetches");
    s.commit("cache/INVALIDATE", { keys: ["k"] });
    await s.dispatch("cache/fetch", { key: "k", fetcher, freshMs: 100000 });
    eq(calls, 4, "fetch: invalidated key refetches");
    eq(entry(s, "k").data, { n: 4 }, "fetch: data stored");
  }

  // ── in-flight dedupe + cached data stays visible while refreshing ──
  {
    const s = fresh();
    const d = deferred<{ v: number }>();
    let calls = 0;
    const slow = () => (calls++, d.promise);
    const a = s.dispatch("cache/fetch", { key: "k", fetcher: slow });
    const b = s.dispatch("cache/fetch", { key: "k", fetcher: slow });
    await wait(0);
    eq(calls, 1, "dedupe: two simultaneous fetches share one request");
    eq(entry(s, "k").hasData, false, "first load: no data yet (spinner case)");
    d.resolve({ v: 1 });
    await Promise.all([a, b]);
    eq(entry(s, "k").data, { v: 1 }, "dedupe: both resolved with the same data");
    const d2 = deferred<{ v: number }>();
    const p = s.dispatch("cache/fetch", { key: "k", fetcher: () => d2.promise, force: true });
    eq(entry(s, "k").hasData && entry(s, "k").refreshing, true, "revalidate: old data stays while refreshing");
    d2.resolve({ v: 2 });
    await p;
    eq([entry(s, "k").data, entry(s, "k").refreshing], [{ v: 2 }, false], "revalidate: data replaced, flag cleared");
  }

  // ── failures ──
  {
    const s = fresh();
    let threw = false;
    try {
      await s.dispatch("cache/fetch", { key: "k", fetcher: async () => Promise.reject(new Error("boom")) });
    } catch {
      threw = true;
    }
    eq([threw, entry(s, "k").hasData, entry(s, "k").error, entry(s, "k").refreshing], [true, false, "boom", false], "fetch failure: error kept, no data");
    await s.dispatch("cache/fetch", { key: "k", fetcher: async () => 5 });
    eq([entry(s, "k").data, entry(s, "k").error], [5, null], "fetch retry clears the error");
    try {
      await s.dispatch("cache/fetch", { key: "k", fetcher: async () => Promise.reject(new Error("later")), force: true });
    } catch {
      /* expected */
    }
    eq([entry(s, "k").data, entry(s, "k").error], [5, "later"], "failed refresh keeps the cached data");
  }

  // ── mutate: optimistic, apply, invalidate, rollback ──
  {
    const s = fresh();
    s.commit("cache/SET", { key: "k", data: { items: [1, 2] } });
    s.commit("cache/SET", { key: "dep", data: { x: 1 } });
    const d = deferred<number>();
    const p = s.dispatch("cache/mutate", {
      key: "k",
      optimistic: (data: { items: number[] }) => data.items.push(3),
      request: () => d.promise,
      apply: (data: { items: number[] }, res: number) => data.items.push(res),
      invalidate: ["dep"],
    });
    eq(entry(s, "k").data, { items: [1, 2, 3] }, "mutate: optimistic change is visible before the server answers");
    d.resolve(4);
    await p;
    eq(entry(s, "k").data, { items: [1, 2, 3, 4] }, "mutate: server answer applied");
    eq(entry(s, "dep").stale, true, "mutate: related key invalidated");
    const bad = deferred<number>();
    const p2 = s.dispatch("cache/mutate", { key: "k", optimistic: (data: { items: number[] }) => data.items.pop(), request: () => bad.promise });
    eq(entry(s, "k").data, { items: [1, 2, 3] }, "mutate: second optimistic change");
    bad.reject(new Error("nope"));
    let failed = false;
    try {
      await p2;
    } catch {
      failed = true;
    }
    eq([failed, entry(s, "k").data], [true, { items: [1, 2, 3, 4] }], "mutate: failure restores the snapshot and rethrows");
    // two overlapping mutations: the first fails after the second changed the data -> mark stale instead of a wrong undo
    const a = deferred<number>();
    const pa = s.dispatch("cache/mutate", { key: "k", optimistic: (data: { items: number[] }) => data.items.push(10), request: () => a.promise });
    const pb = s.dispatch("cache/mutate", { key: "k", optimistic: (data: { items: number[] }) => data.items.push(11), request: async () => 1 });
    await pb;
    a.reject(new Error("late"));
    await pa.catch(() => null);
    eq([entry(s, "k").data.items.includes(11), entry(s, "k").stale], [true, true], "mutate: overlapping failure does not undo someone else's change");
  }

  // ── a local change made while a request is in flight beats the (older) response ──
  {
    const s = fresh();
    s.commit("cache/SET", { key: "k", data: { v: "old" } });
    const d = deferred<{ v: string }>();
    const p = s.dispatch("cache/fetch", { key: "k", fetcher: () => d.promise, force: true });
    s.commit("cache/PATCH", { key: "k", fn: (data: { v: string }) => (data.v = "edited") });
    d.resolve({ v: "server-older" });
    await p;
    eq([entry(s, "k").data, entry(s, "k").stale], [{ v: "edited" }, true], "race: local edit wins, key marked stale");
  }

  // ── seed: a seeded value is a deep copy and beats an older in-flight response ──
  {
    const s = fresh();
    const src = { a: [1] };
    const d = deferred<{ a: number[] }>();
    const p = s.dispatch("cache/fetch", { key: "k", fetcher: () => d.promise });
    s.dispatch("cache/seed", { key: "k", data: src });
    src.a.push(2);
    eq(entry(s, "k").data, { a: [1] }, "seed: stores a copy");
    d.resolve({ a: [] });
    await p;
    eq(entry(s, "k").data, { a: [1] }, "seed: older in-flight response does not overwrite it");
  }

  // ── clear (logout / user switch / 401): drops everything, even answers that arrive afterwards ──
  {
    const s = fresh();
    s.commit("cache/SET", { key: "1:7:guests", data: { secret: true } });
    const d = deferred<{ late: boolean }>();
    const p = s.dispatch("cache/fetch", { key: "1:7:budget", fetcher: () => d.promise });
    await s.dispatch("cache/clear");
    eq(Object.keys(s.state.cache.entries).length, 0, "clear: entries dropped");
    d.resolve({ late: true });
    await p;
    eq(Object.keys(s.state.cache.entries).length, 0, "clear: a response that arrives later is discarded");
    let calls = 0;
    await s.dispatch("cache/fetch", { key: "1:7:budget", fetcher: async () => ++calls });
    eq(calls, 1, "clear: next visit fetches again");
  }

  // ── guest list math (mirrors GuestCrmService) ──
  {
    const d = list();
    eq(d.stats, { invitations: 3, people_invited: 7, confirmed: 5, declined: 0, maybe: 0, pending: 2, cancelled: 0, seated: 2, unseated: 5, without_phone: 1 }, "stats: counts people, not rows");
    eq(d.groups[0].guests, 1, "groups: counted");
    applyBulkChanges(d, [1], { status: 2 });
    eq([d.guests[0].status, d.guests[0].table_id, d.guests[0].table_label], [2, null, null], "bulk: declined guest loses the table");
    eq([d.stats.declined, d.stats.seated], [2, 0], "bulk: stats recomputed");
    applyBulkChanges(d, [2, 3], { menu: "vegetarian" });
    eq([d.guests[1].vegetarian_count, d.guests[2].vegetarian_count, d.guests[1].menu_answered], [2, 3, true], "bulk: vegetarian = whole party");
    applyBulkChanges(d, [2], { group_id: 1 });
    eq([d.groups[0].guests, d.groups[0].people], [2, 4], "bulk: group counts follow");
    eq(upsertGuest(d, guest(4, { group_id: 99 })), true, "upsert: unknown group is reported");
    eq(d.guests.length, 4, "upsert: new guest appended");
    upsertGuest(d, { ...d.guests[0], full_name: "שונה" });
    eq([d.guests.length, d.guests[0].full_name], [4, "שונה"], "upsert: existing guest replaced");
    removeGuests(d, [2, 3]);
    eq([d.guests.map((g) => g.id), d.stats.invitations], [[1, 4], 2], "remove: rows and stats");
    upsertGroup(d, { id: 2, name: "חברים", side: null, color: null, sort_order: 1, guests: 0, people: 0 } as GuestGroup);
    eq(d.groups.length, 2, "group upsert");
    removeGroup(d, 1);
    eq([d.groups.map((g) => g.id), d.guests.every((g) => g.group_id !== 1)], [[2], true], "group remove: guests stay, ungrouped");
  }

  await wait(0);
  return { ok: errors.length === 0, errors, passed };
}
