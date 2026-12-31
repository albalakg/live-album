<template>
  <div class="vendors-ui">
    <!-- Auto-link undo banner -->
    <div v-if="autoLinkBanner" class="card v-sync-banner" role="status" data-testid="vendors-autolink-banner">
      <span>
        קושרו אוטומטית {{ autoLinkBanner.taskIds.length }} משימות קיימות לספק <b>{{ autoLinkBanner.vendorName }}</b>.
      </span>
      <div class="row gap6">
        <button type="button" class="btn btn-line btn-sm" data-testid="vendors-autolink-undo" @click="undoAutoLink">ביטול קישור</button>
        <button type="button" class="btn btn-ghost btn-sm" @click="autoLinkBanner = null">×</button>
      </div>
    </div>

    <!-- Catalog vendor profile -->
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
        :tasks-refresh-key="tasksRefreshKey"
        @inquire="openInquiry"
        @claim="claimOpen = true"
        @toggle-save="toggleSave"
        @open-suggestions="openSuggestionsForId"
        @tasks-changed="onVendorTasksChanged"
        @error="onError"
      />
    </template>

    <!-- Private / event-vendor detail view (?mineId=...) -->
    <template v-else-if="selectedMineItem && eventId">
      <div class="v-mine-detail" data-testid="private-vendor-detail">
        <button type="button" class="btn btn-ghost btn-sm" @click="closeMineDetail">→ חזרה לספקים שלי</button>
        <div class="card v-mine-head">
          <div class="v-mine-title">
            <span class="sic" :style="{ backgroundColor: selectedMineItem.vendor?.category?.color || '#3d2f2a' }" />
            <div>
              <div class="row wrap gap6">
                <h1>{{ selectedMineItem.vendor?.name || selectedMineItem.name || "ספק פרטי" }}</h1>
                <span :class="['pill', STATUS_META[selectedMineItem.status].pill]">{{ STATUS_META[selectedMineItem.status].label }}</span>
                <span v-if="selectedMineItem.is_private" class="pill pill-mute">ספק פרטי</span>
              </div>
              <p class="small muted">
                {{ selectedMineItem.vendor?.category?.name || "ספק" }}
                <template v-if="selectedMineItem.vendor?.city"> · {{ selectedMineItem.vendor.city }}</template>
                <template v-if="selectedMineItem.vendor?.phone"> · <a :href="'tel:' + selectedMineItem.vendor.phone" dir="ltr">{{ selectedMineItem.vendor.phone }}</a></template>
              </p>
              <p v-if="selectedMineItem.agreed_price || selectedMineItem.est_price" class="small">
                <template v-if="selectedMineItem.agreed_price">מחיר שסוכם: <b>₪{{ selectedMineItem.agreed_price.toLocaleString("he-IL") }}</b></template>
                <template v-else-if="selectedMineItem.est_price">הערכת מחיר: <b>₪{{ selectedMineItem.est_price.toLocaleString("he-IL") }}</b></template>
              </p>
              <p v-if="selectedMineItem.notes" class="small">{{ selectedMineItem.notes }}</p>
            </div>
          </div>
          <div class="row wrap gap6">
            <DsSelect
              class="sel sel-sm"
              :value="selectedMineItem.status"
              :disabled="mineBusyId === selectedMineItem.id"
              aria-label="סטטוס ספק"
              @change="setStatus(selectedMineItem, ($event.target as HTMLSelectElement).value as VendorEventStatus)"
            >
              <option v-for="s in STATUS_ORDER" :key="s" :value="s">{{ STATUS_META[s].label }}</option>
            </DsSelect>
            <button type="button" class="btn btn-line btn-sm" @click="openEdit(selectedMineItem)">עריכה</button>
            <button
              v-if="mine?.budget?.has_budget_feature"
              type="button"
              class="btn btn-line btn-sm"
              @click="linkBudget(selectedMineItem)"
            >
              {{ selectedMineItem.budget_expense_id ? "עדכון בתקציב" : "הוספה לתקציב" }}
            </button>
            <button type="button" class="btn btn-ghost btn-sm" @click="removeMine(selectedMineItem)">הסרה</button>
          </div>
        </div>

        <VendorTasksSection
          :event-id="eventId"
          :event-vendor-id="selectedMineItem.id"
          :vendor-name="selectedMineItem.vendor?.name || selectedMineItem.name || ''"
          :refresh-key="tasksRefreshKey"
          @open-suggestions="openSuggestionsForId"
          @changed="onVendorTasksChanged"
        />
      </div>
    </template>

    <!-- Main vendors tabs -->
    <template v-else>
      <header class="page-head">
        <div class="head-row">
          <div>
            <p class="kicker">ספקים</p>
            <h1>ספקים לאירוע</h1>
            <p class="lede">{{ ledeText }}</p>
          </div>
          <div class="head-actions row wrap gap6">
            <button type="button" class="btn btn-primary btn-sm" @click="openCustomVendorModal">+ ספק פרטי</button>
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
          :data-testid="'vendors-tab-' + t.id"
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
            @add-custom="openCustomVendorModal"
            @open-mine="openMineItem"
            @quick-link="quickLinkTask"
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
    <VendorMineEditModal
      :open="!!editing"
      :item="editing"
      :busy="editBusy"
      :error="editError"
      @close="editing = null"
      @save="saveEdit"
    />
    <VendorCustomModal
      :open="customModalOpen"
      :saving="customVendorSaving"
      @close="customModalOpen = false"
      @save="saveCustomVendor"
    />
    <VendorSuggestionsModal
      :open="suggestionsOpen"
      :loading="suggestionsLoading"
      :busy="suggestionsBusy"
      :data="suggestionsData"
      @close="suggestionsOpen = false"
      @apply="applySuggestions"
    />
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useStore } from "vuex";
import VendorContextBar from "@/components/event/vendors/VendorContextBar.vue";
import VendorRecsPanel from "@/components/event/vendors/VendorRecsPanel.vue";
import VendorCatalogPanel from "@/components/event/vendors/VendorCatalogPanel.vue";
import VendorMyList from "@/components/event/vendors/VendorMyList.vue";
import VendorProfilePanel from "@/components/event/vendors/VendorProfilePanel.vue";
import VendorPrefsModal from "@/components/event/vendors/VendorPrefsModal.vue";
import VendorInquiryModal from "@/components/event/vendors/VendorInquiryModal.vue";
import VendorClaimModal from "@/components/event/vendors/VendorClaimModal.vue";
import VendorMineEditModal from "@/components/event/vendors/VendorMineEditModal.vue";
import VendorCustomModal from "@/components/event/vendors/VendorCustomModal.vue";
import VendorSuggestionsModal from "@/components/event/vendors/VendorSuggestionsModal.vue";
import VendorTasksSection from "@/components/event/vendors/VendorTasksSection.vue";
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
import { STATUS_META, STATUS_ORDER } from "@/helpers/vendors/format";
import { notify } from "@/helpers/notify";
import DsSelect from "@snapshare/design/components/DsSelect.vue";
import type {
  CreateCustomVendorPayload,
  InquiryResponse,
  MyVendorItem,
  MyVendorsResponse,
  RecommendationsResponse,
  VendorCardData,
  VendorDetailResponse,
  VendorEventStatus,
  VendorTaskSuggestionsResponse,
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
  components: { DsSelect,
    VendorContextBar,
    VendorRecsPanel,
    VendorCatalogPanel,
    VendorMyList,
    VendorProfilePanel,
    VendorPrefsModal,
    VendorInquiryModal,
    VendorClaimModal,
    VendorMineEditModal,
    VendorCustomModal,
    VendorSuggestionsModal,
    VendorTasksSection,
  },
  setup() {
    const store = useStore();
    const route = useRoute();
    const router = useRouter();
    const eventId = computed(() => store.getters["event/getEvent"]?.id as number | undefined);
    const vendorId = computed(() => (route.params.vendorId ? Number(route.params.vendorId) : null));
    const mineIdQuery = computed(() => (route.query.mineId ? Number(route.query.mineId) : null));

    const tab = ref<Tab>((["recs", "catalog", "mine"].includes(String(route.query.tab)) ? route.query.tab : "recs") as Tab);
    const presetCategory = ref(typeof route.query.category === "string" ? route.query.category : "all");
    const backTab = ref<Tab>("recs");

    const eid = () => eventId.value || 0;
    const metaRes = useCachedResource<VendorsMeta>({
      resource: "vendors.meta",
      key: () => (eventId.value ? vendorsKey("meta", eid()) : null),
      fetcher: () => vendorsFetcher("meta", eid())(),
      freshMs: VENDORS_FRESH_MS.meta,
    });
    const recsRes = useCachedResource<RecommendationsResponse>({
      resource: "vendors.recs",
      key: () => (eventId.value && !vendorId.value && tab.value === "recs" && !mineIdQuery.value ? vendorsKey("recs", eid()) : null),
      fetcher: () => vendorsFetcher("recs", eid())(),
    });
    const mineRes = useCachedResource<MyVendorsResponse>({
      resource: "vendors.mine",
      key: () => (eventId.value && !vendorId.value && (tab.value === "mine" || !!mineIdQuery.value) ? vendorsKey("mine", eid()) : null),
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
    const friendly = (msg: string | null, fallback: string) => (msg && !/status code|Network Error|timeout/i.test(msg) ? msg : fallback);
    const detailError = computed(() => (detailRes.error.value ? friendly(detailRes.error.value, "לא הצלחנו לטעון את הספק") : ""));
    const catalogRef = ref<{ patchSaved: (v: VendorCardData) => void; reload: (r?: boolean) => void } | null>(null);
    const togglingId = ref<number | null>(null);
    const mineBusyId = ref<number | null>(null);
    const tasksRefreshKey = ref(0);

    const selectedMineItem = computed(() => {
      if (!mineIdQuery.value || !mine.value) return null;
      return mine.value.items.find((x) => x.id === mineIdQuery.value) || null;
    });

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

    const customModalOpen = ref(false);
    const customVendorSaving = ref(false);
    const autoLinkBanner = ref<{ vendorId: number; vendorName: string; taskIds: number[] } | null>(null);

    const suggestionsOpen = ref(false);
    const suggestionsLoading = ref(false);
    const suggestionsBusy = ref(false);
    const suggestionsVendorId = ref<number | null>(null);
    const suggestionsData = ref<VendorTaskSuggestionsResponse | null>(null);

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
      const q: Record<string, unknown> = { ...route.query, tab: t };
      delete q.mineId;
      router.replace({ query: q as Record<string, string> });
    }

    function browse(category: string) {
      presetCategory.value = category;
      setTab("catalog");
    }

    function openMineItem(it: MyVendorItem) {
      if (!eventId.value) return;
      if (it.vendor && !it.is_private) {
        router.push({ name: "eventVendor", params: { vendorId: it.vendor.id } });
      } else {
        router.push({ query: { ...route.query, tab: "mine", mineId: String(it.id) } });
      }
    }

    function closeMineDetail() {
      const q: Record<string, unknown> = { ...route.query, tab: "mine" };
      delete q.mineId;
      tab.value = "mine";
      router.replace({ query: q as Record<string, string> });
    }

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
      invalidateVendors(eid(), [], { catalog: true, details: true });
    }

    async function toggleSave(v: VendorCardData) {
      if (!eventId.value || togglingId.value) return;
      togglingId.value = v.id;
      try {
        if (v.mine) {
          await vendorsApi.remove(eventId.value, v.mine.id);
          applyMine(v.id, null);
          notify({ type: "success", text: v.name + " הוסר מהספקים שלכם (המשימות נשמרו)" });
        } else {
          const row = await vendorsApi.save(eventId.value, v.id);
          applyMine(v.id, { id: row.id, status: row.status });
          notify({ type: "success", text: v.name + " נשמר לאירוע" });
          if (row.auto_linked && row.auto_linked.count > 0) {
            autoLinkBanner.value = {
              vendorId: row.id,
              vendorName: v.name,
              taskIds: row.auto_linked.task_ids,
            };
          }
        }
        refreshVendorsIfCached("mine", eid());
      } catch (e) {
        onError(e);
      } finally {
        togglingId.value = null;
      }
    }

    function openCustomVendorModal() {
      customModalOpen.value = true;
    }

    async function saveCustomVendor(payload: CreateCustomVendorPayload) {
      if (!eventId.value) return;
      customVendorSaving.value = true;
      try {
        const created = await vendorsApi.createCustom(eventId.value, payload);
        customModalOpen.value = false;
        patchVendors<VendorsMeta>("meta", eid(), (d) => {
          d.saved_count += 1;
        });
        tab.value = "mine";
        await loadMine();
        if (created.auto_linked && created.auto_linked.count > 0) {
          autoLinkBanner.value = {
            vendorId: created.id,
            vendorName: created.vendor?.name || created.name || payload.name,
            taskIds: created.auto_linked.task_ids,
          };
        }
        notify({ type: "success", text: "הספק הפרטי נוסף לאירוע" });
      } catch (e) {
        onError(e);
      } finally {
        customVendorSaving.value = false;
      }
    }

    async function undoAutoLink() {
      if (!eventId.value || !autoLinkBanner.value) return;
      const { vendorId: evId, taskIds } = autoLinkBanner.value;
      try {
        await vendorsApi.linkTasks(eventId.value, evId, { unlink_task_ids: taskIds });
        autoLinkBanner.value = null;
        await loadMine();
        tasksRefreshKey.value++;
        notify({ type: "success", text: "הקישור האוטומטי בוטל" });
      } catch (e) {
        onError(e);
      }
    }

    async function openSuggestionsForId(evVendorId: number) {
      if (!eventId.value) return;
      suggestionsVendorId.value = evVendorId;
      suggestionsOpen.value = true;
      suggestionsLoading.value = true;
      suggestionsData.value = null;
      try {
        suggestionsData.value = await vendorsApi.taskSuggestions(eventId.value, evVendorId);
      } catch (e) {
        suggestionsOpen.value = false;
        onError(e);
      } finally {
        suggestionsLoading.value = false;
      }
    }

    async function applySuggestions(payload: {
      create_keys?: string[];
      link_task_ids?: number[];
      detach_task_ids?: number[];
    }) {
      if (!eventId.value || !suggestionsVendorId.value) return;
      suggestionsBusy.value = true;
      try {
        await vendorsApi.applyTaskSuggestions(eventId.value, suggestionsVendorId.value, payload);
        suggestionsOpen.value = false;
        tasksRefreshKey.value++;
        refreshVendorsIfCached("mine", eid());
        notify({ type: "success", text: "המשימות עודכנו עבור הספק" });
      } catch (e) {
        onError(e);
      } finally {
        suggestionsBusy.value = false;
      }
    }

    async function quickLinkTask(payload: { taskId: number; eventVendorId: number }) {
      if (!eventId.value) return;
      try {
        await vendorsApi.linkTasks(eventId.value, payload.eventVendorId, { task_ids: [payload.taskId] });
        await loadMine();
        notify({ type: "success", text: "המשימה קושרה לספק" });
      } catch (e) {
        onError(e);
      }
    }

    function onVendorTasksChanged() {
      refreshVendorsIfCached("mine", eid());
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
        notify({ type: "success", text: "הסטטוס עודכן ל«" + STATUS_META[status].label + "»" });
        invalidateVendors(eid(), ["recs"], { catalog: true, details: true });
        invalidateBudgetFromVendors(eid());
        // Offer status-based task suggestions
        await openSuggestionsForId(it.id);
      } catch (e) {
        onError(e);
      } finally {
        mineBusyId.value = null;
      }
    }

    async function removeMine(it: MyVendorItem) {
      if (!eventId.value) return;
      const vName = it.vendor?.name || it.name || "הספק";
      const linked = it.task_counts?.total || 0;
      const confirmMsg = linked
        ? "להסיר את " + vName + " מהספקים שלכם? " + linked + " המשימות והתשלומים המקושרים יישמרו עם שם הספק."
        : "להסיר את " + vName + " מהספקים שלכם?";
      if (!window.confirm(confirmMsg)) return;
      mineBusyId.value = it.id;
      try {
        await vendorsApi.remove(eventId.value, it.id);
        if (it.vendor?.id && !it.is_private) applyMine(it.vendor.id, null);
        else {
          patchVendors<VendorsMeta>("meta", eid(), (d) => {
            d.saved_count = Math.max(0, d.saved_count - 1);
          });
        }
        if (mineIdQuery.value === it.id) closeMineDetail();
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
        if (row.auto_linked && row.auto_linked.count > 0) {
          autoLinkBanner.value = {
            vendorId: row.id,
            vendorName: row.vendor?.name || row.name || "הספק",
            taskIds: row.auto_linked.task_ids,
          };
        }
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
        invalidateBudgetFromVendors(eid());
        tasksRefreshKey.value++;
        notify({ type: "success", text: res.created ? "נוספה הוצאה במסך התקציב" : "ההוצאה בתקציב עודכנה" });
      } catch (e) {
        onError(e);
      } finally {
        mineBusyId.value = null;
      }
    }

    return {
      ICONS, TABS, STATUS_META, STATUS_ORDER,
      eventId, vendorId, selectedMineItem, tab, presetCategory, backTab, loading, meta, recs, mine, detail,
      detailLoading, detailError, catalogRef, togglingId, mineBusyId, tasksRefreshKey,
      prefsOpen, prefsBusy, prefsError, claimOpen, inquiryOpen, inquiryPackage, inquiryBusy, inquiryError, inquirySent,
      editing, editBusy, editError, customModalOpen, customVendorSaving, autoLinkBanner,
      suggestionsOpen, suggestionsLoading, suggestionsBusy, suggestionsData,
      ledeText, onError, setTab, browse, openMineItem, closeMineDetail, toggleSave,
      openCustomVendorModal, saveCustomVendor, undoAutoLink, openSuggestionsForId, applySuggestions,
      quickLinkTask, onVendorTasksChanged, savePrefs, openInquiry, closeInquiry, sendInquiry,
      setStatus, removeMine, openEdit, saveEdit, linkBudget,
    };
  },
});
</script>

<style lang="scss">
@import "@/styles/vendors.scss";
</style>

<style scoped lang="scss">
.v-sync-banner {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  padding: 10px 14px;
  margin-bottom: 12px;
  background: #f1e8da;
  border-color: #d9c29b;
  font-size: 0.9rem;
}
.v-mine-detail {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.v-mine-head {
  padding: 16px;
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 14px;
  flex-wrap: wrap;
  h1 { margin: 0; font-size: 1.35rem; }
}
.v-mine-title {
  display: flex;
  gap: 12px;
  align-items: flex-start;
}
</style>
