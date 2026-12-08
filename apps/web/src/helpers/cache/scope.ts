import Auth from "@/helpers/Auth";
import { buildCacheKey } from "@/helpers/cache/keys";

/** Cache key scoped to the signed-in user and the event, e.g. "3:7:guests". */
export function cacheKey(resource: string, eventId: number | null, params?: string): string {
  return buildCacheKey(Auth.id(), resource, eventId, params);
}
