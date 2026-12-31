<template>
  <div>
    <section class="smart text-search" aria-labelledby="smart-title">
      <h2 id="smart-title"><span aria-hidden="true" v-html="ICONS.search" />חיפוש ספקים</h2>
      <p>חפשו לפי שם, עיר, אזור, סוג ספק, סגנון, תיאור ועוד. אפשר לשלב עם הסינון.</p>
      <form class="askrow" role="search" @submit.prevent="submitSearch">
        <label class="sr" for="vendor-q">חיפוש ספקים</label>
        <div class="qwrap">
          <input
            id="vendor-q"
            v-model="searchText"
            class="inp"
            type="search"
            maxlength="100"
            autocomplete="off"
            placeholder="שם ספק, עיר, אזור, סוג ספק…"
            @input="onSearchInput"
          />
          <button v-if="searchText" type="button" class="q-clear" aria-label="ניקוי טקסט החיפוש" @click="clearSearchText">
            <span aria-hidden="true" v-html="ICONS.close" />
          </button>
        </div>
        <button type="submit" class="btn btn-grad">
          <span aria-hidden="true" v-html="ICONS.search" />חיפוש
        </button>
      </form>
    </section>

    <div class="mk">
      <aside class="filters card" :class="{ collapsed: !filtersOpen }" aria-label="סינון">
        <h3>סוג ספק</h3>
        <div class="chips">
          <button type="button" class="chip" :class="{ on: f.category === 'all' }" :aria-pressed="f.category === 'all'" @click="set('category', 'all')">
            הכל
          </button>
          <button
            v-for="c in categories"
            :key="c.key"
            type="button"
            class="chip"
            :class="{ on: f.category === c.key }"
            :aria-pressed="f.category === c.key"
            @click="set('category', c.key)"
          >
            <span v-html="categoryIcon(c.key)" />{{ c.name }}
          </button>
        </div>
        <h3>אזור</h3>
        <label class="sr" for="flt-region">אזור</label>
        <DsSelect id="flt-region" v-model="f.region" class="sel" @change="reload(true)">
          <option value="all">כל הארץ</option>
          <option v-for="r in regions" :key="r.key" :value="r.key">{{ r.name }}</option>
        </DsSelect>
        <h3>טווח מחיר</h3>
        <div class="chips">
          <button
            v-for="t in [1, 2, 3]"
            :key="t"
            type="button"
            class="chip"
            :class="{ on: f.tiers.includes(t) }"
            :aria-pressed="f.tiers.includes(t)"
            @click="toggleTier(t)"
          >
            {{ "₪".repeat(t) }} {{ ["חסכוני", "בינוני", "פרימיום"][t - 1] }}
          </button>
        </div>
        <p class="tiny muted mt6">הרמה מחושבת ביחס לקטגוריה: שליש זול, שליש בינוני, שליש יקר.</p>
        <div v-if="f.max_price" class="row between mt6">
          <span class="small">עד {{ ils(f.max_price) }}</span>
          <button type="button" class="link-btn small" @click="set('max_price', null)">ביטול</button>
        </div>
        <h3>דירוג מינימלי</h3>
        <div class="chips">
          <button
            v-for="r in [0, 4, 4.5, 4.8]"
            :key="r"
            type="button"
            class="chip"
            :class="{ on: f.min_rating === r }"
            :aria-pressed="f.min_rating === r"
            @click="set('min_rating', r)"
          >
            {{ r ? r + "+" : "הכל" }}
          </button>
        </div>
        <h3>סגנון</h3>
        <label class="sr" for="flt-style">סגנון</label>
        <DsSelect id="flt-style" v-model="f.style" class="sel" @change="reload(true)">
          <option value="">כל הסגנונות</option>
          <option v-for="s in styles" :key="s.key" :value="s.key">{{ s.name }}</option>
        </DsSelect>
        <template v-if="eventDate">
          <h3>זמינות</h3>
          <div class="row between">
            <span class="small">להסתיר תפוסים ב-{{ hebDate(eventDate, false) }}</span>
            <button
              type="button"
              class="tgl"
              :class="{ on: f.hide_busy }"
              role="switch"
              :aria-checked="f.hide_busy"
              aria-label="להסתיר ספקים שתפוסים בתאריך האירוע"
              @click="set('hide_busy', !f.hide_busy)"
            />
          </div>
        </template>
        <h3>חיפוש חופשי</h3>
        <label class="sr" for="flt-q">חיפוש חופשי</label>
        <input id="flt-q" v-model="searchText" class="inp" placeholder="שם ספק, עיר, אזור…" @input="onSearchInput" />
        <button type="button" class="btn btn-line btn-block mt16" @click="clear"><span v-html="ICONS.reset" /> ניקוי סינון</button>
      </aside>

      <div>
        <div class="resbar">
          <div class="row wrap">
            <button type="button" class="btn btn-line btn-sm filter-toggle" :aria-expanded="filtersOpen" @click="filtersOpen = !filtersOpen">
              <span v-html="ICONS.filter" />סינון
            </button>
            <span class="b">{{ data && data.total === 1 ? "ספק אחד נמצא" : (data ? data.total : 0) + " ספקים נמצאו" }}</span>
            <template v-if="anyActive">
              <span class="pill pill-mute active-count">{{ activeCount === 1 ? "סינון אחד פעיל" : activeCount + " סינונים פעילים" }}</span>
              <button
                type="button"
                class="btn btn-line btn-sm clear-all"
                aria-label="נקה סינון: ניקוי החיפוש וכל הסינונים וחזרה לכל הספקים"
                @click="clear"
              >
                <span aria-hidden="true" v-html="ICONS.reset" />נקה סינון
              </button>
            </template>
            <span v-if="data && data.busy_count && !f.hide_busy && eventDate" class="small muted">
              · {{ data.busy_count }} מהם תפוסים ב-{{ hebDate(eventDate, false) }}
            </span>
          </div>
          <div class="row">
            <label class="small b" for="flt-sort">מיון:</label>
            <DsSelect id="flt-sort" v-model="f.sort" class="sel sel-sm" @change="reload(true)">
              <option value="match">התאמה לאירוע</option>
              <option value="rating">דירוג</option>
              <option value="price_asc">מחיר: מהנמוך</option>
              <option value="price_desc">מחיר: מהגבוה</option>
            </DsSelect>
          </div>
        </div>
        <div v-if="loading" class="loading" aria-busy="true">טוען ספקים…</div>
        <div v-else-if="data && !data.vendors.length" class="empty card">
          <span class="empty-ic" v-html="ICONS.search" />
          <p v-if="f.q">לא נמצאו ספקים שמתאימים לחיפוש "{{ f.q }}"{{ activeCount > 1 ? " עם הסינון הזה" : "" }}.</p>
          <p v-else>לא נמצאו ספקים עם הסינון הזה.</p>
          <button type="button" class="btn btn-primary" @click="clear"><span aria-hidden="true" v-html="ICONS.reset" />נקה סינון</button>
        </div>
        <template v-else-if="data">
          <div class="vgrid">
            <VendorCard
              v-for="v in data.vendors"
              :key="v.id"
              :vendor="v"
              :event-date="eventDate"
              :busy-toggle="togglingId === v.id"
              @toggle-save="$emit('toggle-save', $event)"
            />
          </div>
          <div v-if="data.last_page > 1" class="pager">
            <button type="button" class="btn btn-line btn-sm" :disabled="f.page <= 1" @click="page(-1)">הקודם</button>
            <span class="small">עמוד {{ data.page }} מתוך {{ data.last_page }}</span>
            <button type="button" class="btn btn-line btn-sm" :disabled="f.page >= data.last_page" @click="page(1)">הבא</button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, onBeforeUnmount, reactive, ref, watch, type PropType } from "vue";
