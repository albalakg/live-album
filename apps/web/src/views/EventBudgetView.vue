<template>
  <div class="budget-ui">
    <header class="page-head">
      <div class="head-row">
        <div>
          <p class="kicker">תקציב ותשלומים</p>
          <h1>תקציב האירוע</h1>
          <p class="lede">
            {{ state?.event?.name || "האירוע" }}
            <template v-if="eventDateLabel"> · {{ eventDateLabel }}</template>
            <template v-if="daysLine"> · {{ daysLine }}</template>
            <br />
            {{ tabLede }}
          </p>
        </div>
        <div class="head-actions">
          <button
            v-if="state && !loading && !showStart"
            type="button"
            class="btn btn-ghost btn-reset"
            :disabled="resetBusy"
            @click="openReset"
          >
            <span v-html="ICONS.trash" />
            התחל מאפס
          </button>
          <button type="button" class="btn btn-ghost" @click="onExport">ייצוא לאקסל</button>
          <button
            v-show="showAddExpense && !showStart"
            type="button"
            class="btn btn-dark"
            @click="openExpense(null)"
          >
            <span v-html="ICONS.plus" />
            הוספת הוצאה
          </button>
        </div>
      </div>
    </header>

    <nav class="tabs" role="tablist" aria-label="חלקי התקציב">
      <button
        v-for="t in visibleTabs"
        :key="t.id"
        type="button"
        class="tab"
        :class="{ on: tab === t.id }"
        role="tab"
        :aria-selected="tab === t.id"
        @click="setTab(t.id)"
      >
        <span class="tab-full">{{ t.label }}</span>
        <span class="tab-short">{{ t.short }}</span>
        <span
          v-if="t.id === 'vendors' && overdueCount"
          class="tab-badge"
          :aria-label="overdueCount + ' באיחור'"
          >{{ overdueCount }}</span
        >
      </button>
    </nav>

    <div v-if="loading" class="loading">טוען תקציב…</div>
    <template v-else-if="state">
      <BudgetStartScreen
        v-if="showStart"
        :state="state"
        :my-templates="myTemplates"
        :busy="tplBusy"
        @apply-template="requestApply({ kind: 'system', payload: $event })"
        @apply-mine="requestApply({ kind: 'mine', id: $event })"
        @remove-mine="removeMyTemplate"
        @blank="startBlank"
      />
      <BudgetOverview
        v-else-if="tab === 'overview'"
        :state="state"
        :gift-total="incomeSummary.total"
        :gift-received="incomeSummary.received"
        :gift-heads="incomeSummary.heads"
        :checks-pending="incomeSummary.checksPending"
        :checks-n="incomeSummary.checksN"
        @edit-total="openEditTotal"
        @goto="onGoto"
        @mark-paid="markPaid"
      />
      <BudgetExpenses
        v-else-if="tab === 'expenses'"
        :state="state"
        @add="openExpense(null, $event)"
        @edit="openExpense"
        @goto-templates="setTab('templates')"
        @add-category="openCategory"
        @save-mine="openSaveTemplate"
      />
      <BudgetPayments
        v-else-if="tab === 'vendors'"
        :state="state"
        :initial-filter="vendorFilter"
        @add-payment="openPayment($event, null)"
        @edit-payment="(e, p) => openPayment(e, p)"
        @split="splitPayments"
        @edit-expense="openExpense"
        @mark-paid="markPaid"
        @mark-unpaid="markUnpaid"
        @close-deal="closeDeal"
        @pick-quote="pickQuote"
      />
      <BudgetIncome
        v-else-if="tab === 'income'"
        :state="state"
        :guests="guests"
        :groups="guestGroups"
        @add-gift="openGift(null)"
        @edit-gift-row="openGift"
        @set-avg="setAvg"
        @deposit="depositGift"
      />
      <BudgetForecast
        v-else-if="tab === 'forecast'"
        :state="state"
        :avg-heads="avgHeads"
        :weighted-gift="weightedGift"
        @save="saveForecast"
      />
      <BudgetTemplates
        v-else
        :state="state"
        :busy="tplBusy"
        :my-templates="myTemplates"
        @apply="(payload) => requestApply({ kind: 'system', payload })"
        @apply-mine="(id) => requestApply({ kind: 'mine', id })"
        @remove-mine="removeMyTemplate"
        @save-mine="openSaveTemplate"
        @toast="(msg) => notify({ type: 'info', text: msg })"
      />
    </template>

    <!-- Expense modal -->
    <BudgetModal
      :open="modal === 'expense'"
      :title="expenseForm.id ? 'עריכת הוצאה' : 'הוספת הוצאה'"
      :submit-label="expenseForm.id ? 'שמירה' : 'הוספה'"
      :deletable="!!expenseForm.id"
      :error="modalError"
      @close="closeModal"
      @submit="saveExpense"
      @delete="confirmDeleteExpense"
    >
      <div class="fgrid">
        <div class="fld">
          <label for="f-title">שם ההוצאה</label>
          <input id="f-title" v-model="expenseForm.title" placeholder="למשל: צילום סטילס" />
        </div>
        <div class="fld half">
          <label for="f-cat">קטגוריה</label>
          <DsSelect id="f-cat" v-model.number="expenseForm.category_id">
            <option :value="0">ללא</option>
            <option v-for="c in state?.categories || []" :key="c.id" :value="c.id">{{
              c.name
            }}</option>
          </DsSelect>
        </div>
        <div class="fld half">
          <label for="f-status">סטטוס</label>
          <DsSelect id="f-status" v-model="expenseForm.status">
            <option v-for="(label, key) in STATUS_LABELS" :key="key" :value="key">{{ label }}</option>
          </DsSelect>
        </div>
        <div class="fld">
          <label for="f-vendor">שם ספק</label>
          <input id="f-vendor" v-model="expenseForm.vendor_name" />
        </div>
        <div class="fld half">
          <label for="f-mode">אופן התמחור</label>
          <DsSelect id="f-mode" v-model="expenseForm.mode">
            <option value="fixed">סכום קבוע</option>
            <option value="per_head">לפי מספר אורחים (מנה)</option>
          </DsSelect>
        </div>
        <div v-if="expenseForm.mode === 'per_head'" class="fld half">
          <label for="f-unit">מחיר לאורח (₪)</label>
          <input id="f-unit" v-model.number="expenseForm.unit_price" type="number" min="0" dir="ltr" />
        </div>
        <div v-if="expenseForm.mode === 'per_head'" class="fld half">
          <label for="f-qty">כמות אורחים בחוזה</label>
          <input id="f-qty" v-model.number="expenseForm.qty" type="number" min="0" dir="ltr" />
        </div>
        <div class="fld half">
          <label for="f-planned">מתוכנן (₪)</label>
          <input id="f-planned" v-model.number="expenseForm.planned" type="number" min="0" dir="ltr" />
        </div>
        <div class="fld half">
          <label for="f-quote">הצעת מחיר (₪)</label>
          <input id="f-quote" v-model.number="expenseForm.quote" type="number" min="0" dir="ltr" />
        </div>
        <div class="fld half">
          <label for="f-agreed">סכום סגור בחוזה (₪)</label>
          <input id="f-agreed" v-model.number="expenseForm.agreed" type="number" min="0" dir="ltr" />
        </div>
        <div class="fld">
          <label for="f-note">הערות</label>
          <textarea id="f-note" v-model="expenseForm.note" rows="2" />
        </div>
        <div class="fld half">
          <label
            ><input v-model="expenseForm.reserve" type="checkbox" /> כרית ביטחון (לא נספרת
            בצפי)</label
          >
        </div>
        <div class="fld half">
          <label
            ><input v-model="expenseForm.scale" type="checkbox" /> משפיע על תחזית לפי
            אורחים</label
          >
        </div>
      </div>
      <div v-if="editingExpense?.quotes?.length" class="fld" style="margin-top: 12px">
        <label>הצעות מחיר</label>
        <div
          v-for="q in editingExpense.quotes"
          :key="q.id"
          style="display: flex; justify-content: space-between; gap: 8px; margin: 6px 0"
        >
          <span>{{ q.vendor_name }} · {{ q.amount.toLocaleString("he-IL") }} ₪</span>
          <button
            type="button"
            class="btn btn-ghost btn-sm"
            :disabled="q.picked"
            @click="pickQuote(editingExpense!.id, q.id)"
          >
            {{ q.picked ? "נבחר" : "בחר" }}
          </button>
        </div>
      </div>
    </BudgetModal>

    <!-- Payment modal -->
    <BudgetModal
      :open="modal === 'payment'"
      :title="(paymentForm.id ? 'עריכת תשלום' : 'תשלום חדש') + (paymentExpense ? ' · ' + (paymentExpense.vendor_name || paymentExpense.title) : '')"
      :lede="paymentLede"
      :submit-label="paymentForm.id ? 'שמירה' : 'הוספה'"
      :deletable="!!paymentForm.id"
      :error="modalError"
      @close="closeModal"
      @submit="savePayment"
      @delete="deletePayment"
    >
      <div class="fgrid">
        <div class="fld">
          <label for="p-label">שם התשלום</label>
          <input id="p-label" v-model="paymentForm.label" placeholder="מקדמה, תשלום ב׳, יתרה" />
        </div>
        <div class="fld half">
          <label for="p-amount">סכום (₪)</label>
          <input id="p-amount" v-model.number="paymentForm.amount" type="number" min="0" dir="ltr" />
        </div>
        <div class="fld half">
          <label for="p-due">תאריך יעד</label>
          <input id="p-due" v-model="paymentForm.due_date" type="date" />
        </div>
        <div class="fld half">
          <label for="p-method">אמצעי תשלום</label>
          <DsSelect id="p-method" v-model="paymentForm.method">
            <option v-for="(label, key) in KIND_LABELS" :key="key" :value="key">{{ label }}</option>
          </DsSelect>
        </div>
        <div class="fld half">
          <label for="p-paid">שולם בתאריך (ריק = טרם שולם)</label>
          <input id="p-paid" v-model="paymentForm.paid_at" type="date" />
        </div>
      </div>
    </BudgetModal>

    <!-- Gift modal -->
    <BudgetModal
      :open="modal === 'gift'"
      :title="giftForm.id ? 'עריכת מתנה' : 'רישום מתנה'"
      :error="modalError"
      :deletable="!!giftForm.id"
      @close="closeModal"
      @submit="saveGift"
      @delete="deleteGift"
    >
      <div class="fgrid">
        <div class="fld">
          <label for="g-guest">אורח או זוג</label>
          <DsSelect id="g-guest" v-model.number="giftForm.event_guest_id">
            <option :value="0">בחרו אורח</option>
            <option v-for="g in guests" :key="g.id" :value="g.id">
              {{ g.full_name }}{{ groupName(g.group_id) ? " · " + groupName(g.group_id) : "" }}
            </option>
          </DsSelect>
        </div>
        <div class="fld half">
          <label for="g-amt">סכום (₪)</label>
          <input id="g-amt" v-model.number="giftForm.amount" type="number" min="0" dir="ltr" />
        </div>
        <div class="fld half">
          <label for="g-kind">אמצעי</label>
          <DsSelect id="g-kind" v-model="giftForm.kind">
            <option v-for="(label, key) in giftKinds" :key="key" :value="key">{{ label }}</option>
          </DsSelect>
        </div>
        <div class="fld half">
          <label for="g-status">סטטוס</label>
          <DsSelect id="g-status" v-model="giftForm.status">
            <option v-for="(label, key) in GIFT_STATUS_LABELS" :key="key" :value="key">{{
              label
            }}</option>
          </DsSelect>
        </div>
        <div class="fld half">
          <label for="g-date">תאריך</label>
          <input id="g-date" v-model="giftForm.date" type="date" />
        </div>
      </div>
    </BudgetModal>

    <!-- Budget total -->
    <BudgetModal
      :open="modal === 'total'"
      title="עריכת התקציב הכולל"
      :error="modalError"
      @close="closeModal"
      @submit="saveTotal"
    >
      <div class="fgrid">
        <div class="fld">
          <label for="b-total">תקציב כולל (₪)</label>
          <input id="b-total" v-model.number="totalForm" type="number" min="0" dir="ltr" />
        </div>
      </div>
    </BudgetModal>

    <!-- Category -->
    <BudgetModal
      :open="modal === 'category'"
      title="קטגוריה חדשה"
      submit-label="הוספה"
      :error="modalError"
      @close="closeModal"
      @submit="saveCategory"
    >
      <div class="fgrid">
        <div class="fld">
          <label for="c-name">שם הקטגוריה</label>
          <input id="c-name" v-model="categoryName" placeholder="למשל: מתנות לאורחים" />
        </div>
      </div>
    </BudgetModal>

    <!-- Save the current budget as "my template" -->
    <BudgetModal
      :open="modal === 'save-template'"
      title="שמירת התקציב כתבנית שלי"
      lede="השמירה מעתיקה את הקטגוריות, הסכומים ומספר האורחים של האירוע הזה, כדי להתחיל איתם באירוע הבא. היא לא משנה את התקציב הנוכחי."
      submit-label="שמירת התבנית"
      :error="modalError"
      @close="closeModal"
      @submit="saveMyTemplate"
    >
      <div class="fgrid">
        <div class="fld">
          <label for="mt-name">שם התבנית</label>
          <input
            id="mt-name"
            v-model="myTemplateName"
            maxlength="80"
            placeholder="למשל: חתונה חסכונית 180 אורחים"
            @keydown.enter.prevent="saveMyTemplate"
          />
        </div>
      </div>
    </BudgetModal>

    <!-- Replace or merge when the budget already has items -->
    <BudgetModal
      :open="modal === 'apply-mode'"
      :title="'להחיל את ״' + pendingName + '״ על האירוע?'"
      lede="בתקציב כבר יש סעיפים. אפשר למזג: סעיפים חדשים יתווספו כרעיונות, וסעיפים קיימים באותו שם לא יימחקו ולא ישתנו. או להחליף: כל ההוצאות הקיימות (כולל הצעות ולוחות תשלומים) יימחקו והתקציב יתמלא מהתבנית."
      submit-label="מיזוג, בלי למחוק"
      secondary-label="החלפה של הקיים"
      :busy="tplBusy"
      @close="closeModal"
      @submit="runPending('merge')"
      @secondary="runPending('replace')"
    />

    <!-- Reset the budget and go back to the start screen -->
    <BudgetModal
      :open="modal === 'reset'"
      title="להתחיל את התקציב מאפס?"
      :lede="resetBody"
      submit-label="איפוס והתחלה מאפס"
      danger-confirm
      title-id="budget-reset-title"
      :error="modalError"
      :busy="resetBusy"
      @close="closeModal"
      @submit="confirmReset"
    />

    <!-- Confirm -->
    <BudgetModal
      :open="modal === 'confirm'"
      :title="confirmTitle"
      :lede="confirmBody"
      :submit-label="confirmLabel"
      :danger-confirm="confirmDanger"
      @close="closeModal"
      @submit="runConfirm"
    />
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { useStore } from "vuex";
import BudgetOverview from "@/components/event/budget/BudgetOverview.vue";
import BudgetExpenses from "@/components/event/budget/BudgetExpenses.vue";
import BudgetPayments from "@/components/event/budget/BudgetPayments.vue";
import BudgetIncome from "@/components/event/budget/BudgetIncome.vue";
import BudgetForecast from "@/components/event/budget/BudgetForecast.vue";
import BudgetTemplates from "@/components/event/budget/BudgetTemplates.vue";
import BudgetStartScreen from "@/components/event/budget/BudgetStartScreen.vue";
import BudgetModal from "@/components/event/budget/BudgetModal.vue";
import { budgetApi } from "@/helpers/budget/api";
import {
  loadMyTemplates,
  clearStarted,
  markStarted,
  snapshotBudget,
  storeMyTemplates,
  wasStarted,
} from "@/helpers/budget/myTemplates";
import type { MyTemplate } from "@/helpers/budget/myTemplates";
import { ALL_TABS, ICONS, TAB_LEDE } from "@/helpers/budget/constants";
import {
  allPayments,
  daysBetween,
  expectedOf,
  payStatus,
  scheduledOf,
  todayIso,
} from "@/helpers/budget/money";
import {
  buildIncomeRows,
  incomeTotals,
  type IncomeRow,
} from "@/helpers/budget/incomeModel";
import type {
  BudgetExpense,
  BudgetPayment,
  BudgetStateResponse,
  BudgetTab,
  ExpenseMode,
  ExpenseStatus,
  GiftKind,
  GiftStatus,
} from "@/helpers/budget/types";
import { GIFT_STATUS_LABELS, KIND_LABELS, STATUS_LABELS } from "@/helpers/budget/types";
import { useGuestsResource } from "@/helpers/cache/guests";
import { refreshBudget, seedBudget, useBudgetResource } from "@/helpers/cache/budget";
import { notify } from "@/helpers/notify";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

