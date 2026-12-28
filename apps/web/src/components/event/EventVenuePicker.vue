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
          @click="mode = 'map'"
        >
          חיפוש ומפה
        </button>
        <button
          type="button"
          role="tab"
          class="vp-tab"
          :class="{ 'is-active': mode === 'manual' }"
          :aria-selected="mode === 'manual'"
          @click="mode = 'manual'"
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
      <div class="vp-search-box">
        <label class="vp-sr-only" :for="searchId">חיפוש אולם או עיר</label>
        <input
          :id="searchId"
          v-model="query"
          type="text"
          class="vp-search-input"
          placeholder="חפשו אולם, גן אירועים או עיר (למשל: טראסק, יפו, שרון)..."
          autocomplete="off"
          @focus="dropdownOpen = true"
        />
        <button
          v-if="query"
          type="button"
          class="vp-clear-btn"
          aria-label="ניקוי חיפוש"
          @click="clearSearch"
        >
          ×
        </button>

        <ul
          v-if="dropdownOpen && filteredVenues.length"
          class="vp-dropdown"
          role="listbox"
          aria-label="תוצאות חיפוש מקום"
        >
          <li
            v-for="v in filteredVenues"
            :key="v.id"
            role="option"
            :aria-selected="selectedVenue?.id === v.id"
            class="vp-drop-item"
            :class="{ 'is-selected': selectedVenue?.id === v.id }"
            @mousedown.prevent="pickVenue(v)"
          >
            <strong>{{ v.name }}</strong>
            <span>{{ v.address }}</span>
            <em>{{ v.region }}</em>
          </li>
        </ul>
      </div>

      <div class="vp-quick-chips" aria-label="מקומות פופולריים">
        <button
          v-for="v in quickVenues"
          :key="v.id"
          type="button"
          class="vp-chip"
          :class="{ 'is-selected': selectedVenue?.id === v.id }"
          @click="pickVenue(v)"
        >
          {{ v.name }} · {{ v.city }}
        </button>
      </div>

      <div class="vp-map-canvas" role="region" aria-label="תצוגת מפה של המקום">
        <svg class="vp-map-bg" viewBox="0 0 400 220" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
          <rect width="400" height="220" fill="#ebe6dc" />
          <path d="M0,0 L125,0 Q118,55 108,110 Q96,165 82,220 L0,220 Z" fill="#cde0ee" />
          <path d="M125,0 Q118,55 108,110 Q96,165 82,220" fill="none" stroke="#9dbbd0" stroke-width="2" />
          <ellipse cx="220" cy="70" rx="46" ry="22" fill="#d9e5d1" />
          <ellipse cx="275" cy="150" rx="58" ry="26" fill="#d9e5d1" />
          <ellipse cx="165" cy="168" rx="34" ry="18" fill="#dce7d5" />
          <path d="M135,0 Q165,75 182,130 T210,220" fill="none" stroke="#f7f4ee" stroke-width="7" />
          <path d="M135,0 Q165,75 182,130 T210,220" fill="none" stroke="#d8c39e" stroke-width="2.5" />
          <path d="M110,104 Q210,106 320,126 L400,136" fill="none" stroke="#f7f4ee" stroke-width="6" />
          <path d="M110,104 Q210,106 320,126 L400,136" fill="none" stroke="#d8c39e" stroke-width="2" />
          <path d="M150,48 L360,36" fill="none" stroke="#f7f4ee" stroke-width="4" />
          <path d="M120,165 L350,184" fill="none" stroke="#f7f4ee" stroke-width="4" />
        </svg>

        <button
          v-for="v in mapPins"
          :key="v.id"
          type="button"
          class="vp-pin"
          :class="{ 'is-active': selectedVenue?.id === v.id }"
          :style="{ left: v.x + '%', top: v.y + '%' }"
          :title="v.name + ' — ' + v.city"
          @click="pickVenue(v)"
        >
          <span class="vp-pin-dot" aria-hidden="true"></span>
          <span class="vp-pin-label">{{ v.name }}</span>
        </button>

        <div class="vp-map-card">
          <div v-if="venueName || venueAddress" class="vp-map-card__body">
            <strong>{{ venueName || "מיקום שנבחר" }}</strong>
            <span>{{ venueAddress || "הוסיפו כתובת מדויקת" }}</span>
          </div>
          <div v-else class="vp-map-card__body">
            <strong>בחרו אולם מהרשימה או מהמפה</strong>
            <span>או עברו להקלדה ידנית לכל כתובת בארץ</span>
          </div>
          <span class="vp-map-note">תצוגת מפה מקומית · חיבור חי ל-Google Maps דורש מפתח API</span>
        </div>
      </div>
    </div>

    <div class="vp-manual-grid">
      <label class="vp-field">
        <span>שם המקום / האולם</span>
        <input
          :value="venueName"
          type="text"
          maxlength="255"
          class="vp-input"
          placeholder="למשל: טראסק, בית על הים, גן ורדים"
          @input="onManualName"
        />
      </label>
      <label class="vp-field">
        <span>כתובת מלאה</span>
        <input
          :value="venueAddress"
          type="text"
          maxlength="255"
          class="vp-input"
          placeholder="רחוב, מספר, עיר"
          @input="onManualAddress"
        />
      </label>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import {
  ISRAELI_VENUES,
  buildGoogleMapsSearchUrl,
  buildWazeSearchUrl,
  type VenueCatalogItem,
} from "@/helpers/eventTools";

