<template>
  <div class="ov">
    <div v-if="overdue.length" class="alert alert-bad">
      <span v-html="ICONS.warn" />
      <div>
        <b
          >{{ overdue.length }} תשלום{{ overdue.length > 1 ? "ים" : "" }} באיחור,
          <IlsText :value="overdueSum"
        /></b>
        <span>{{ overdueDetail }}</span>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" @click="$emit('goto', 'vendors', 'overdue')">
        לתשלומים
      </button>
    </div>
    <div v-if="soon.length" class="alert alert-warn">
      <span v-html="ICONS.warn" />
      <div>
        <b>{{ soon.length }} תשלום{{ soon.length > 1 ? "ים" : "" }} ב-7 הימים הקרובים</b>
        <span>{{ soonDetail }}</span>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" @click="$emit('goto', 'vendors', 'soon')">
        לתשלומים
      </button>
    </div>
    <div v-if="overBudget > 0" class="alert alert-warn">
      <span v-html="ICONS.warn" />
      <div>
        <b>הצפי כולל כרית הביטחון חורג מהתקציב ב-<IlsText :value="overBudget" /></b>
        <span>
          <template v-if="overCats.length"
            >קטגוריות שחרגו מהתכנון: {{ overCats.join(", ") }}.
          </template>
          <template v-if="quotesOpen">{{ quotesOpen }} הצעות עדיין פתוחות, ואפשר עוד להתמקח.</template>
        </span>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" @click="$emit('goto', 'expenses')">
        להוצאות
      </button>
    </div>

    <div class="kpis" aria-label="סיכום תקציב">
      <section class="kpi k-budget" aria-label="תקציב כולל">
        <p class="k-l">תקציב כולל</p>
        <p class="k-v"><IlsText :value="t.budget_total || state.budget.total" /></p>
        <button type="button" class="k-edit" @click="$emit('edit-total')">
          <span v-html="ICONS.edit" />עריכה
        </button>
        <p class="k-s">מתוכנן <IlsText :value="tot.planned + tot.reserve" /></p>
      </section>
      <section class="kpi k-exp" aria-label="צפי הוצאות">
        <p class="k-l">צפי הוצאות</p>
        <p class="k-v"><IlsText :value="tot.expected" /></p>
        <p class="k-s">
          <template v-if="tot.reserve">ועוד כרית ביטחון <IlsText :value="tot.reserve" />. </template>
          <span v-if="overBudget > 0" class="tag tag-bad"
            ><span v-html="ICONS.warn" />חריגה <IlsText :value="overBudget"
          /></span>
          <span v-else class="tag tag-ok"
            ><span v-html="ICONS.check" />נשארים <IlsText :value="-overBudget"
          /></span>
        </p>
      </section>
      <section class="kpi k-paid" aria-label="שולם עד היום">
        <p class="k-l">שולם עד היום</p>
        <p class="k-v"><IlsText :value="tot.paid" /></p>
        <div class="prog" role="img" :aria-label="paidPct + ' אחוז שולם'">
          <span :style="{ width: paidPct + '%' }" />
        </div>
        <p class="k-s">{{ paidPct }}% מהצפי</p>
      </section>
      <section class="kpi k-rem" aria-label="נותר לתשלום">
        <p class="k-l">נותר לתשלום</p>
        <p class="k-v"><IlsText :value="tot.remaining" /></p>
        <p class="k-s">
          <template v-if="next30.length"
            >{{ next30.length }} תשלומים ב-30 הימים הקרובים: <IlsText :value="next30Sum"
          /></template>
          <template v-else>אין תשלומים ב-30 הימים הקרובים</template>
        </p>
      </section>
      <section class="kpi k-inc" :aria-label="giftLabel">
        <p class="k-l">{{ giftLabel }}</p>
        <p class="k-v"><IlsText :value="giftValue" /></p>
        <p class="k-s">{{ giftSub }}</p>
      </section>
      <section class="kpi k-net" aria-label="מאזן צפוי">
        <p class="k-l">מאזן צפוי</p>
        <p class="k-v"><IlsText :value="net" /></p>
        <p class="k-s">
          <span v-if="net >= 0" class="tag tag-ok"><span v-html="ICONS.check" />עודף</span>
          <span v-else class="tag tag-bad"><span v-html="ICONS.warn" />חסר</span>
          מכסים {{ cover }}% מההוצאות
        </p>
      </section>
    </div>

    <div class="grid-2">
      <section class="card">
        <h2>תקציב מול בפועל, לפי קטגוריה</h2>
        <p class="hint">הפס מראה את הצפי ביחס לתכנון של אותה קטגוריה. הקו האנכי הוא 100%.</p>
        <BudgetCatBars :state="state" />
      </section>
      <section class="card">
        <h2>לאן הולך הכסף</h2>
        <p class="hint">חלוקת ההוצאות הצפויות, בלי כרית הביטחון.</p>
        <BudgetDonut :state="state" />
      </section>
    </div>

    <div class="grid-2 g-wide">
      <section class="card">
        <h2>תזרים תשלומים</h2>
        <p class="hint">מה שולם ומה מגיע, לפי חודש. מתנות האורחים בצד.</p>
        <BudgetCashflow
          :state="state"
          :gift-total="giftTotal"
          :gift-received="giftReceived"
        />
      </section>
      <section class="card">
        <div class="card-head">
          <h2>התשלומים הקרובים</h2>
          <button type="button" class="link-btn" @click="$emit('goto', 'vendors')">הכול</button>
        </div>
        <template v-if="upcoming.length">
          <div v-for="row in upcoming" :key="row.payment.id" class="prow">
            <div class="p-date">
              <span class="dchip">
                <b>{{ dayNum(row.payment.due_date) }}</b>
                {{ monthAbbr(row.payment.due_date) }}
              </span>
            </div>
            <div class="p-main">
              <b>{{ row.expense.vendor_name || row.expense.title }}</b>
              <span
                >{{ row.payment.label }} ·
                {{ row.payment.due_date ? daysLabel(row.payment.due_date) : "ללא תאריך" }}</span
              >
            </div>
            <div class="p-amt">
              <IlsText :value="row.payment.amount" />
              <span :class="'st st-' + payStatus(row.payment)">{{
                PAY_STATUS_LABELS[payStatus(row.payment)]
              }}</span>
            </div>
            <button
              type="button"
              class="btn btn-ghost btn-sm"
              @click="$emit('mark-paid', row.expense.id, row.payment.id)"
            >
              סימון כשולם
            </button>
          </div>
        </template>
        <p v-else class="empty">אין תשלומים ממתינים. הכול שולם.</p>
        <p class="foot-note">
          <span v-html="ICONS.task" />
          כל תשלום יוצר משימה עם תאריך יעד קבוע ב
          <router-link to="/event/tasks">משימות</router-link>.
        </p>
      </section>
    </div>

    <section class="card per-guest">
      <h2>עלות מול מתנות לכל אורח</h2>
      <div class="pg-row">
        <div>
          <p class="k-l">עלות לאורח</p>
          <p class="k-v"><IlsText :value="perHead" /></p>
          <p class="k-s">
            צפי <IlsText :value="tot.expected" /> חלקי {{ guestsExp }} אורחים צפויים
          </p>
        </div>
        <div>
          <p class="k-l">מתנה ממוצעת לאורח</p>
          <p class="k-v"><IlsText :value="giftPerHead" /></p>
          <p class="k-s">{{ after ? "בפועל" : "לפי ממוצעי הקבוצות" }}</p>
        </div>
        <div>
          <p class="k-l">הפער לאורח</p>
          <p class="k-v" :class="giftPerHead >= perHead ? 'pos' : 'neg'">
            <IlsText :value="giftPerHead - perHead" signed />
          </p>
          <p class="k-s">
            {{ giftPerHead >= perHead ? "המתנות מכסות את העלות" : "העלות גבוהה מהמתנות" }}
          </p>
        </div>
        <button type="button" class="btn btn-ghost" @click="$emit('goto', 'forecast')">
          לתחזית ונקודת איזון
        </button>
      </div>
    </section>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType } from "vue";
