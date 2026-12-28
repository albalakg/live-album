<template>
  <div class="vp-wrap" dir="rtl">
    <div class="vp-head">
      <div class="vp-mode-tabs" role="tablist" aria-label="אופן בחירת מקום">
        <button
          type="button"
          role="tab"
          class="vp-tab"
          :class="{ 'is-active': mode === 'map' }"
          :aria-selected="mode === 'map'"
          @click="switchMode('map')"
        >
          חיפוש ומפה
        </button>
        <button
          type="button"
          role="tab"
          class="vp-tab"
          :class="{ 'is-active': mode === 'manual' }"
          :aria-selected="mode === 'manual'"
          @click="switchMode('manual')"
        >
          הקלדה ידנית
        </button>
      </div>
      <a
        v-if="googleMapsUrl"
        :href="googleMapsUrl"
        target="_blank"
        rel="noopener noreferrer"
        class="vp-ext-link"
      >
        פתיחה ב-Google Maps ↗
      </a>
    </div>

    <div v-if="mode === 'map'" class="vp-map-flow">
      <div class="vp-search-box" ref="searchBoxEl">
        <label class="vp-sr-only" :for="searchId">חיפוש אולם או עיר</label>
        <input
          :id="searchId"
          v-model="query"
          type="text"
          class="vp-search-input"
          placeholder="חפשו אולם, גן אירועים או עיר (למשל: עדן על המים, קאי, יפו)..."
          autocomplete="off"
          @focus="onSearchFocus"
          @input="onSearchInput"
          @keydown.esc="dropdownOpen = false"
        />
        <span v-if="searching" class="vp-spinner" aria-hidden="true"></span>
        <button
          v-else-if="query"
          type="button"
          class="vp-clear-btn"
          aria-label="ניקוי חיפוש"
          @click="clearSearch"
        >
          ×
        </button>

        <div
          v-if="dropdownOpen && (searchResults.length || nominatimResults.length || query.trim().length >= 2)"
          class="vp-dropdown"
          role="listbox"
          aria-label="תוצאות חיפוש מקום"
        >
          <ul v-if="searchResults.length" class="vp-drop-list">
            <li
              v-for="v in searchResults"
              :key="String(v.id)"
              role="option"
              :aria-selected="isSelected(v)"
              class="vp-drop-item"
              :class="{ 'is-selected': isSelected(v) }"
              @mousedown.prevent="pickVenue(v)"
            >
              <div class="vp-drop-main">
                <strong>{{ v.name }}</strong>
                <span class="vp-drop-city">{{ v.city }} · {{ v.region_name }}</span>
              </div>
              <div class="vp-drop-badges">
                <span v-if="v.verified" class="vp-badge vp-badge--verified">מאומת SnapShare</span>
                <span v-else class="vp-badge vp-badge--index">מאגר מקומות</span>
                <span v-if="v.fits_guests === true" class="vp-badge vp-badge--fit">מתאים לאורחים</span>
              </div>
            </li>
          </ul>

          <div v-else-if="!searching && query.trim().length >= 2 && !nominatimResults.length" class="vp-drop-empty">
            לא נמצא אולם בשם "{{ query.trim() }}" במאגר האולמות.
          </div>

          <ul v-if="nominatimResults.length" class="vp-drop-list vp-drop-list--nom">
            <li class="vp-drop-section-title">כתובות כלליות בישראל (OpenStreetMap)</li>
            <li
              v-for="v in nominatimResults"
              :key="String(v.id)"
              role="option"
              class="vp-drop-item"
              @mousedown.prevent="pickVenue(v)"
            >
              <div class="vp-drop-main">
                <strong>{{ v.name }}</strong>
                <span class="vp-drop-city">{{ v.address || v.city }}</span>
              </div>
              <div class="vp-drop-badges">
                <span class="vp-badge vp-badge--nom">כתובת</span>
              </div>
            </li>
          </ul>

          <div v-if="query.trim().length >= 2" class="vp-drop-footer">
            <button
              type="button"
              class="vp-nom-btn"
              :disabled="nominatimLoading"
              @mousedown.prevent="runNominatimSearch"
            >
              {{ nominatimLoading ? "מחפש כתובת בישראל..." : "חיפוש כתובת כללית בישראל (בית / חוף / רחוב)" }}
            </button>
          </div>
        </div>
      </div>

      <div class="vp-region-chips" role="group" aria-label="סינון לפי אזור">
        <button
          v-for="r in regions"
          :key="r.key"
          type="button"
          class="vp-chip"
          :class="{ 'is-selected': activeRegion === r.key }"
          @click="selectRegion(r.key)"
        >
          {{ r.label }}
        </button>
      </div>

      <div class="vp-map-shell">
        <div
          ref="mapEl"
          class="vp-leaflet-map"
          role="region"
          aria-label="מפה אינטראקטיבית של אולמות וגני אירועים בישראל"
        ></div>

        <div class="vp-count-pill" aria-live="polite">
          {{ visibleCountLabel }}
        </div>
      </div>

      <div class="vp-selected-card">
        <div v-if="venueName || venueAddress" class="vp-selected-card__info">
          <div class="vp-selected-card__title-row">
            <strong>{{ venueName || "מיקום שנבחר" }}</strong>
            <span v-if="selectedVenue?.verified" class="vp-badge vp-badge--verified">מאומת</span>
            <span v-if="selectedVenue?.fits_guests === true" class="vp-badge vp-badge--fit">מתאים לאורחים</span>
          </div>
          <span class="vp-selected-card__addr">
            {{ venueAddress || selectedVenue?.city || "לחצו על המפה או ערכו כתובת" }}
          </span>
        </div>
        <div v-else class="vp-selected-card__info vp-selected-card__info--empty">
          <strong>עדיין לא נבחר מקום</strong>
          <span>חפשו אולם למעלה, לחצו על סיכה במפה, או הקליקו בכל נקודה במפה לסימון מיקום ידני.</span>
        </div>

        <div v-if="venueName || venueAddress || selectedCoords" class="vp-selected-card__actions">
          <a
            v-if="wazeUrl"
            :href="wazeUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="vp-action-link vp-action-link--waze"
          >
            ניווט ב-Waze ↗
          </a>
          <a
            v-if="googleMapsUrl"
            :href="googleMapsUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="vp-action-link"
          >
            Google Maps ↗
          </a>
        </div>
      </div>
    </div>

    <div v-else class="vp-manual-grid">
      <label class="vp-field">
        <span>שם המקום / האולם</span>
        <input
          type="text"
          class="vp-input"
          :value="venueName"
          placeholder="למשל: עדן על המים / קאי ריזורט"
          @input="onManualName"
        />
      </label>
      <label class="vp-field">
        <span>כתובת מלאה</span>
        <input
          type="text"
          class="vp-input"
          :value="venueAddress"
          placeholder="רחוב, מספר, עיר"
          @input="onManualAddress"
        />
      </label>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, nextTick } from "vue";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import {
  VENUE_REGIONS,
  buildVenueGoogleMapsUrl,
  buildVenueWazeUrl,
  parseGuestEstimate,
  searchFallbackVenues,
  searchNominatimAddress,
  searchVenues,
  type VenueItem,
} from "@/helpers/venuesSearch";

