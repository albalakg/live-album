/** Pure key builder (kept free of imports so it can be unit-tested without the app). */
export function buildCacheKey(userId: number | string | null | undefined, resource: string, eventId: number | null, params?: string): string {
  return [userId ?? "anon", eventId ?? "-", resource].concat(params ? [params] : []).join(":");
}

/** Resources that become out of date when the key's resource changes (only listed ones that are cached are touched). */
export const RELATED_RESOURCES: Record<string, string[]> = {
  guests: ["seating", "messaging.audience", "budget"],
  seating: ["guests"],
  // vendors "mine" shows budget figures and can create budget expenses; budget changes alter those figures
  budget: ["vendors.mine", "vendors.recs"],
};

export function relatedKeys(userId: number | string | null | undefined, resource: string, eventId: number | null): string[] {
  return (RELATED_RESOURCES[resource] || []).map((r) => buildCacheKey(userId, r, eventId));
}