import { useRoute, useRouter } from "vue-router";
import VendorCard from "@/components/event/vendors/VendorCard.vue";
import { useStore } from "vuex";
import { vendorsApi, catalogParams } from "@/helpers/vendors/api";
import { catalogKey } from "@/helpers/cache/vendors";
import { ICONS, categoryIcon } from "@/helpers/vendors/icons";
import { hebDate, ils } from "@/helpers/vendors/format";
import type { CatalogFilters, CatalogResponse, VendorCardData, VendorCategoryMeta } from "@/helpers/vendors/types";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

const DEFAULTS: CatalogFilters = {
  category: "all",
  region: "all",
  q: "",
  min_rating: 0,
  max_price: null,
  tiers: [],
  style: "",
  guests: null,
  hide_busy: false,
  sort: "match",
  page: 1,
};

export default defineComponent({
  name: "VendorCatalogPanel",
  components: { DsSelect, VendorCard },
  props: {
    eventId: { type: Number, required: true },
    eventDate: { type: String as PropType<string | null>, default: null },
    categories: { type: Array as PropType<VendorCategoryMeta[]>, default: () => [] },
    regions: { type: Array as PropType<{ key: string; name: string }[]>, default: () => [] },
    styles: { type: Array as PropType<{ key: string; name: string }[]>, default: () => [] },
    presetCategory: { type: String, default: "all" },
    togglingId: { type: Number as PropType<number | null>, default: null },
    savedVersion: { type: Number, default: 0 },
  },
  emits: ["toggle-save", "error"],
  setup(props, { emit, expose }) {
    const f = reactive<CatalogFilters>({ ...DEFAULTS, tiers: [], category: props.presetCategory || "all" });
    const data = ref<CatalogResponse | null>(null);
    const loading = ref(false);
    const filtersOpen = ref(false);
    const route = useRoute();
    const router = useRouter();
    /** Text in the search boxes (top box and sidebar box share it); f.q is the applied value sent to the API. */
    const initialQ = typeof route.query.q === "string" ? route.query.q.trim().slice(0, 100) : "";
    const searchText = ref(initialQ);
    let seq = 0;
    let timer: number | undefined;

    const store = useStore();
    if (initialQ) f.q = initialQ;

    const activeCount = computed(() => {
      let n = 0;
      if (f.q.trim()) n++;
      if (f.category !== "all") n++;
      if (f.region !== "all") n++;
      if (f.min_rating) n++;
      if (f.max_price) n++;
      n += f.tiers.length;
      if (f.style) n++;
      if (f.guests) n++;
      if (f.hide_busy) n++;
      return n;
    });
    const anyActive = computed(() => activeCount.value > 0);

    /** Keep q (and a ?category= preset) in the URL so a refresh shows the same list; drop them when cleared. */
    function syncUrl(dropCategory = false) {
      const query = { ...route.query };
      const q = f.q.trim();
      if (q) query.q = q;
      else delete query.q;
      if (dropCategory || f.category === "all") delete query.category;
      const same = String(query.q ?? "") === String(route.query.q ?? "") && String(query.category ?? "") === String(route.query.category ?? "");
      if (!same) router.replace({ query }).catch(() => undefined);
    }

    function applySearch() {
      window.clearTimeout(timer);
      const q = searchText.value.trim().slice(0, 100);
      if (q === f.q) return;
      f.q = q;
      syncUrl();
      reload(true);
    }
    function onSearchInput() {
      window.clearTimeout(timer);
      timer = window.setTimeout(applySearch, 300);
    }
    function submitSearch() {
      applySearch();
    }
    /** The × inside the search box: clears only the text, keeps the sidebar filters. */
    function clearSearchText() {
      searchText.value = "";
      applySearch();
      document.getElementById("vendor-q")?.focus();
    }

    async function reload(resetPage = false) {
      if (resetPage) f.page = 1;
      const my = ++seq;
      // In-memory cache per filter combination: a result seen before shows at once and is refreshed quietly.
      const snapshot: CatalogFilters = { ...f, tiers: [...f.tiers] };
      const key = catalogKey(props.eventId, JSON.stringify(catalogParams(snapshot)));
      const cached = store.state.cache.entries[key];
      if (cached && cached.hasData) data.value = cached.data as CatalogResponse;
      loading.value = !data.value;
      try {
        const res = await store.dispatch("cache/fetch", { key, fetcher: () => vendorsApi.catalog(props.eventId, snapshot) });
        if (my === seq) data.value = res;
      } catch (e) {
        emit("error", e);
      } finally {
        if (my === seq) loading.value = false;
      }
    }

    function set<K extends keyof CatalogFilters>(key: K, value: CatalogFilters[K]) {
      f[key] = value;
      reload(true);
    }

    function toggleTier(t: number) {
      const i = f.tiers.indexOf(t);
      if (i >= 0) f.tiers.splice(i, 1);
      else f.tiers.push(t);
      reload(true);
    }

    /** "נקה סינון": back to the default list — search text, every sidebar filter and the URL params. */
    function clear() {
      window.clearTimeout(timer);
      Object.assign(f, { ...DEFAULTS, tiers: [] });
      searchText.value = "";
      syncUrl(true);
      reload(true);
    }

    function page(d: number) {
      f.page += d;
      reload();
    }

    /** Keep hearts in sync after a save/remove done elsewhere, without refetching. */
    function patchSaved(vendor: VendorCardData) {
      if (!data.value) return;
      const row = data.value.vendors.find((v) => v.id === vendor.id);
      if (row) row.mine = vendor.mine;
    }

    // Category chosen in the sidebar: keep the URL in step so refresh and clear behave.
    watch(
      () => f.category,
      () => syncUrl()
    );
    // Browser back/forward or an external URL change of ?q.
    watch(
      () => route.query.q,
      (v) => {
        const q = typeof v === "string" ? v.trim().slice(0, 100) : "";
        if (q !== f.q) {
          searchText.value = q;
          f.q = q;
          reload(true);
        }
      }
    );
    onBeforeUnmount(() => window.clearTimeout(timer));

    watch(
      () => props.presetCategory,
      (c) => {
        if (c && c !== f.category) set("category", c);
      }
    );

    reload(true);
    expose({ patchSaved, reload });

    return {
      ICONS, categoryIcon, hebDate, ils, f, data, loading, filtersOpen,
      reload, set, toggleTier, clear, page, searchText, onSearchInput, submitSearch, clearSearchText, activeCount, anyActive,
    };
  },
});
</script>