let uid = 0;

interface LeafletRefs {
  map: L.Map | null;
  markers: L.LayerGroup | null;
  customPin: L.Marker | null;
}

const leafletStore = new WeakMap<object, LeafletRefs>();
function getLeaflet(vm: object): LeafletRefs {
  let refs = leafletStore.get(vm);
  if (!refs) {
    refs = { map: null, markers: null, customPin: null };
    leafletStore.set(vm, refs);
  }
  return refs;
}

export default defineComponent({
  name: "EventVenuePicker",

  props: {
    venueName: { type: String, default: "" },
    venueAddress: { type: String, default: "" },
    guestEstimate: { type: String, default: "" },
  },

  emits: ["update:venueName", "update:venueAddress", "select-venue"],

  data() {
    uid += 1;
    return {
      searchId: "vp-search-" + uid,
      mode: "map" as "map" | "manual",
      query: this.venueName || "",
      dropdownOpen: false as boolean,
      searching: false as boolean,
      nominatimLoading: false as boolean,
      activeRegion: "all" as string,
      regions: VENUE_REGIONS,
      searchResults: [] as VenueItem[],
      nominatimResults: [] as VenueItem[],
      mapVenues: [] as VenueItem[],
      selectedVenue: null as VenueItem | null,
      selectedCoords: null as { lat: number; lng: number } | null,
      searchTimer: null as number | null,
      bboxTimer: null as number | null,
      outsideClickHandler: null as ((e: MouseEvent) => void) | null,
    };
  },

  computed: {
    guestCount(): number | undefined {
      return parseGuestEstimate(this.guestEstimate);
    },
    wazeUrl(): string {
      return buildVenueWazeUrl({
        name: this.venueName,
        address: this.venueAddress,
        lat: this.selectedCoords?.lat ?? this.selectedVenue?.lat ?? null,
        lng: this.selectedCoords?.lng ?? this.selectedVenue?.lng ?? null,
      });
    },
    googleMapsUrl(): string {
      return buildVenueGoogleMapsUrl({
        name: this.venueName,
        address: this.venueAddress,
        lat: this.selectedCoords?.lat ?? this.selectedVenue?.lat ?? null,
        lng: this.selectedCoords?.lng ?? this.selectedVenue?.lng ?? null,
      });
    },
    visibleCountLabel(): string {
      const n = this.mapVenues.length;
      if (n === 0) return "הזיזו את המפה לצפייה באולמות";
      if (n === 1) return "אולם 1 באזור";
      return n + " אולמות באזור";
    },
  },

  watch: {
    venueName(val: string) {
      if (val && val !== this.query && !this.dropdownOpen) {
        this.query = val;
      }
    },
  },

  mounted() {
    this.outsideClickHandler = (e: MouseEvent) => {
      const box = this.$refs.searchBoxEl as HTMLElement | undefined;
      if (box && !box.contains(e.target as Node)) {
        this.dropdownOpen = false;
      }
    };
    document.addEventListener("mousedown", this.outsideClickHandler);

    if (this.mode === "map") {
      nextTick(() => this.initMap());
    }
  },

  beforeUnmount() {
    if (this.outsideClickHandler) {
      document.removeEventListener("mousedown", this.outsideClickHandler);
    }
    if (this.searchTimer) window.clearTimeout(this.searchTimer);
    if (this.bboxTimer) window.clearTimeout(this.bboxTimer);
    this.destroyMap();
  },

  methods: {
    isSelected(v: VenueItem): boolean {
      if (this.selectedVenue && String(this.selectedVenue.id) === String(v.id)) return true;
      return Boolean(this.venueName && v.name === this.venueName.trim());
    },

    switchMode(next: "map" | "manual") {
      if (this.mode === next) return;
      this.mode = next;
      if (next === "map") {
        nextTick(() => this.initMap());
      } else {
        this.destroyMap();
      }
    },

    initMap() {
      const el = this.$refs.mapEl as HTMLElement | undefined;
      if (!el) return;
      this.destroyMap();

      const map = L.map(el, {
        center: [32.08, 34.86],
        zoom: 10,
        zoomControl: true,
        scrollWheelZoom: false,
      });

      L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
        maxZoom: 19,
      }).addTo(map);

      getLeaflet(this).markers = L.layerGroup().addTo(map);
      getLeaflet(this).map = map;

      map.on("moveend zoomend", () => {
        this.scheduleBboxLoad();
      });

      map.on("click", (ev: L.LeafletMouseEvent) => {
        this.dropCustomPin(ev.latlng.lat, ev.latlng.lng);
      });

      // Match existing venueName if pre-filled
      if (this.venueName.trim()) {
        const matched = searchFallbackVenues({ q: this.venueName.trim(), limit: 1 })[0];
        if (matched && matched.name === this.venueName.trim()) {
          this.selectedVenue = matched;
          this.selectedCoords = { lat: matched.lat, lng: matched.lng };
          map.setView([matched.lat, matched.lng], 14);
        }
      }

      this.loadVenuesInView();
      window.setTimeout(() => {
        const m = getLeaflet(this).map;
        if (m) m.invalidateSize();
      }, 150);
    },

    destroyMap() {
      const refs = getLeaflet(this);
      if (refs.map) {
        refs.map.remove();
        refs.map = null;
        refs.markers = null;
        refs.customPin = null;
      }
    },

    scheduleBboxLoad() {
      if (this.bboxTimer) window.clearTimeout(this.bboxTimer);
      this.bboxTimer = window.setTimeout(() => {
        this.loadVenuesInView();
      }, 250);
    },

    async loadVenuesInView() {
      const m = getLeaflet(this).map;
      if (!m) return;
      const b = m.getBounds();
      const bbox: [number, number, number, number] = [
        b.getSouth(),
        b.getWest(),
        b.getNorth(),
        b.getEast(),
      ];
      const { venues } = await searchVenues({
        bbox,
        region: this.activeRegion !== "all" ? this.activeRegion : undefined,
        guests: this.guestCount,
        limit: 60,
      });
      this.mapVenues = venues;
      this.renderMarkers();
    },

    makePinIcon(venue: VenueItem, active: boolean): L.DivIcon {
      const safeName = venue.name.replace(/[<>&"]/g, "");
      const html = active
        ? '<div class="vp-lpin vp-lpin--active"><span class="vp-lpin__dot"></span><span class="vp-lpin__label">' +
          safeName +
          "</span></div>"
        : '<div class="vp-lpin"><span class="vp-lpin__dot"></span></div>';
      return L.divIcon({
        className: "vp-lpin-wrap",
        html,
        iconSize: active ? [28, 28] : [18, 18],
        iconAnchor: active ? [14, 14] : [9, 9],
      });
    },

    renderMarkers() {
      const layer = getLeaflet(this).markers;
      if (!layer) return;
      layer.clearLayers();

      const list = [...this.mapVenues];
      if (
        this.selectedVenue &&
        !list.some((v) => String(v.id) === String(this.selectedVenue?.id))
      ) {
        list.push(this.selectedVenue);
      }

      for (const v of list) {
        if (typeof v.lat !== "number" || typeof v.lng !== "number") continue;
        const active = this.isSelected(v);
        const marker = L.marker([v.lat, v.lng], {
          icon: this.makePinIcon(v, active),
          zIndexOffset: active ? 500 : 0,
        });
        marker.bindTooltip(v.name + (v.city ? " · " + v.city : ""), {
          direction: "top",
          offset: [0, -10],
          className: "vp-leaflet-tooltip",
        });
        marker.on("click", (ev) => {
          L.DomEvent.stopPropagation(ev);
          this.pickVenue(v);
        });
        marker.addTo(layer);
      }
    },

    dropCustomPin(lat: number, lng: number) {
      const refs = getLeaflet(this);
      if (!refs.map) return;
      if (refs.customPin) {
        refs.customPin.remove();
      }
      const icon = L.divIcon({
        className: "vp-lpin-wrap",
        html: '<div class="vp-lpin vp-lpin--active"><span class="vp-lpin__dot"></span><span class="vp-lpin__label">מיקום נבחר</span></div>',
        iconSize: [28, 28],
        iconAnchor: [14, 14],
      });
      refs.customPin = L.marker([lat, lng], { icon, zIndexOffset: 600 }).addTo(refs.map);
      const coordLabel = lat.toFixed(5) + ", " + lng.toFixed(5);
      const name = this.venueName.trim() || "מיקום מותאם על המפה";
      this.selectedVenue = null;
      this.selectedCoords = { lat, lng };
      this.renderMarkers();

      this.$emit("update:venueName", name);
      this.$emit("update:venueAddress", coordLabel);
      this.$emit("select-venue", {
        name,
        address: coordLabel,
        wazeUrl: buildVenueWazeUrl({ name, address: coordLabel, lat, lng }),
        lat,
        lng,
      });
    },

    onSearchFocus() {
      this.dropdownOpen = true;
      if (!this.searchResults.length) {
        this.runSearch(this.query);
      }
    },

    onSearchInput() {
      this.dropdownOpen = true;
      this.nominatimResults = [];
      if (this.searchTimer) window.clearTimeout(this.searchTimer);
      this.searchTimer = window.setTimeout(() => {
        this.runSearch(this.query);
      }, 200);
    },

    async runSearch(rawQ: string) {
      const q = rawQ.trim();
      this.searching = true;
      try {
        const { venues } = await searchVenues({
          q: q || undefined,
          region: this.activeRegion !== "all" ? this.activeRegion : undefined,
          guests: this.guestCount,
          limit: 12,
        });
        this.searchResults = venues;
      } finally {
        this.searching = false;
      }
    },

    async runNominatimSearch() {
      const q = this.query.trim();
      if (q.length < 2 || this.nominatimLoading) return;
      this.nominatimLoading = true;
      try {
        this.nominatimResults = await searchNominatimAddress(q);
      } catch {
        this.nominatimResults = [];
      } finally {
        this.nominatimLoading = false;
      }
    },

    selectRegion(regionKey: string) {
      this.activeRegion = regionKey;
      const opt = VENUE_REGIONS.find((r) => r.key === regionKey);
      const m = getLeaflet(this).map;
      if (opt && m) {
        m.flyTo(opt.center, opt.zoom, { duration: 0.65 });
      }
      if (this.dropdownOpen) {
        this.runSearch(this.query);
      }
    },

    pickVenue(venue: VenueItem) {
      const refs = getLeaflet(this);
      if (refs.customPin) {
        refs.customPin.remove();
        refs.customPin = null;
      }
      this.selectedVenue = venue;
      this.selectedCoords = { lat: venue.lat, lng: venue.lng };
      this.query = venue.name;
      this.dropdownOpen = false;

      const address =
        venue.address ||
        (venue.city && venue.region_name
          ? venue.city + ", " + venue.region_name
          : venue.city || "");

      this.$emit("update:venueName", venue.name);
      this.$emit("update:venueAddress", address);
      this.$emit("select-venue", {
        name: venue.name,
        address,
        wazeUrl: buildVenueWazeUrl({
          name: venue.name,
          address,
          lat: venue.lat,
          lng: venue.lng,
        }),
        lat: venue.lat,
        lng: venue.lng,
      });

      if (refs.map && Number.isFinite(venue.lat) && Number.isFinite(venue.lng)) {
        refs.map.flyTo([venue.lat, venue.lng], 15, { duration: 0.7 });
      }
      this.renderMarkers();
    },

    clearSearch() {
      this.query = "";
      this.nominatimResults = [];
      this.dropdownOpen = false;
    },

    onManualName(e: Event) {
      const val = (e.target as HTMLInputElement).value;
      this.$emit("update:venueName", val);
    },

    onManualAddress(e: Event) {
      const val = (e.target as HTMLInputElement).value;
      this.$emit("update:venueAddress", val);
    },
  },
});
</script>