let uid = 0;

export default defineComponent({
  name: "EventVenuePicker",

  props: {
    venueName: { type: String, default: "" },
    venueAddress: { type: String, default: "" },
  },

  emits: ["update:venueName", "update:venueAddress", "select-venue"],

  data() {
    uid += 1;
    return {
      searchId: "vp-search-" + uid,
      mode: "map" as "map" | "manual",
      query: "" as string,
      dropdownOpen: false as boolean,
    };
  },

  computed: {
    filteredVenues(): VenueCatalogItem[] {
      const q = this.query.trim().toLowerCase();
      if (!q) return ISRAELI_VENUES.slice(0, 6);
      return ISRAELI_VENUES.filter(
        (v) =>
          v.name.toLowerCase().includes(q) ||
          v.city.toLowerCase().includes(q) ||
          v.address.toLowerCase().includes(q) ||
          v.region.toLowerCase().includes(q)
      ).slice(0, 8);
    },
    quickVenues(): VenueCatalogItem[] {
      return ISRAELI_VENUES.slice(0, 5);
    },
    mapPins(): VenueCatalogItem[] {
      const list = this.filteredVenues.slice(0, 6);
      if (this.selectedVenue && !list.some((v) => v.id === this.selectedVenue?.id)) {
        list.push(this.selectedVenue);
      }
      return list;
    },
    selectedVenue(): VenueCatalogItem | null {
      const n = this.venueName.trim();
      if (!n) return null;
      return (
        ISRAELI_VENUES.find(
          (v) => v.name === n || (v.address === this.venueAddress.trim() && this.venueAddress.trim() !== "")
        ) || null
      );
    },
    googleMapsUrl(): string {
      return buildGoogleMapsSearchUrl(this.venueName, this.venueAddress);
    },
  },

  methods: {
    pickVenue(venue: VenueCatalogItem) {
      this.query = venue.name;
      this.dropdownOpen = false;
      this.$emit("update:venueName", venue.name);
      this.$emit("update:venueAddress", venue.address);
      this.$emit("select-venue", {
        name: venue.name,
        address: venue.address,
        wazeUrl: buildWazeSearchUrl(venue.name, venue.address),
      });
    },
    clearSearch() {
      this.query = "";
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

<style lang="scss" scoped>
.vp-wrap {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.vp-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}

.vp-mode-tabs {
  display: inline-flex;
  background: #f3eee6;
  padding: 4px;
  border-radius: 999px;
  gap: 4px;
}

.vp-tab {
  border: 0;
  background: transparent;
  color: #4a423b;
  font-weight: 700;
  font-size: 0.85rem;
  padding: 6px 14px;
  border-radius: 999px;
  cursor: pointer;
  transition: background 0.15s ease, color 0.15s ease;
}

.vp-tab:hover {
  color: #161310;
}

.vp-tab.is-active {
  background: #161310;
  color: #f7f1e8;
}

.vp-ext-link {
  font-size: 0.85rem;
  font-weight: 700;
  color: #6b4a16;
  text-decoration: underline;
  text-underline-offset: 3px;
}

.vp-ext-link:hover {
  color: #161310;
}

.vp-map-flow {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.vp-search-box {
  position: relative;
}

.vp-sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
}

.vp-search-input {
  width: 100%;
  border: 1px solid rgba(22, 19, 16, 0.2);
  border-radius: 14px;
  padding: 11px 14px;
  font-size: 0.96rem;
  color: #161310;
  background: #fff;
}

.vp-search-input:focus {
  outline: 2px solid #8a6424;
  outline-offset: 1px;
  border-color: #8a6424;
}

.vp-clear-btn {
  position: absolute;
  left: 10px;
  top: 50%;
  transform: translateY(-50%);
  width: 26px;
  height: 26px;
  border-radius: 50%;
  border: 0;
  background: #ebe4d9;
  color: #161310;
  font-size: 1.1rem;
  line-height: 1;
  cursor: pointer;
}

.vp-dropdown {
  position: absolute;
  top: calc(100% + 6px);
  inset-inline: 0;
  z-index: 20;
  list-style: none;
  margin: 0;
  padding: 6px;
  background: #fffcfa;
  border: 1px solid rgba(22, 19, 16, 0.16);
  border-radius: 16px;
  box-shadow: 0 14px 32px rgba(18, 16, 14, 0.14);
  max-height: 240px;
  overflow-y: auto;
}

.vp-drop-item {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 2px 10px;
  padding: 9px 12px;
  border-radius: 10px;
  cursor: pointer;
  color: #161310;
}

.vp-drop-item:hover {
  background: #f3eee6;
}

.vp-drop-item.is-selected {
  background: #161310;
  color: #f7f1e8;
}

.vp-drop-item strong {
  font-size: 0.94rem;
}

.vp-drop-item span {
  grid-column: 1 / -1;
  font-size: 0.82rem;
  color: #5b534b;
}

.vp-drop-item.is-selected span {
  color: #dfd4c4;
}

.vp-drop-item em {
  grid-column: 2;
  grid-row: 1;
  font-style: normal;
  font-size: 0.76rem;
  font-weight: 700;
  color: #6b4a16;
  background: #f1e4cc;
  padding: 2px 8px;
  border-radius: 999px;
}

.vp-drop-item.is-selected em {
  background: rgba(247, 241, 232, 0.18);
  color: #f7f1e8;
}

.vp-quick-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.vp-chip {
  border: 1px solid rgba(22, 19, 16, 0.16);
  background: #fffcfa;
  color: #161310;
  border-radius: 999px;
  padding: 5px 12px;
  font-size: 0.82rem;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.vp-chip:hover {
  background: #f3eee6;
}

.vp-chip.is-selected {
  background: #161310;
  border-color: #161310;
  color: #f7f1e8;
}

.vp-map-canvas {
  position: relative;
  border-radius: 18px;
  overflow: hidden;
  border: 1px solid rgba(22, 19, 16, 0.14);
  min-height: 220px;
  background: #ebe6dc;
}

.vp-map-bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  display: block;
}

.vp-pin {
  position: absolute;
  transform: translate(-50%, -100%);
  border: 0;
  background: transparent;
  padding: 0;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  cursor: pointer;
  z-index: 2;
}

.vp-pin-dot {
  width: 14px;
  height: 14px;
  border-radius: 50%;
  background: #161310;
  border: 2.5px solid #fff;
  box-shadow: 0 3px 8px rgba(18, 16, 14, 0.3);
  flex: none;
}

.vp-pin-label {
  background: #fffcfa;
  color: #161310;
  border: 1px solid rgba(22, 19, 16, 0.18);
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 0.76rem;
  font-weight: 800;
  white-space: nowrap;
  box-shadow: 0 4px 10px rgba(18, 16, 14, 0.14);
}

.vp-pin.is-active {
  z-index: 4;
}

.vp-pin.is-active .vp-pin-dot {
  width: 18px;
  height: 18px;
  background: #9a3036;
  box-shadow: 0 0 0 5px rgba(154, 48, 54, 0.24), 0 4px 12px rgba(18, 16, 14, 0.35);
}

.vp-pin.is-active .vp-pin-label {
  background: #161310;
  color: #f7f1e8;
  border-color: #161310;
}

.vp-map-card {
  position: relative;
  z-index: 5;
  margin: 140px 12px 12px;
  background: rgba(255, 252, 250, 0.96);
  border: 1px solid rgba(22, 19, 16, 0.14);
  border-radius: 14px;
  padding: 10px 14px;
  display: flex;
  flex-direction: column;
  gap: 4px;
  box-shadow: 0 6px 18px rgba(18, 16, 14, 0.1);
}

.vp-map-card__body {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.vp-map-card__body strong {
  font-size: 0.95rem;
  color: #161310;
}

.vp-map-card__body span {
  font-size: 0.84rem;
  color: #5b534b;
}

.vp-map-note {
  font-size: 0.74rem;
  color: #6b5e50;
  border-top: 1px dashed rgba(22, 19, 16, 0.14);
  padding-top: 5px;
  margin-top: 3px;
}

.vp-manual-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.vp-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.vp-field > span {
  font-weight: 700;
  font-size: 0.9rem;
  color: #161310;
}

.vp-input {
  width: 100%;
  border: 1px solid rgba(22, 19, 16, 0.2);
  border-radius: 14px;
  padding: 11px 14px;
  font-size: 0.95rem;
  color: #161310;
  background: #fff;
}

.vp-input:focus {
  outline: 2px solid #8a6424;
  outline-offset: 1px;
  border-color: #8a6424;
}

@media (max-width: 640px) {
  .vp-manual-grid {
    grid-template-columns: 1fr;
  }
}
</style>
