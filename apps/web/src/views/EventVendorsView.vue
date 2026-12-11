<template>
  <div class="vendors-ui">
    <template v-if="vendorId">
      <div v-if="detailLoading && !detail" class="loading" aria-busy="true">טוען ספק…</div>
      <div v-else-if="!detail" class="empty card">
        <p>{{ detailError || "הספק לא נמצא" }}</p>
        <router-link class="btn btn-primary" :to="{ name: 'eventVendors' }">חזרה לספקים</router-link>
      </div>
      <VendorProfilePanel
        v-else-if="eventId"
        :event-id="eventId"
        :detail="detail"
        :toggling="togglingId === detail.vendor.id"
        :back-tab="backTab"
        @inquire="openInquiry"
        @claim="claimOpen = true"
        @toggle-save="toggleSave"
        @error="onError"
      />
    </template>

    <template v-else>
      <header class="page-head">
        <div class="head-row">
          <div>
            <p class="kicker">ספקים</p>
            <h1>ספקים לאירוע</h1>
            <p class="lede">{{ ledeText }}</p>
          </div>
          <div class="head-actions">
            <span class="pill pill-mute"><span v-html="ICONS.heart" />{{ meta?.saved_count || 0 }} ספקים שמורים</span>
          </div>
        </div>
      </header>

      <VendorContextBar v-if="meta" :context="meta.context" :styles="meta.styles" @edit="prefsOpen = true" />

      <nav class="tabs main-tabs" role="tablist" aria-label="חלקי הספקים">
        <button
          v-for="t in TABS"
          :key="t.id"
          type="button"
          role="tab"
          :class="{ on: tab === t.id }"
          :aria-selected="tab === t.id"
          @click="setTab(t.id)"
        >
          <span v-html="t.icon" />{{ t.label }}
        </button>
      </nav>

      <div v-if="loading && !meta" class="loading" aria-busy="true">טוען…</div>

      <template v-else-if="eventId && meta">
        <template v-if="tab === 'recs'">
          <div v-if="!recs" class="loading" aria-busy="true">מחשב המלצות…</div>
          <VendorRecsPanel
            v-else
            :data="recs"
            :toggling-id="togglingId"
            @toggle-save="toggleSave"
            @browse="browse"
            @edit-prefs="prefsOpen = true"
          />
        </template>
        <VendorCatalogPanel
          v-else-if="tab === 'catalog'"
          ref="catalogRef"
          :event-id="eventId"
          :event-date="meta.context.date"
          :categories="meta.categories"
          :regions="meta.regions"
          :styles="meta.styles"
          :preset-category="presetCategory"
          :toggling-id="togglingId"
          @toggle-save="toggleSave"
          @error="onError"
        />
        <template v-else>
          <div v-if="!mine" class="loading" aria-busy="true">טוען…</div>
          <VendorMyList
            v-else
            :data="mine"
            :busy-id="mineBusyId"
            @status="setStatus"
            @remove="removeMine"
            @edit="openEdit"
            @link-budget="linkBudget"
            @browse="setTab('recs')"
          />
        </template>
      </template>
    </template>

    <VendorPrefsModal
      v-if="meta"
      :open="prefsOpen"
      :context="meta.context"
      :regions="meta.regions"
      :styles="meta.styles"
      :busy="prefsBusy"
      :error="prefsError"
      @close="prefsOpen = false"
      @save="savePrefs"
    />
    <VendorInquiryModal
      v-if="detail"
      :open="inquiryOpen"
      :vendor="detail.vendor"
      :context="detail.context"
      :packages="detail.vendor.packages"
      :preset-package-id="inquiryPackage"
      :busy="inquiryBusy"
      :error="inquiryError"
      :sent="inquirySent"
      @close="closeInquiry"
      @submit="sendInquiry"
    />
    <VendorClaimModal v-if="detail" :open="claimOpen" :vendor="detail.vendor" @close="claimOpen = false" />
    <VendorMineEditModal :open="!!editing" :item="editing" :busy="editBusy" :error="editError" @close="editing = null" @save="saveEdit" />
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, ref, watch } from "vue";
import { useStore } from "vuex";
import { useRoute, useRouter } from "vue-router";
import VendorContextBar from "@/components/event/vendors/VendorContextBar.vue";
import VendorRecsPanel from "@/components/event/vendors/VendorRecsPanel.vue";
import VendorCatalogPanel from "@/components/event/vendors/VendorCatalogPanel.vue";
import VendorMyList from "@/components/event/vendors/VendorMyList.vue";
import VendorProfilePanel from "@/components/event/vendors/VendorProfilePanel.vue";
import VendorPrefsModal from "@/components/event/vendors/VendorPrefsModal.vue";
import VendorInquiryModal from "@/components/event/vendors/VendorInquiryModal.vue";
import VendorClaimModal from "@/components/event/vendors/VendorClaimModal.vue";
import VendorMineEditModal from "@/components/event/vendors/VendorMineEditModal.vue";
import { vendorsApi } from "@/helpers/vendors/api";
import { useCachedResource } from "@/composables/useCachedResource";
import {
  invalidateBudgetFromVendors,
  invalidateVendors,
  patchVendors,
  refreshVendors,
  refreshVendorsIfCached,
  VENDORS_FRESH_MS,
  vendorsFetcher,
  vendorsKey,
} from "@/helpers/cache/vendors";
import { ICONS } from "@/helpers/vendors/icons";
import { STATUS_META } from "@/helpers/vendors/format";
import { notify } from "@/helpers/notify";
import type {
  InquiryResponse,
  MyVendorItem,
  MyVendorsResponse,
  RecommendationsResponse,
  VendorCardData,
  VendorDetailResponse,
  VendorEventStatus,
  VendorsMeta,
} from "@/helpers/vendors/types";