<style scoped lang="scss">
.vp-wrap {
  display: flex;
  flex-direction: column;
  gap: 12px;
  font-family: "Heebo", system-ui, sans-serif;
  max-width: 100%;
}

.vp-sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
}

.vp-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
}

.vp-mode-tabs {
  display: inline-flex;
  background: #f0ebe1;
  border-radius: 999px;
  padding: 3px;
  gap: 2px;
}

.vp-tab {
  border: none;
  background: transparent;
  color: #4f4840;
  font-family: inherit;
  font-size: 13px;
  font-weight: 600;
  padding: 6px 14px;
  border-radius: 999px;
  cursor: pointer;
  transition: background 0.16s ease, color 0.16s ease;

  &.is-active {
    background: #1a1612;
    color: #ffffff;
  }
}

.vp-ext-link {
  font-size: 12.5px;
  font-weight: 600;
  color: #6f5122;
  text-decoration: none;

  &:hover {
    text-decoration: underline;
  }
}

.vp-map-flow {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.vp-search-box {
  position: relative;
}

.vp-search-input {
  width: 100%;
  box-sizing: border-box;
  border: 1px solid #d8d0c3;
  border-radius: 12px;
  padding: 11px 14px 11px 38px;
  font-family: inherit;
  font-size: 14px;
  background: #ffffff;
  color: #161310;
  transition: border-color 0.16s ease, box-shadow 0.16s ease;

  &:focus {
    outline: none;
    border-color: #b48a46;
    box-shadow: 0 0 0 3px rgba(180, 138, 70, 0.16);
  }
}

.vp-clear-btn {
  position: absolute;
  left: 10px;
  top: 50%;
  transform: translateY(-50%);
  border: none;
  background: #efeae0;
  color: #161310;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  cursor: pointer;
  font-size: 16px;
  line-height: 1;
}

.vp-spinner {
  position: absolute;
  left: 12px;
  top: 50%;
  width: 16px;
  height: 16px;
  margin-top: -8px;
  border: 2px solid #d8d0c3;
  border-top-color: #8c6626;
  border-radius: 50%;
  animation: vp-spin 0.7s linear infinite;
}

@keyframes vp-spin {
  to {
    transform: rotate(360deg);
  }
}

.vp-dropdown {
  position: absolute;
  z-index: 600;
  top: calc(100% + 6px);
  right: 0;
  left: 0;
  background: #ffffff;
  border: 1px solid #ded7cb;
  border-radius: 14px;
  box-shadow: 0 14px 30px rgba(22, 19, 16, 0.14);
  overflow: hidden;
  max-height: 310px;
  overflow-y: auto;
}

.vp-drop-list {
  margin: 0;
  padding: 6px;
  list-style: none;
}

.vp-drop-list--nom {
  border-top: 1px solid #efeae0;
  background: #fcfaf6;
}

.vp-drop-section-title {
  padding: 6px 10px 4px;
  font-size: 11px;
  font-weight: 700;
  color: #776c5f;
}

.vp-drop-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 9px 10px;
  border-radius: 10px;
  cursor: pointer;
  transition: background 0.12s ease;

  &:hover,
  &.is-selected {
    background: #f5f0e6;
  }
}

