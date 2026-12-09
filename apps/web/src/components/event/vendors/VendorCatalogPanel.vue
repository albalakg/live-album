<template>
  <div>
    <section class="smart" aria-labelledby="smart-title">
      <h2 id="smart-title"><span v-html="ICONS.sparkle" />חיפוש חכם: ספרו במילים שלכם</h2>
      <p>כתבו מה אתם מחפשים והמערכת תתרגם את זה לסינון. הסינון עצמו והדירוג נעשים בקוד.</p>
      <form class="askrow" @submit.prevent="runAi(aiText)">
        <label class="sr" for="ai-q">חיפוש חכם</label>
        <input id="ai-q" v-model="aiText" class="inp" maxlength="300" placeholder="למשל: צלם רומנטי בשרון עד 7,000 ₪" />
        <button type="submit" class="btn btn-grad" :disabled="aiBusy || aiText.trim().length < 2">
          <span v-html="ICONS.search" />{{ aiBusy ? "מחפש…" : "חיפוש" }}
        </button>
      </form>
      <div class="ex">
        <button v-for="ex in examples" :key="ex" type="button" @click="runAi(ex)">{{ ex }}</button>
      </div>
      <div v-if="aiResult" class="parsed" role="status">
        <span>הבנו:</span>
        <span v-for="c in aiResult.summary" :key="c" class="pill">{{ c }}</span>
        <span v-if="!aiResult.summary.length">לא זיהינו סינון מסוים, אז מוצג כל הקטלוג.</span>
        <span class="tiny src">{{ aiResult.source === "ai" ? "פוענח עם AI" : "פוענח לפי מילות מפתח" }}</span>
      </div>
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
        <select id="flt-region" v-model="f.region" class="sel" @change="reload(true)">
          <option value="all">כל הארץ</option>
          <option v-for="r in regions" :key="r.key" :value="r.key">{{ r.name }}</option>
        </select>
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
        <select id="flt-style" v-model="f.style" class="sel" @change="reload(true)">
          <option value="">כל הסגנונות</option>
          <option v-for="s in styles" :key="s.key" :value="s.key">{{ s.name }}</option>
        </select>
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
        <h3>חיפוש לפי שם או עיר</h3>
        <label class="sr" for="flt-q">חיפוש לפי שם או עיר</label>
        <input id="flt-q" v-model="f.q" class="inp" placeholder="שם ספק או עיר" @input="debounced" />
        <button type="button" class="btn btn-line btn-block mt16" @click="clear"><span v-html="ICONS.reset" /> ניקוי סינון</button>
      </aside>

      <div>
        <div class="resbar">
          <div class="row wrap">
            <button type="button" class="btn btn-line btn-sm filter-toggle" :aria-expanded="filtersOpen" @click="filtersOpen = !filtersOpen">
              <span v-html="ICONS.filter" />סינון
            </button>
            <span class="b">{{ data && data.total === 1 ? "ספק אחד נמצא" : (data ? data.total : 0) + " ספקים נמצאו" }}</span>
            <span v-if="data && data.busy_count && !f.hide_busy && eventDate" class="small muted">
              · {{ data.busy_count }} מהם תפוסים ב-{{ hebDate(eventDate, false) }}
            </span>
          </div>
          <div class="row">
            <label class="small b" for="flt-sort">מיון:</label>
            <select id="flt-sort" v-model="f.sort" class="sel sel-sm" @change="reload(true)">
              <option value="match">התאמה לאירוע</option>
              <option value="rating">דירוג</option>
              <option value="price_asc">מחיר: מהנמוך</option>
              <option value="price_desc">מחיר: מהגבוה</option>
            </select>
          </div>
        </div>
        <div v-if="loading" class="loading" aria-busy="true">טוען ספקים…</div>
        <div v-else-if="data && !data.vendors.length" class="empty card">
          <span class="empty-ic" v-html="ICONS.search" />
          <p>לא נמצאו ספקים עם הסינון הזה.</p>
          <button type="button" class="btn btn-primary" @click="clear">ניקוי סינון</button>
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
import { defineComponent, reactive, ref, watch, type PropType } from "vue";
import VendorCard from "@/components/event/vendors/VendorCard.vue";
import { useStore } from "vuex";
import { vendorsApi, catalogParams } from "@/helpers/vendors/api";
import { catalogKey } from "@/helpers/cache/vendors";
import { ICONS, categoryIcon } from "@/helpers/vendors/icons";
import { hebDate, ils } from "@/helpers/vendors/format";
import type { AiSearchResponse, CatalogFilters, CatalogResponse, VendorCardData, VendorCategoryMeta } from "@/helpers/vendors/types";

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
  components: { VendorCard },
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
    const aiText = ref("");
    const aiBusy = ref(false);
    const aiResult = ref<AiSearchResponse | null>(null);
    const examples = ["צלם רומנטי בשרון עד 7,000 ₪", "DJ במרכז, דירוג מעל 4.6", "גן אירועים כפרי ל-200 אורחים"];
    let seq = 0;

    const store = useStore();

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

    let timer: number | undefined;
    function debounced() {
      window.clearTimeout(timer);
      timer = window.setTimeout(() => reload(true), 300);
    }

    function clear() {
      Object.assign(f, { ...DEFAULTS, tiers: [] });
      aiResult.value = null;
      aiText.value = "";
      reload(true);
    }

    function page(d: number) {
      f.page += d;
      reload();
    }

    async function runAi(text: string) {
      const t = text.trim();
      if (t.length < 2 || aiBusy.value) return;
      aiText.value = t;
      aiBusy.value = true;
      try {
        const res = await vendorsApi.aiSearch(props.eventId, t);
        aiResult.value = res;
        Object.assign(f, { ...DEFAULTS, tiers: [] });
        f.category = res.filters.category || "all";
        f.region = res.filters.region || "all";
        f.max_price = res.filters.max_price;
        f.style = res.filters.style || "";
        f.guests = res.filters.guests;
        f.min_rating = res.filters.min_rating || 0;
        await reload(true);
      } catch (e) {
        emit("error", e);
      } finally {
        aiBusy.value = false;
      }
    }

    /** Keep hearts in sync after a save/remove done elsewhere, without refetching. */
    function patchSaved(vendor: VendorCardData) {
      if (!data.value) return;
      const row = data.value.vendors.find((v) => v.id === vendor.id);
      if (row) row.mine = vendor.mine;
    }

    watch(
      () => props.presetCategory,
      (c) => {
        if (c && c !== f.category) set("category", c);
      }
    );

    reload(true);
    expose({ patchSaved, reload });

    return {
      ICONS, categoryIcon, hebDate, ils, f, data, loading, filtersOpen, aiText, aiBusy, aiResult, examples,
      reload, set, toggleTier, debounced, clear, page, runAi,
    };
  },
});
</script>
