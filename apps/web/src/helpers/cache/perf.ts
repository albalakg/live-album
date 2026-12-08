/**
 * Performance marks for the in-memory data cache. They only exist to measure "time to content" per resource
 * (DevTools → Performance → Timings, or performance.getEntriesByType("measure")). They never throw.
 *
 *   cache:<resource>:mount          the page asked for the resource
 *   cache:<resource>:content        data was available to render (instantly on a revisit, after the first fetch on a cold visit)
 *   cache:<resource>:fresh          the background refresh finished
 *   measure cache:<resource>:time-to-content / :time-to-fresh
 */
function api(): Performance | null {
  return typeof performance !== "undefined" && typeof performance.mark === "function" ? performance : null;
}

export function perfMark(name: string): void {
  try {
    api()?.mark(name);
  } catch {
    /* ignore */
  }
}

export function perfMeasure(name: string, start: string, end: string): void {
  try {
    api()?.measure(name, start, end);
  } catch {
    /* a missing start mark must never break a page */
  }
}