.vp-drop-main {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;

  strong {
    font-size: 14px;
    font-weight: 700;
    color: #161310;
  }
}

.vp-drop-city {
  font-size: 12px;
  color: #5b534a;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.vp-drop-badges {
  display: flex;
  align-items: center;
  gap: 5px;
  flex-shrink: 0;
  flex-wrap: wrap;
}

.vp-badge {
  display: inline-flex;
  align-items: center;
  font-size: 11px;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 999px;
  line-height: 1.4;

  &--verified {
    background: #1a1612;
    color: #ffffff;
  }

  &--index {
    background: #efeae0;
    color: #564c3f;
  }

  &--fit {
    background: #e3f2e8;
    color: #1a5933;
  }

  &--nom {
    background: #e9eff6;
    color: #214a72;
  }
}

.vp-drop-empty {
  padding: 12px 14px;
  font-size: 13px;
  color: #5b534a;
}

.vp-drop-footer {
  border-top: 1px solid #efeae0;
  padding: 8px;
  background: #faf7f2;
}

.vp-nom-btn {
  width: 100%;
  border: 1px dashed #c6b698;
  background: #ffffff;
  color: #5d441b;
  font-family: inherit;
  font-size: 12.5px;
  font-weight: 600;
  padding: 8px 12px;
  border-radius: 10px;
  cursor: pointer;
  transition: background 0.14s ease, border-color 0.14s ease;

  &:hover:not(:disabled) {
    background: #f6efe2;
    border-color: #a68243;
  }

  &:disabled {
    opacity: 0.65;
    cursor: wait;
  }
}