type ModalKind =
  | ""
  | "expense"
  | "payment"
  | "gift"
  | "total"
  | "category"
  | "confirm"
  | "save-template"
  | "apply-mode"
  | "reset";

type PendingApply =
  | { kind: "system"; payload: Record<string, unknown> }
  | { kind: "mine"; id: string };

export default defineComponent({
  name: "EventBudgetView",
  components: { DsSelect,
    BudgetOverview,
    BudgetExpenses,
    BudgetPayments,
    BudgetIncome,
    BudgetForecast,
    BudgetTemplates,
    BudgetStartScreen,
    BudgetModal,
  },
  setup() {
    const store = useStore();
    const tab = ref<BudgetTab>("overview");
    const vendorFilter = ref("all");
    const tplBusy = ref(false);
    const myTemplates = ref<MyTemplate[]>(loadMyTemplates());
    const myTemplateName = ref("");
    const pending = ref<PendingApply | null>(null);
    const startedFlag = ref(false);
    const modal = ref<ModalKind>("");
    const modalError = ref("");
    const editingExpense = ref<BudgetExpense | null>(null);
    const paymentExpense = ref<BudgetExpense | null>(null);

    const expenseForm = reactive({
      id: 0,
      title: "",
      category_id: 0,
      vendor_name: "",
      mode: "fixed" as ExpenseMode,
      unit_price: null as number | null,
      qty: null as number | null,
      planned: null as number | null,
      quote: null as number | null,
      agreed: null as number | null,
      status: "idea" as ExpenseStatus,
      note: "",
      reserve: false,
      scale: false,
    });

    const paymentForm = reactive({
      id: 0,
      label: "תשלום",
      amount: 0,
      due_date: "",
      method: "bank",
      paid_at: "",
    });

    const giftForm = reactive({
      id: 0,
      event_guest_id: 0,
      amount: 0,
      kind: "bit" as GiftKind,
      status: "received" as GiftStatus,
      date: todayIso(),
    });

    const totalForm = ref(0);
    const categoryName = ref("");
    const confirmTitle = ref("");
    const confirmBody = ref("");
    const confirmLabel = ref("אישור");
    const confirmDanger = ref(false);
    const resetBusy = ref(false);
    let confirmFn: (() => void) | null = null;

    const eventId = computed(() => store.getters["event/getEvent"]?.id as number | undefined);
    // Shared with the Guests page and search (in-memory cache): no own fetch, never blocks the budget spinner.
    const guestsRes = useGuestsResource(() => eventId.value || 0);
    // The budget itself is cached in memory too: a revisit shows the last numbers at once and refreshes quietly.
    const budgetRes = useBudgetResource(() => eventId.value || 0);
    const loading = budgetRes.isLoading;
    const state = computed<BudgetStateResponse | null>({
      get: () => budgetRes.data.value,
      set: (v) => {
        if (v && eventId.value) seedBudget(eventId.value, v);
      },
    });
    const guests = guestsRes.guests;
    const guestGroups = guestsRes.groups;
    const visibleTabs = computed(() =>
      ALL_TABS.filter((t) => t.id !== "income" || state.value?.show_income !== false)
    );
    const tabLede = computed(() =>
      showStart.value
        ? "התקציב עדיין ריק. בחרו איך להתחיל: תבנית מוכנה או מאפס."
        : TAB_LEDE[tab.value]
    );
    const showAddExpense = computed(
      () => tab.value !== "income" && tab.value !== "forecast" && tab.value !== "templates"
    );
    const showStart = computed(
      () =>
        !!state.value &&
        !state.value.expenses.length &&
        !startedFlag.value &&
        ["overview", "expenses", "vendors", "forecast"].includes(tab.value)
    );
    const eventDateLabel = computed(() => {
      const d = (state.value?.event?.starts_at || "").slice(0, 10);
      if (!d) return "";
      return new Date(d + "T12:00:00").toLocaleDateString("he-IL", {
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric",
      });
    });
    const daysLine = computed(() => {
      const d = (state.value?.event?.starts_at || "").slice(0, 10);
      if (!d) return "";
      const n = daysBetween(todayIso(), d);
      return n > 0 ? `נותרו ${n} ימים` : `האירוע הסתיים לפני ${-n} ימים`;
    });
    const overdueCount = computed(() =>
      state.value
        ? allPayments(state.value).filter((x) => payStatus(x.payment) === "overdue").length
        : 0
    );

    const incomeRows = computed(() =>
      state.value ? buildIncomeRows(state.value, guests.value, guestGroups.value) : []
    );
    const incomeSummary = computed(() => incomeTotals(incomeRows.value));
    const avgHeads = computed(() => {
      if (!guests.value.length) return 2;
      const heads = guests.value.reduce((a, g) => a + Math.max(1, g.party_size || 1), 0);
      return heads / guests.value.length;
    });
    const weightedGift = computed(() => {
      if (!state.value?.group_avgs.length || !guests.value.length) return 1000;
      let sum = 0;
      let n = 0;
      for (const g of guests.value) {
        const avg = state.value.group_avgs.find((a) => a.event_guest_group_id === g.group_id);
        if (avg) {
          sum += avg.avg_per_couple;
          n++;
        }
      }
      return n ? Math.round(sum / n / 50) * 50 : 1000;
    });

    const giftKinds = computed(() => {
      const o: Record<string, string> = {};
      for (const k of ["check", "bit", "paybox", "cash", "transfer"]) o[k] = KIND_LABELS[k];
      return o;
    });

    const paymentLede = computed(() => {
      const e = paymentExpense.value;
      if (!e) return "";
      const left = expectedOf(e) - scheduledOf(e) + (paymentForm.id ? paymentForm.amount : 0);
      return `נשאר לשבץ בלוח התשלומים: <b>${Math.max(left, 0).toLocaleString("he-IL")} ₪</b>`;
    });

    const groupName = (id: number | null) =>
      id == null ? "" : guestGroups.value.find((g) => g.id === id)?.name || "";

    /** Forced quiet refetch after a change; `state` (and the started flag / tab) follow through the watch below. */
    const reload = async () => {
      if (!eventId.value) return;
      await refreshBudget(eventId.value);
    };

    // Runs for cached data on mount too, so a revisit never flashes the "empty budget" start screen.
    const applyState = (s: BudgetStateResponse | null) => {
      if (!s || !eventId.value) return;
      if (s.expenses.length) {
        markStarted(eventId.value);
        startedFlag.value = true;
      } else {
        startedFlag.value = wasStarted(eventId.value);
      }
      if (tab.value === "income" && s.show_income === false) {
        tab.value = "overview";
      }
    };
    watch(state, applyState, { immediate: true });
    watch(budgetRes.error, (msg) => {
      if (msg) notify({ type: "error", text: msg || "שגיאה בטעינת תקציב" });
    });

    const setTab = (t: BudgetTab, opts?: { noHash?: boolean; filter?: string }) => {
      tab.value = t;
      if (opts?.filter) vendorFilter.value = opts.filter;
      if (!opts?.noHash) history.replaceState(null, "", "#" + t);
    };

    const onGoto = (t: BudgetTab, filter?: string) => setTab(t, { filter });

    const onHash = () => {
      const h = location.hash.replace("#", "") as BudgetTab;
      if (ALL_TABS.some((x) => x.id === h)) setTab(h, { noHash: true });
    };

    const closeModal = () => {
      modal.value = "";
      modalError.value = "";
    };

    const openExpense = (expense: BudgetExpense | null, catId?: number | "none") => {
      editingExpense.value = expense;
      expenseForm.id = expense?.id || 0;
      expenseForm.title = expense?.title || "";
      expenseForm.category_id =
        expense?.category_id || (typeof catId === "number" ? catId : 0) || 0;
      expenseForm.vendor_name = expense?.vendor_name || "";
      expenseForm.mode = expense?.mode || "fixed";
      expenseForm.unit_price = expense?.unit_price ?? null;
      expenseForm.qty = expense?.qty ?? null;
      expenseForm.planned = expense?.planned ?? null;
      expenseForm.quote = expense?.quote ?? null;
      expenseForm.agreed = expense?.agreed ?? null;
      expenseForm.status = expense?.status || "idea";
      expenseForm.note = expense?.note || "";
      expenseForm.reserve = !!expense?.reserve;
      expenseForm.scale = !!expense?.scale;
      modalError.value = "";
      modal.value = "expense";
    };

    const saveExpense = async () => {
      if (!eventId.value) return;
      if (!expenseForm.title.trim()) {
        modalError.value = "צריך שם להוצאה.";
        return;
      }
      if (
        expenseForm.planned == null &&
        expenseForm.agreed == null &&
        expenseForm.quote == null &&
        !(expenseForm.mode === "per_head" && expenseForm.unit_price && expenseForm.qty)
      ) {
        modalError.value = "צריך להזין לפחות סכום אחד: מתוכנן, הצעה או סגור.";
        return;
      }
      const payload: Record<string, unknown> = {
        title: expenseForm.title.trim(),
        category_id: expenseForm.category_id || null,
        vendor_name: expenseForm.vendor_name || null,
        mode: expenseForm.mode,
        unit_price: expenseForm.unit_price,
        qty: expenseForm.qty,
        planned: expenseForm.planned,
        quote: expenseForm.quote,
        agreed: expenseForm.agreed,
        status: expenseForm.status,
        note: expenseForm.note || null,
        reserve: expenseForm.reserve,
        scale: expenseForm.scale,
      };
      try {
        if (expenseForm.id) {
          await budgetApi.updateExpense(eventId.value, expenseForm.id, payload);
        } else {
          await budgetApi.createExpense(eventId.value, payload);
        }
        closeModal();
        await reload();
        notify({ type: "success", text: "ההוצאה נשמרה" });
      } catch (e: any) {
        modalError.value = e?.message || "שמירה נכשלה";
      }
    };

    const confirmDeleteExpense = () => {
      confirmTitle.value = `למחוק את ״${expenseForm.title}״?`;
      confirmBody.value = "ההוצאה ולוח התשלומים שלה יימחקו.";
      confirmLabel.value = "מחיקה";
      confirmDanger.value = true;
      confirmFn = async () => {
        if (!eventId.value || !expenseForm.id) return;
        await budgetApi.destroyExpense(eventId.value, expenseForm.id);
        closeModal();
        await reload();
        notify({ type: "success", text: "ההוצאה נמחקה" });
      };
      modal.value = "confirm";
    };

    const openPayment = (expense: BudgetExpense, payment: BudgetPayment | null) => {
      paymentExpense.value = expense;
      const left = expectedOf(expense) - scheduledOf(expense) + (payment?.amount || 0);
      paymentForm.id = payment?.id || 0;
      paymentForm.label = payment?.label || "תשלום ב׳";
      paymentForm.amount = payment?.amount ?? Math.max(left, 0);
      paymentForm.due_date =
        payment?.due_date || (state.value?.event.starts_at || "").slice(0, 10) || todayIso();
      paymentForm.method = payment?.method || "bank";
      paymentForm.paid_at = payment?.paid_at ? payment.paid_at.slice(0, 10) : "";
      modalError.value = "";
      modal.value = "payment";
    };

    const savePayment = async () => {
      if (!eventId.value || !paymentExpense.value) return;
      if (!paymentForm.label.trim()) {
        modalError.value = "צריך שם לתשלום.";
        return;
      }
      if (!(paymentForm.amount > 0)) {
        modalError.value = "הסכום חייב להיות גדול מאפס.";
        return;
      }
      if (!paymentForm.due_date) {
        modalError.value = "צריך תאריך יעד.";
        return;
      }
      const payload = {
        label: paymentForm.label.trim(),
        amount: paymentForm.amount,
        due_date: paymentForm.due_date,
        method: paymentForm.method,
        paid_at: paymentForm.paid_at || null,
      };
      try {
        if (paymentForm.id) {
          await budgetApi.updatePayment(
            eventId.value,
            paymentExpense.value.id,
            paymentForm.id,
            payload
          );
        } else {
          await budgetApi.createPayment(eventId.value, paymentExpense.value.id, payload);
        }
        closeModal();
        await reload();
        notify({ type: "success", text: paymentForm.id ? "התשלום עודכן" : "התשלום נוסף ומשימה נוצרה" });
      } catch (e: any) {
        modalError.value = e?.message || "שמירה נכשלה";
      }
    };

    const deletePayment = async () => {
      if (!eventId.value || !paymentExpense.value || !paymentForm.id) return;
      await budgetApi.destroyPayment(eventId.value, paymentExpense.value.id, paymentForm.id);
      closeModal();
      await reload();
      notify({ type: "success", text: "התשלום נמחק" });
    };

    const markPaid = async (expenseId: number, paymentId: number) => {
      if (!eventId.value) return;
      await budgetApi.markPaid(eventId.value, expenseId, paymentId);
      await reload();
      notify({ type: "success", text: "סומן כשולם (גם במשימות)" });
    };

    const markUnpaid = async (expenseId: number, paymentId: number) => {
      if (!eventId.value) return;
      await budgetApi.markUnpaid(eventId.value, expenseId, paymentId);
      await reload();
    };

    const splitPayments = (expense: BudgetExpense) => {
      confirmTitle.value = "לפצל ל־3 תשלומים 30/40/30?";
      confirmBody.value = "תשלומים קיימים יוחלפו.";
      confirmLabel.value = "פיצול";
      confirmDanger.value = false;
      confirmFn = async () => {
        if (!eventId.value) return;
        await budgetApi.splitPayments(eventId.value, expense.id);
        closeModal();
        await reload();
        notify({ type: "success", text: "נבנה לוח של 3 תשלומים" });
      };
      modal.value = "confirm";
    };

    const closeDeal = async (expense: BudgetExpense) => {
      if (!eventId.value) return;
      const agreed = expense.quote ?? expense.planned ?? expense.expected;
      await budgetApi.updateExpense(eventId.value, expense.id, {
        agreed,
        status: "booked",
      });
      await reload();
      notify({
        type: "success",
        text: `העסקה נסגרה ב-${Math.round(agreed).toLocaleString("he-IL")} ₪`,
      });
    };

    const pickQuote = async (expenseId: number, quoteId: number) => {
      if (!eventId.value) return;
      await budgetApi.pickQuote(eventId.value, expenseId, quoteId);
      await reload();
      if (editingExpense.value?.id === expenseId) {
        editingExpense.value = state.value?.expenses.find((e) => e.id === expenseId) || null;
      }
      notify({ type: "success", text: "ההצעה נבחרה" });
    };

    const openEditTotal = () => {
      totalForm.value = state.value?.budget.total || 0;
      modalError.value = "";
      modal.value = "total";
    };

    const saveTotal = async () => {
      if (!eventId.value) return;
      if (!(totalForm.value > 0)) {
        modalError.value = "התקציב חייב להיות גדול מאפס.";
        return;
      }
      state.value = await budgetApi.update(eventId.value, { total: totalForm.value });
      closeModal();
      notify({ type: "success", text: "התקציב עודכן" });
    };

    const openCategory = () => {
      categoryName.value = "";
      modalError.value = "";
      modal.value = "category";
    };

    const saveCategory = async () => {
      if (!eventId.value) return;
      const name = categoryName.value.trim();
      if (!name) {
        modalError.value = "צריך שם לקטגוריה.";
        return;
      }
      if (state.value?.categories.some((c) => c.name === name)) {
        modalError.value = "כבר יש קטגוריה בשם הזה.";
        return;
      }
      const colors = [
        "#12100e",
        "#9a3036",
        "#8a6a2f",
        "#1f6b5a",
        "#3f5f8f",
        "#6b3a6b",
        "#a8501c",
        "#5c6b2a",
        "#5e564e",
      ];
      await budgetApi.createCategory(eventId.value, {
        name,
        color: colors[(state.value?.categories.length || 0) % colors.length],
      });
      closeModal();
      await reload();
      notify({ type: "success", text: "הקטגוריה נוספה" });
    };

    const saveForecast = async (forecast: Record<string, unknown>) => {
      if (!eventId.value) return;
      state.value = await budgetApi.update(eventId.value, { forecast });
      notify({ type: "success", text: "העדפות תחזית נשמרו" });
    };

    const emptyBudget = () => !state.value?.expenses.length;

    /** Wipes the budget through the normal delete endpoints, so payment tasks are cleaned up too. */
    const clearBudget = async (id: number) => {
      const current = state.value;
      if (!current) return;
      for (const e of current.expenses) await budgetApi.destroyExpense(id, e.id);
      for (const c of current.categories) await budgetApi.destroyCategory(id, c.id);
    };

    const pendingName = computed(() => {
      const p = pending.value;
      if (!p) return "";
      if (p.kind === "mine") return myTemplates.value.find((t) => t.id === p.id)?.name || "התבנית";
      const type = String(p.payload.type || "");
      return state.value?.templates.templates.find((t) => t.event_type === type)?.name || "התבנית";
    });

    /** Empty budget: apply straight away. Budget with items: ask replace vs merge first. */
    const requestApply = (p: PendingApply) => {
      pending.value = p;
      if (emptyBudget()) {
        runPending("merge");
        return;
      }
      modal.value = "apply-mode";
    };

    const applyMine = async (id: number, tpl: MyTemplate) => {
      const cats = new Map<string, number>();
      for (const c of state.value?.categories || []) cats.set(c.name, c.id);
      const titles = new Set((state.value?.expenses || []).map((e) => e.title.toLowerCase()));
      let added = 0;
      let skipped = 0;
      let sort = (state.value?.expenses || []).reduce((m, e) => Math.max(m, e.sort || 0), 0) + 1;
      for (const c of tpl.categories) {
        if (cats.has(c.name)) continue;
        const created: any = await budgetApi.createCategory(id, { name: c.name, color: c.color });
        cats.set(c.name, created.id);
      }
      for (const e of tpl.expenses) {
        if (titles.has(e.title.toLowerCase())) {
          skipped++;
          continue;
        }
        let categoryId = e.category ? cats.get(e.category) : undefined;
        if (e.category && categoryId == null) {
          const created: any = await budgetApi.createCategory(id, { name: e.category });
          categoryId = created.id;
          cats.set(e.category, created.id);
        }
        await budgetApi.createExpense(id, {
          title: e.title,
          category_id: categoryId ?? null,
          mode: e.mode,
          unit_price: e.unit_price,
          qty: e.qty,
          planned: e.planned,
          status: "idea",
          note: e.note || `מתבנית ״${tpl.name}״`,
          reserve: e.reserve,
          scale: e.scale,
          sort: sort++,
        });
        titles.add(e.title.toLowerCase());
        added++;
      }
      return { added, skipped };
    };

    const runPending = async (mode: "merge" | "replace") => {
      const p = pending.value;
      const id = eventId.value;
      if (!p || !id) return;
      tplBusy.value = true;
      try {
        if (mode === "replace") {
          await clearBudget(id);
          await reload();
        }
        let result: { added: number; skipped: number };
        if (p.kind === "system") {
          const res: any = await budgetApi.applyTemplate(id, p.payload);
          result = { added: res.added ?? 0, skipped: res.skipped ?? 0 };
        } else {
          const tpl = myTemplates.value.find((t) => t.id === p.id);
          if (!tpl) throw new Error("התבנית לא נמצאה");
          result = await applyMine(id, tpl);
        }
        markStarted(id);
        startedFlag.value = true;
        pending.value = null;
        closeModal();
        await reload();
        setTab("expenses");
        notify({
          type: "success",
          text:
            `נוספו ${result.added} סעיפים` + (result.skipped ? ` (דולגו ${result.skipped})` : ""),
        });
      } catch (e: any) {
        await reload().catch(() => undefined);
        notify({ type: "error", text: e?.message || "החלת תבנית נכשלה" });
      } finally {
        tplBusy.value = false;
      }
    };

    const resetBody = computed(() => {
      const s = state.value;
      const n = s?.expenses.length || 0;
      const pays = s ? allPayments(s).length : 0;
      const parts = [
        n ? `${n} הוצאות` : "",
        s?.categories.length ? `${s.categories.length} קטגוריות` : "",
        pays ? `${pays} תשלומים (כולל המשימות שנוצרו מהם)` : "",
      ].filter(Boolean);
      const what = parts.length ? parts.join(", ") + " יימחקו" : "הגדרות התקציב יאופסו";
      return (
        `${what}. ` +
        "גם התקציב הכולל, התבנית שנבחרה והעדפות התחזית יאופסו. " +
        "המתנות שנרשמו והספקים ששמרתם ב״ספקים״ נשארים (הקישור של ספק להוצאה מתנתק). " +
        "אחרי האיפוס תחזרו למסך הבחירה, ושם אפשר להתחיל מאפס או לבחור תבנית אחרת. אי אפשר לשחזר את מה שנמחק."
      );
    });

    const openReset = () => {
      modalError.value = "";
      modal.value = "reset";
    };

    const confirmReset = async () => {
      const id = eventId.value;
      if (!id || resetBusy.value) return;
      resetBusy.value = true;
      modalError.value = "";
      try {
        const fresh = await budgetApi.reset(id);
        clearStarted(id);
        startedFlag.value = false;
        seedBudget(id, fresh); // also marks vendors "mine" / recommendations stale (linked expenses are gone)
        closeModal();
        setTab("overview");
        notify({ type: "success", text: "התקציב אופס. בחרו איך להתחיל מחדש." });
      } catch (e) {
        modalError.value = (e as { message?: string })?.message || "האיפוס נכשל. נסו שוב.";
      } finally {
        resetBusy.value = false;
      }
    };

    const startBlank = () => {
      if (!eventId.value) return;
      markStarted(eventId.value);
      startedFlag.value = true;
      setTab("expenses");
      notify({ type: "success", text: "התקציב ריק ומוכן להוצאות שלכם" });
    };

    const openSaveTemplate = () => {
      if (!state.value?.expenses.length) {
        notify({ type: "info", text: "אין עדיין סעיפים לשמור. הוסיפו הוצאות או החילו תבנית קודם." });
        return;
      }
      myTemplateName.value = "התקציב של " + (state.value.event.name || "האירוע");
      modalError.value = "";
      modal.value = "save-template";
    };

    const saveMyTemplate = () => {
      if (!state.value) return;
      const name = myTemplateName.value.trim();
      if (!name) {
        modalError.value = "צריך שם לתבנית.";
        return;
      }
      const next = [snapshotBudget(state.value, name), ...myTemplates.value];
      if (!storeMyTemplates(next)) {
        modalError.value = "לא הצלחנו לשמור בדפדפן הזה. בדקו שהאחסון בדפדפן לא חסום.";
        return;
      }
      myTemplates.value = next;
      closeModal();
      notify({ type: "success", text: `נשמרה התבנית ״${name}״. תמצאו אותה ב״התבניות שלי״.` });
    };

    const removeMyTemplate = (id: string) => {
      const tpl = myTemplates.value.find((t) => t.id === id);
      if (!tpl) return;
      confirmTitle.value = `למחוק את התבנית ״${tpl.name}״?`;
      confirmBody.value = "התבנית נמחקת מהדפדפן הזה. התקציבים של האירועים לא ישתנו.";
      confirmLabel.value = "מחיקה";
      confirmDanger.value = true;
      confirmFn = () => {
        const next = myTemplates.value.filter((t) => t.id !== id);
        storeMyTemplates(next);
        myTemplates.value = next;
        closeModal();
        notify({ type: "success", text: "התבנית נמחקה" });
      };
      modal.value = "confirm";
    };

    const openGift = (row: IncomeRow | null) => {
      giftForm.id = row?.giftId || 0;
      giftForm.event_guest_id = row?.guestId || guests.value[0]?.id || 0;
      giftForm.amount = row && row.status !== "none" ? row.amt : 0;
      giftForm.kind = (row?.kind as GiftKind) || "bit";
      giftForm.status =
        row && row.status !== "expected" && row.status !== "none"
          ? (row.status as GiftStatus)
          : "received";
      giftForm.date = row?.date || todayIso();
      modalError.value = "";
      modal.value = "gift";
    };

    const saveGift = async () => {
      if (!eventId.value) return;
      if (!giftForm.event_guest_id) {
        modalError.value = "בחרו אורח.";
        return;
      }
      if (giftForm.status !== "none" && !(giftForm.amount > 0)) {
        modalError.value = "צריך להזין סכום גדול מאפס.";
        return;
      }
      const payload = {
        event_guest_id: giftForm.event_guest_id,
        amount: giftForm.amount,
        kind: giftForm.kind,
        status: giftForm.status,
        date: giftForm.date || null,
      };
      try {
        if (giftForm.id) {
          await budgetApi.updateGift(eventId.value, giftForm.id, payload);
        } else {
          await budgetApi.createGift(eventId.value, payload);
        }
        closeModal();
        await reload();
        notify({ type: "success", text: "המתנה נשמרה" });
      } catch (e: any) {
        modalError.value = e?.message || "שמירה נכשלה";
      }
    };

    const deleteGift = async () => {
      if (!eventId.value || !giftForm.id) return;
      await budgetApi.destroyGift(eventId.value, giftForm.id);
      closeModal();
      await reload();
    };

    const depositGift = async (id: number) => {
      if (!eventId.value) return;
      await budgetApi.updateGift(eventId.value, id, { status: "received", date: todayIso() });
      await reload();
      notify({ type: "success", text: "הצ׳ק סומן כהופקד" });
    };

    const setAvg = async (groupId: number, avg: number) => {
      if (!eventId.value) return;
      await budgetApi.upsertGroupAvg(eventId.value, groupId, avg);
      await reload();
    };

    const onExport = () =>
      notify({
        type: "info",
        text: "ייצוא לאקסל עדיין לא זמין. בקרוב: הוצאות, תשלומים ומתנות בקובץ אחד.",
      });

    const runConfirm = async () => {
      const fn = confirmFn;
      confirmFn = null;
      if (fn) await fn();
    };

    onMounted(() => {
      const h0 = location.hash.replace("#", "") as BudgetTab;
      if (ALL_TABS.some((x) => x.id === h0)) tab.value = h0;
      window.addEventListener("hashchange", onHash);
      applyState(state.value); // the #income tab may point at a tab this event hides
    });
    onUnmounted(() => window.removeEventListener("hashchange", onHash));

    watch(tab, () => {
      if (tab.value === "income" && !guestsRes.loaded.value) guestsRes.revalidate();
    });

    return {
      loading,
      state,
      tab,
      visibleTabs,
      tabLede,
      showAddExpense,
      eventDateLabel,
      daysLine,
      overdueCount,
      vendorFilter,
      tplBusy,
      guests,
      guestGroups,
      incomeSummary,
      avgHeads,
      weightedGift,
      modal,
      modalError,
      expenseForm,
      editingExpense,
      paymentForm,
      paymentExpense,
      paymentLede,
      giftForm,
      giftKinds,
      totalForm,
      categoryName,
      confirmTitle,
      confirmBody,
      confirmLabel,
      confirmDanger,
      STATUS_LABELS,
      KIND_LABELS,
      GIFT_STATUS_LABELS,
      ICONS,
      notify,
      setTab,
      onGoto,
      onExport,
      closeModal,
      openExpense,
      saveExpense,
      confirmDeleteExpense,
      openPayment,
      savePayment,
      deletePayment,
      markPaid,
      markUnpaid,
      splitPayments,
      closeDeal,
      pickQuote,
      openEditTotal,
      saveTotal,
      openCategory,
      saveCategory,
      saveForecast,
      myTemplates,
      myTemplateName,
      pendingName,
      showStart,
      requestApply,
      runPending,
      startBlank,
      resetBusy,
      resetBody,
      openReset,
      confirmReset,
      openSaveTemplate,
      saveMyTemplate,
      removeMyTemplate,
      openGift,
      saveGift,
      deleteGift,
      depositGift,
      setAvg,
      groupName,
      runConfirm,
    };
  },
});
</script>

<style lang="scss">
@import "@/styles/budget.scss";
</style>