import type { BudgetStateResponse } from "@/helpers/budget/types";
import {
  allPayments,
  categoryBreakdownFull,
  daysBetween,
  daysLabel,
  dparse,
  eventPassed,
  fdate,
  guestsExpected,
  MON,
  payStatus,
  PAY_STATUS_LABELS,
  todayIso,
  totals,
  upcomingPayments,
} from "@/helpers/budget/money";
import { ICONS } from "@/helpers/budget/constants";
import IlsText from "@/helpers/budget/IlsText.vue";
import BudgetCatBars from "./charts/BudgetCatBars.vue";
import BudgetDonut from "./charts/BudgetDonut.vue";
import BudgetCashflow from "./charts/BudgetCashflow.vue";

export default defineComponent({
  name: "BudgetOverview",
  components: { IlsText, BudgetCatBars, BudgetDonut, BudgetCashflow },
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
    giftTotal: { type: Number, default: 0 },
    giftReceived: { type: Number, default: 0 },
    giftHeads: { type: Number, default: 0 },
    checksPending: { type: Number, default: 0 },
    checksN: { type: Number, default: 0 },
  },
  emits: ["edit-total", "goto", "mark-paid"],
  setup(props) {
    const tot = computed(() => totals(props.state));
    const t = computed(() => props.state.stats);
    const after = computed(() => eventPassed(props.state.event.starts_at));
    const pays = computed(() => allPayments(props.state));
    const overdue = computed(() => pays.value.filter((x) => payStatus(x.payment) === "overdue"));
    const overdueSum = computed(() => overdue.value.reduce((a, x) => a + x.payment.amount, 0));
    const overdueDetail = computed(() =>
      overdue.value
        .map(
          (x) =>
            `${x.expense.vendor_name || x.expense.title} · ${x.payment.label} · ${fdate(x.payment.due_date)}`
        )
        .join(" · ")
    );
    const soon = computed(() =>
      pays.value.filter((x) => {
        const s = payStatus(x.payment);
        return (
          s === "soon" &&
          x.payment.due_date &&
          daysBetween(todayIso(), x.payment.due_date) <= 7
        );
      })
    );
    const soonDetail = computed(() =>
      soon.value
        .map(
          (x) =>
            `${x.expense.vendor_name || x.expense.title} · ${fdate(x.payment.due_date)} · ${Math.round(x.payment.amount).toLocaleString("he-IL")} ₪`
        )
        .join(" · ")
    );
    const overBudget = computed(
      () => tot.value.expected + tot.value.reserve - (props.state.budget.total || 0)
    );
    const overCats = computed(() =>
      categoryBreakdownFull(props.state)
        .filter((c) => !c.reserve && c.expected > c.planned)
        .map((c) => c.name)
    );
    const quotesOpen = computed(
      () => props.state.expenses.filter((e) => e.status === "quoted").length
    );
    const paidPct = computed(() =>
      Math.round((tot.value.paid / Math.max(tot.value.expected, 1)) * 100)
    );
    const next30 = computed(() =>
      pays.value.filter((x) => {
        if (x.payment.is_paid || !x.payment.due_date) return false;
        const d = daysBetween(todayIso(), x.payment.due_date);
        return d >= 0 && d <= 30;
      })
    );
    const next30Sum = computed(() => next30.value.reduce((a, x) => a + x.payment.amount, 0));
    const giftLabel = computed(() =>
      after.value ? "מתנות שהתקבלו" : "מתנות: התקבל + צפוי"
    );
    const giftValue = computed(() => (after.value ? props.giftReceived : props.giftTotal));
    const giftSub = computed(() => {
      if (after.value) {
        return props.checksN
          ? `${props.checksN} צ׳קים להפקדה: ${Math.round(props.checksPending).toLocaleString("he-IL")} ₪`
          : "הכול הופקד";
      }
      return `התקבל עד היום ${Math.round(props.giftReceived).toLocaleString("he-IL")} ₪. צפי לפי ממוצעי הקבוצות.`;
    });
    const net = computed(() => props.giftTotal - tot.value.expected);
    const cover = computed(() =>
      Math.round((props.giftTotal / Math.max(tot.value.expected, 1)) * 100)
    );
    const upcoming = computed(() => upcomingPayments(props.state, 5));
    const guestsExp = computed(() => guestsExpected(props.state));
    const perHead = computed(() => tot.value.expected / Math.max(guestsExp.value, 1));
    const giftPerHead = computed(
      () => props.giftTotal / Math.max(props.giftHeads || guestsExp.value, 1)
    );
    const dayNum = (iso: string | null) => (iso ? dparse(iso).getDate() : "—");
    const monthAbbr = (iso: string | null) => (iso ? MON[dparse(iso).getMonth()] : "");
    return {
      tot,
      t,
      after,
      overdue,
      overdueSum,
      overdueDetail,
      soon,
      soonDetail,
      overBudget,
      overCats,
      quotesOpen,
      paidPct,
      next30,
      next30Sum,
      giftLabel,
      giftValue,
      giftSub,
      net,
      cover,
      upcoming,
      guestsExp,
      perHead,
      giftPerHead,
      dayNum,
      monthAbbr,
      daysLabel,
      payStatus,
      PAY_STATUS_LABELS,
      ICONS,
    };
  },
});
</script>