.vp-region-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.vp-chip {
  border: 1px solid #dfd8cc;
  background: #faf8f4;
  color: #3d3730;
  font-family: inherit;
  font-size: 12px;
  font-weight: 600;
  padding: 5px 11px;
  border-radius: 999px;
  cursor: pointer;
  transition: background 0.14s ease, color 0.14s ease, border-color 0.14s ease;

  &:hover {
    border-color: #b48a46;
    background: #f5efe3;
  }

  &.is-selected {
    background: #1a1612;
    border-color: #1a1612;
    color: #ffffff;
  }
}

.vp-map-shell {
  position: relative;
  border-radius: 16px;
  overflow: hidden;
  border: 1px solid #ded6c8;
  background: #ebe6dc;
}

.vp-leaflet-map {
  width: 100%;
  height: 300px;
  z-index: 1;
}

.vp-count-pill {
  position: absolute;
  top: 10px;
  right: 10px;
  z-index: 410;
  background: rgba(26, 22, 18, 0.88);
  color: #ffffff;
  font-size: 12px;
  font-weight: 600;
  padding: 5px 11px;
  border-radius: 999px;
  pointer-events: none;
  box-shadow: 0 4px 12px rgba(22, 19, 16, 0.22);
}

.vp-selected-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  background: #faf7f1;
  border: 1px solid #e2d9c9;
  border-radius: 14px;
  padding: 12px 14px;
}