type Tab = "recs" | "catalog" | "mine";
const TABS: { id: Tab; label: string; icon: string }[] = [
  { id: "recs", label: "המלצות לאירוע", icon: ICONS.sparkle },
  { id: "catalog", label: "כל הספקים", icon: ICONS.search },
  { id: "mine", label: "הספקים שלי", icon: ICONS.heart },
];

function errMsg(e: unknown, fallback: string): string {
  const err = e as { response?: { data?: { message?: string } }; message?: string };
  return err?.response?.data?.message || fallback;
}

export default defineComponent({
  name: "EventVendorsView",
  components: {
    VendorContextBar,
    VendorRecsPanel,
    VendorCatalogPanel,
    VendorMyList,
    VendorProfilePanel,
    VendorPrefsModal,
    VendorInquiryModal,
    VendorClaimModal,
    VendorMineEditModal,
  },
  setup() {
    const store = useStore();
    const route = useRoute();
    const router = useRouter();
    const eventId = computed(() => store.getters["event/getEvent"]?.id as number | undefined);
    const vendorId = computed(() => (route.params.vendorId ? Number(route.params.vendorId) : null));

    const tab = ref<Tab>((["recs", "catalog", "mine"].includes(String(route.query.tab)) ? route.query.tab : "recs") as Tab);
    const presetCategory = ref(typeof route.query.category === "string" ? route.query.category : "all");
    const backTab = ref<Tab>("recs");

    // Everything below lives in the in-memory Vuex cache: a revisit shows the last data at once and refreshes quietly.
    // A resource is only active (fetched) while its tab / profile is the one on screen.
    const eid = () => eventId.value || 0;
    const metaRes = useCachedResource<VendorsMeta>({
      resource: "vendors.meta",
      key: () => (eventId.value ? vendorsKey("meta", eid()) : null),
      fetcher: () => vendorsFetcher("meta", eid())(),
      freshMs: VENDORS_FRESH_MS.meta,
    });
    const recsRes = useCachedResource<RecommendationsResponse>({
      resource: "vendors.recs",
      key: () => (eventId.value && !vendorId.value && tab.value === "recs" ? vendorsKey("recs", eid()) : null),
      fetcher: () => vendorsFetcher("recs", eid())(),
    });
    const mineRes = useCachedResource<MyVendorsResponse>({
      resource: "vendors.mine",
      key: () => (eventId.value && !vendorId.value && tab.value === "mine" ? vendorsKey("mine", eid()) : null),
      fetcher: () => vendorsFetcher("mine", eid())(),
    });
    const detailRes = useCachedResource<VendorDetailResponse>({
      resource: "vendors.detail",
      key: () => (eventId.value && vendorId.value ? vendorsKey("detail", eid(), String(vendorId.value)) : null),
      fetcher: () => vendorsFetcher("detail", eid(), vendorId.value || 0)(),
      freshMs: VENDORS_FRESH_MS.detail,
    });
    const loading = metaRes.isLoading;
    const meta = metaRes.data;
    const recs = recsRes.data;
    const mine = mineRes.data;
    const detail = detailRes.data;
    const detailLoading = detailRes.isLoading;
    /** The cache keeps the raw axios text; show the Hebrew fallback instead of "Request failed with status code 404". */
    const friendly = (msg: string | null, fallback: string) => (msg && !/status code|Network Error|timeout/i.test(msg) ? msg : fallback);
    const detailError = computed(() => (detailRes.error.value ? friendly(detailRes.error.value, "לא הצלחנו לטעון את הספק") : ""));
    const catalogRef = ref<{ patchSaved: (v: VendorCardData) => void; reload: (r?: boolean) => void } | null>(null);
    const togglingId = ref<number | null>(null);
    const mineBusyId = ref<number | null>(null);

    const prefsOpen = ref(false);
    const prefsBusy = ref(false);
    const prefsError = ref("");

    const claimOpen = ref(false);
    const inquiryOpen = ref(false);
    const inquiryPackage = ref<number | null>(null);
    const inquiryBusy = ref(false);
    const inquiryError = ref("");
    const inquirySent = ref<InquiryResponse | null>(null);

    const editing = ref<MyVendorItem | null>(null);
    const editBusy = ref(false);
    const editError = ref("");

    const ledeText = computed(() => {
      if (tab.value === "recs") return "ספקים שמתאימים לתאריך, למיקום, לתקציב ולסגנון של האירוע, ופנויים בתאריך.";
      if (tab.value === "catalog") return "כל הספקים בקטלוג, עם סינון וחיפוש חכם.";
      return "הספקים ששמרתם, הסטטוס מול כל אחד וכמה זה יוצא מהתקציב.";
    });

    function onError(e: unknown) {
      notify({ type: "error", text: errMsg(e, "משהו השתבש. נסו שוב.") });
    }

    watch(
      () => [metaRes.error.value, recsRes.error.value, mineRes.error.value],
      (now, before) => {
        const [m, r, n] = now;
        const [pm, pr, pn] = before;
        const fresh = (m && m !== pm ? m : null) || (r && r !== pr ? r : null) || (n && n !== pn ? n : null);
        if (fresh) notify({ type: "error", text: friendly(fresh, "משהו השתבש. נסו שוב.") });
      }
    );

    /** Forced quiet refetch of whatever the visible tab / profile shows (after a change). Throws on failure. */
    async function reloadVisible() {
      if (!eventId.value) return;
      if (vendorId.value) await refreshVendors("detail", eid(), vendorId.value);
      else if (tab.value === "recs") await refreshVendors("recs", eid());
      else if (tab.value === "mine") await refreshVendors("mine", eid());
    }
    async function loadMine() {
      if (eventId.value) await refreshVendors("mine", eid());
    }

    function setTab(t: Tab) {
      tab.value = t;
      backTab.value = t;
      router.replace({ query: { ...route.query, tab: t } }); // the resource of the new tab loads itself (cached → instant)
    }

    function browse(category: string) {
      presetCategory.value = category;
      setTab("catalog");
    }

    /** Patch every list that shows this vendor so hearts and statuses stay in sync. */
    function applyMine(vendor: number, value: VendorCardData["mine"]) {
      if (!eventId.value) return;
      patchVendors<RecommendationsResponse>("recs", eid(), (d) =>
        d.sections.forEach((s) => s.vendors.forEach((x) => x.id === vendor && (x.mine = value)))
      );
      patchVendors<VendorDetailResponse>("detail", eid(), (d) => {
        if (d.vendor.id === vendor) d.vendor.mine = value;
      }, vendor);
      catalogRef.value?.patchSaved({ id: vendor, mine: value } as VendorCardData);
      patchVendors<VendorsMeta>("meta", eid(), (d) => {
        d.saved_count = Math.max(0, d.saved_count + (value ? 1 : -1));
      });
      // Catalog pages for other filters and other vendors' profiles still hold the old heart: refetch them when next opened.
      invalidateVendors(eid(), [], { catalog: true, details: true });
    }

    async function toggleSave(v: VendorCardData) {
      if (!eventId.value || togglingId.value) return;
      togglingId.value = v.id;
      try {
        if (v.mine) {
          await vendorsApi.remove(eventId.value, v.mine.id);
          applyMine(v.id, null);
          notify({ type: "success", text: `${v.name} הוסר מהספקים שלכם` });
        } else {
          const row = await vendorsApi.save(eventId.value, v.id);
          applyMine(v.id, { id: row.id, status: row.status });
          notify({ type: "success", text: `${v.name} נשמר לאירוע` });
        }
        refreshVendorsIfCached("mine", eid()); // the saved list changed: refresh it quietly so it is right when opened
      } catch (e) {
        onError(e);
      } finally {
        togglingId.value = null;
      }
    }

    async function savePrefs(payload: Record<string, unknown>) {
      if (!eventId.value) return;
      prefsBusy.value = true;
      prefsError.value = "";
      try {
        const ctx = await vendorsApi.savePrefs(eventId.value, payload);
        patchVendors<VendorsMeta>("meta", eid(), (d) => {
          d.context = ctx;
        });
        prefsOpen.value = false;
        // Preferences change every match score: everything but the meta is out of date.
        invalidateVendors(eid(), ["recs", "mine"], { catalog: true, details: true });
        if (tab.value === "catalog" && !vendorId.value) catalogRef.value?.reload(true);
        await reloadVisible();
        notify({ type: "success", text: "הפרטים עודכנו וההמלצות חושבו מחדש" });
      } catch (e) {
        prefsError.value = errMsg(e, "לא הצלחנו לשמור");
      } finally {
        prefsBusy.value = false;
      }
    }

    function openInquiry(packageId: number | null) {
      inquiryPackage.value = packageId;
      inquirySent.value = null;
      inquiryError.value = "";
      inquiryOpen.value = true;
    }
    function closeInquiry() {
      inquiryOpen.value = false;
    }
    async function sendInquiry(payload: Record<string, unknown>) {
      if (!eventId.value || !detail.value) return;
      inquiryBusy.value = true;
      inquiryError.value = "";
      try {
        const res = await vendorsApi.inquire(eventId.value, detail.value.vendor.id, payload);
        inquirySent.value = res;
        const had = !!detail.value.vendor.mine;
        const vid = detail.value.vendor.id;
        patchVendors<VendorDetailResponse>("detail", eid(), (d) => {
          d.vendor.mine = { id: res.mine.id, status: res.mine.status };
        }, vid);
        if (!had) {
          patchVendors<VendorsMeta>("meta", eid(), (d) => {
            d.saved_count += 1;
          });
        }
        invalidateVendors(eid(), ["mine", "recs"], { catalog: true });
      } catch (e) {
        inquiryError.value = errMsg(e, "לא הצלחנו לשמור את הפנייה");
      } finally {
        inquiryBusy.value = false;
      }
    }

    function replaceMine(row: MyVendorItem) {
      patchVendors<MyVendorsResponse>("mine", eid(), (d) => {
        const i = d.items.findIndex((x) => x.id === row.id);
        if (i >= 0) d.items.splice(i, 1, row);
      });
    }

    async function setStatus(it: MyVendorItem, status: VendorEventStatus) {
      if (!eventId.value) return;
      mineBusyId.value = it.id;
      try {
        await vendorsApi.update(eventId.value, it.id, { status });
        await loadMine();
        notify({ type: "success", text: `הסטטוס עודכן ל«${STATUS_META[status].label}»` });
        invalidateVendors(eid(), ["recs"], { catalog: true, details: true });
        invalidateBudgetFromVendors(eid());
      } catch (e) {
        onError(e);
      } finally {
        mineBusyId.value = null;
      }
    }

    async function removeMine(it: MyVendorItem) {
      if (!eventId.value) return;
      if (!window.confirm(`להסיר את ${it.vendor?.name || "הספק"} מהספקים שלכם?`)) return;
      mineBusyId.value = it.id;
      try {
        await vendorsApi.remove(eventId.value, it.id);
        if (it.vendor) applyMine(it.vendor.id, null);
        await loadMine();
        invalidateVendors(eid(), ["recs"]);
        invalidateBudgetFromVendors(eid());
      } catch (e) {
        onError(e);
      } finally {
        mineBusyId.value = null;
      }
    }

    function openEdit(it: MyVendorItem) {
      editError.value = "";
      editing.value = it;
    }
    async function saveEdit(payload: Record<string, unknown>) {
      if (!eventId.value || !editing.value) return;
      editBusy.value = true;
      editError.value = "";
      try {
        const row = await vendorsApi.update(eventId.value, editing.value.id, payload);
        replaceMine(row);
        editing.value = null;
        await loadMine();
        invalidateBudgetFromVendors(eid());
      } catch (e) {
        editError.value = errMsg(e, "לא הצלחנו לשמור");
      } finally {
        editBusy.value = false;
      }
    }

    async function linkBudget(it: MyVendorItem) {
      if (!eventId.value) return;
      mineBusyId.value = it.id;
      try {
        const res = await vendorsApi.linkBudget(eventId.value, it.id);
        replaceMine(res.mine);
        invalidateBudgetFromVendors(eid()); // the budget page gets the new / updated expense next time it is opened
        notify({ type: "success", text: res.created ? "נוספה הוצאה במסך התקציב" : "ההוצאה בתקציב עודכנה" });
      } catch (e) {
        onError(e);
      } finally {
        mineBusyId.value = null;
      }
    }

    return {
      ICONS, TABS, eventId, vendorId, tab, presetCategory, backTab, loading, meta, recs, mine, detail,
      detailLoading, detailError, catalogRef, togglingId, mineBusyId, prefsOpen, prefsBusy, prefsError,
      claimOpen, inquiryOpen, inquiryPackage, inquiryBusy, inquiryError, inquirySent, editing, editBusy, editError,
      ledeText, onError, setTab, browse, toggleSave, savePrefs, openInquiry, closeInquiry, sendInquiry,
      setStatus, removeMine, openEdit, saveEdit, linkBudget,
    };
  },
});
</script>

<style lang="scss">
@import "@/styles/vendors.scss";
</style>
