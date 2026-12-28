import axios from "axios";
import fallbackData from "@/data/israeliVenuesFallback.json";
import { buildGoogleMapsSearchUrl, buildWazeSearchUrl } from "@/helpers/eventTools";

export interface VenueItem {
  id: string | number;
  name: string;
  city: string;
  region: string;
  region_name: string;
  lat: number;
  lng: number;
  website?: string | null;
  instagram?: string | null;
  capacity_min?: number | null;
  capacity_max?: number | null;
  verified?: boolean;
  listing_source?: string;
  fits_guests?: boolean | null;
  source?: "db" | "fallback" | "nominatim" | "custom";
  address?: string;
}

export interface VenueRegionOption {
  key: string;
  label: string;
  center: [number, number];
  zoom: number;
}

export const VENUE_REGIONS: VenueRegionOption[] = [
  { key: "all", label: "כל הארץ", center: [32.05, 34.88], zoom: 9 },
  { key: "dan", label: "גוש דן", center: [32.065, 34.805], zoom: 12 },
  { key: "sharon", label: "השרון", center: [32.29, 34.89], zoom: 11 },
  { key: "shfela", label: "שפלה ומרכז", center: [31.9, 34.82], zoom: 11 },
  { key: "north", label: "צפון", center: [32.82, 35.22], zoom: 10 },
  { key: "jlm", label: "ירושלים", center: [31.78, 35.16], zoom: 11 },
  { key: "south", label: "דרום", center: [31.38, 34.78], zoom: 9 },
];

export const REGION_LABELS: Record<string, string> = {
  north: "צפון",
  sharon: "השרון",
  dan: "גוש דן",
  shfela: "השפלה והמרכז",
  jlm: "ירושלים והסביבה",
  south: "דרום",
};

interface FallbackRawVenue {
  id: string;
  name: string;
  city: string;
  region: string;
  lat: number;
  lng: number;
  website?: string | null;
}

export const FALLBACK_VENUES: VenueItem[] = (fallbackData as FallbackRawVenue[]).map((v) => ({
  id: v.id,
  name: v.name,
  city: v.city,
  region: v.region,
  region_name: REGION_LABELS[v.region] || v.region,
  lat: v.lat,
  lng: v.lng,
  website: v.website || null,
  verified: false,
  listing_source: "public_index",
  source: "fallback",
}));

export function parseGuestEstimate(val?: string): number | undefined {
  if (!val) return undefined;
  if (val === "up-to-80") return 60;
  if (val === "80-180") return 130;
  if (val === "180-350") return 260;
  if (val === "350+") return 420;
  const n = Number(val);
  return Number.isFinite(n) && n > 0 ? Math.round(n) : undefined;
}

export interface VenueSearchParams {
  q?: string;
  region?: string;
  bbox?: [number, number, number, number];
  guests?: number;
  limit?: number;
}

export function searchFallbackVenues(params: VenueSearchParams): VenueItem[] {
  const q = (params.q || "").trim().toLowerCase();
  const region = params.region && params.region !== "all" ? params.region : "";
  const bbox = params.bbox;
  const limit = params.limit || 50;

  const filtered = FALLBACK_VENUES.filter((v) => {
    if (region && v.region !== region) return false;
    if (q) {
      const hay = (v.name + " " + v.city + " " + v.region_name).toLowerCase();
      if (!hay.includes(q)) return false;
    }
    if (bbox) {
      const [south, west, north, east] = bbox;
      if (v.lat < south || v.lat > north || v.lng < west || v.lng > east) return false;
    }
    return true;
  });

  if (q) {
    filtered.sort((a, b) => {
      const an = a.name.toLowerCase();
      const bn = b.name.toLowerCase();
      const aExact = an === q ? 0 : an.startsWith(q) ? 1 : 2;
      const bExact = bn === q ? 0 : bn.startsWith(q) ? 1 : 2;
      if (aExact !== bExact) return aExact - bExact;
      return a.name.localeCompare(b.name, "he");
    });
  }

  return filtered.slice(0, limit);
}

export async function searchVenues(
  params: VenueSearchParams
): Promise<{ venues: VenueItem[]; source: "db" | "fallback" }> {
  const queryParams: Record<string, string | number> = {};
  if (params.q && params.q.trim()) queryParams.q = params.q.trim();
  if (params.region && params.region !== "all") queryParams.region = params.region;
  if (params.bbox) queryParams.bbox = params.bbox.map((n) => n.toFixed(5)).join(",");
  if (params.guests) queryParams.guests = params.guests;
  if (params.limit) queryParams.limit = params.limit;

  try {
    const res = await axios.get("venues/search", { params: queryParams, timeout: 5000 });
    const list = (res?.data?.data?.venues || []) as VenueItem[];
    if (Array.isArray(list) && list.length > 0) {
      return {
        venues: list.map((v) => ({
          ...v,
          region_name: v.region_name || REGION_LABELS[v.region] || v.region || "",
          source: "db",
        })),
        source: "db",
      };
    }
  } catch {
    // Graceful fallback to scanned local catalog when API is unavailable or empty
  }

  return {
    venues: searchFallbackVenues(params),
    source: "fallback",
  };
}

interface NominatimHit {
  place_id: number;
  display_name: string;
  name?: string;
  lat: string;
  lon: string;
}

export async function searchNominatimAddress(query: string): Promise<VenueItem[]> {
  const q = query.trim();
  if (q.length < 2) return [];
  const url =
    "https://nominatim.openstreetmap.org/search?format=json&countrycodes=il&accept-language=he&limit=5&q=" +
    encodeURIComponent(q);
  const res = await fetch(url, { headers: { Accept: "application/json" } });
  if (!res.ok) return [];
  const hits = (await res.json()) as NominatimHit[];
  if (!Array.isArray(hits)) return [];
  return hits
    .filter((h) => h.lat && h.lon)
    .map((h) => {
      const parts = (h.display_name || "").split(",").map((s) => s.trim()).filter(Boolean);
      const primary = h.name || parts[0] || q;
      const city = parts[1] || parts[0] || "ישראל";
      return {
        id: "nom-" + h.place_id,
        name: primary,
        city,
        address: parts.slice(0, 3).join(", "),
        region: "",
        region_name: "כתובת בישראל",
        lat: Number(h.lat),
        lng: Number(h.lon),
        verified: false,
        source: "nominatim",
      };
    });
}

export function buildVenueWazeUrl(venue: {
  name?: string;
  address?: string;
  lat?: number | null;
  lng?: number | null;
}): string {
  if (typeof venue.lat === "number" && typeof venue.lng === "number" && Number.isFinite(venue.lat) && Number.isFinite(venue.lng)) {
    return `https://waze.com/ul?ll=${venue.lat.toFixed(6)},${venue.lng.toFixed(6)}&navigate=yes`;
  }
  return buildWazeSearchUrl(venue.name || "", venue.address || "");
}

export function buildVenueGoogleMapsUrl(venue: {
  name?: string;
  address?: string;
  lat?: number | null;
  lng?: number | null;
}): string {
  if (typeof venue.lat === "number" && typeof venue.lng === "number" && Number.isFinite(venue.lat) && Number.isFinite(venue.lng)) {
    return `https://www.google.com/maps/search/?api=1&query=${venue.lat.toFixed(6)},${venue.lng.toFixed(6)}`;
  }
  return buildGoogleMapsSearchUrl(venue.name || "", venue.address || "");
}