.vp-selected-card__info {
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
  flex: 1 1 200px;

  strong {
    font-size: 14.5px;
    font-weight: 700;
    color: #161310;
  }

  &--empty strong {
    color: #4f4840;
    font-size: 13.5px;
  }
}

.vp-selected-card__title-row {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.vp-selected-card__addr,
.vp-selected-card__info--empty span {
  font-size: 12.5px;
  color: #5b534a;
}

.vp-selected-card__actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.vp-action-link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 12.5px;
  font-weight: 700;
  padding: 7px 12px;
  border-radius: 10px;
  text-decoration: none;
  border: 1px solid #d7cbb8;
  background: #ffffff;
  color: #161310;
  transition: background 0.14s ease, border-color 0.14s ease;

  &:hover {
    background: #f3ece0;
    border-color: #b48a46;
  }

  &--waze {
    background: #1a1612;
    border-color: #1a1612;
    color: #ffffff;

    &:hover {
      background: #2f2820;
      border-color: #2f2820;
      color: #ffffff;
    }
  }
}

.vp-manual-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.vp-field {
  display: flex;
  flex-direction: column;
  gap: 5px;

  span {
    font-size: 12.5px;
    font-weight: 600;
    color: #4f4840;
  }
}

.vp-input {
  width: 100%;
  box-sizing: border-box;
  border: 1px solid #d8d0c3;
  border-radius: 10px;
  padding: 10px 12px;
  font-family: inherit;
  font-size: 14px;
  background: #ffffff;
  color: #161310;

  &:focus {
    outline: none;
    border-color: #b48a46;
  }
}

:deep(.leaflet-tile-pane) {
  filter: sepia(0.14) saturate(0.84) brightness(1.02) contrast(0.96);
}

:deep(.leaflet-control-zoom a) {
  color: #161310;
  background: #ffffff;
  border-color: #dcd3c4;
}

:deep(.leaflet-control-attribution) {
  background: rgba(255, 255, 255, 0.85);
  color: #4f4840;
  font-size: 10px;
  direction: ltr;

  a {
    color: #6f5122;
  }
}

:deep(.vp-lpin-wrap) {
  background: transparent;
  border: none;
}

:deep(.vp-lpin) {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 18px;
  height: 18px;
}

:deep(.vp-lpin__dot) {
  width: 13px;
  height: 13px;
  border-radius: 50%;
  background: #1a1612;
  border: 2.5px solid #e6c68a;
  box-shadow: 0 2px 6px rgba(22, 19, 16, 0.35);
  transition: transform 0.14s ease;
}

:deep(.vp-lpin:hover .vp-lpin__dot) {
  transform: scale(1.25);
}

:deep(.vp-lpin--active) {
  width: 28px;
  height: 28px;
}

:deep(.vp-lpin--active .vp-lpin__dot) {
  width: 18px;
  height: 18px;
  background: #b48a46;
  border: 3px solid #1a1612;
  box-shadow: 0 0 0 4px rgba(180, 138, 70, 0.32), 0 4px 12px rgba(22, 19, 16, 0.4);
}

:deep(.vp-lpin__label) {
  position: absolute;
  bottom: calc(100% + 4px);
  left: 50%;
  transform: translateX(-50%);
  white-space: nowrap;
  background: #1a1612;
  color: #ffffff;
  font-family: "Heebo", system-ui, sans-serif;
  font-size: 11.5px;
  font-weight: 700;
  padding: 3px 9px;
  border-radius: 8px;
  box-shadow: 0 4px 12px rgba(22, 19, 16, 0.28);
  pointer-events: none;
}

:deep(.vp-leaflet-tooltip) {
  background: #1a1612;
  color: #ffffff;
  border: none;
  border-radius: 8px;
  font-family: "Heebo", system-ui, sans-serif;
  font-size: 12px;
  font-weight: 600;
  padding: 4px 9px;
  box-shadow: 0 4px 12px rgba(22, 19, 16, 0.25);
  direction: rtl;
}

:deep(.vp-leaflet-tooltip::before) {
  border-top-color: #1a1612;
}

@media (max-width: 640px) {
  .vp-leaflet-map {
    height: 250px;
  }

  .vp-manual-grid {
    grid-template-columns: 1fr;
  }

  .vp-selected-card {
    flex-direction: column;
    align-items: stretch;
  }

  .vp-selected-card__info {
    flex: 0 0 auto;
  }

  .vp-selected-card__actions {
    width: 100%;
  }

  .vp-action-link {
    flex: 1 1 auto;
    justify-content: center;
  }
}
</style>
