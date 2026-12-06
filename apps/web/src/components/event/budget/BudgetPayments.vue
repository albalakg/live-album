<template>
  <div class="pay">
    <div class="kpis kpis-4">
      <section class="kpi">
        <p class="k-l">חוזים סגורים</p>
        <p class="k-v"><IlsText :value="sumContracts" /></p>
        <p class="k-s">{{ contracts.length }} ספקים</p>
      </section>
      <section class="kpi">
        <p class="k-l">שולם</p>
        <p class="k-v"><IlsText :value="sumPaid" /></p>
        <p class="k-s">{{ paidPct }}% מהחוזים</p>
      </section>
      <section class="kpi" :class="{ 'k-warn': overdue.length }">
        <p class="k-l">באיחור</p>
        <p class="k-v"><IlsText :value="overdueSum" /></p>
        <p class="k-s">{{ overdue.length }} תשלומים</p>
      </section>
      <section class="kpi">
        <p class="k-l">14 הימים הקרובים</p>
        <p class="k-v"><IlsText :value="soonSum" /></p>
        <p class="k-s">{{ soon.length }} תשלומים</p>
      </section>
    </div>

    <div class="chips" role="group" aria-label="סינון ספקים">
      <button
        v-for="f in filters"
        :key="f.id"
        type="button"
        class="chip"
        :class="{ on: filter === f.id }"
        :aria-pressed="filter === f.id"
        @click="filter = f.id"
      >
        {{ f.label }}
        <span v-if="f.id === 'overdue' && overdue.length" class="chip-badge">{{
          overdue.length
        }}</span>
      </button>
    </div>

    <div class="vgrid">
      <article v-for="card in cards" :key="card.expense.id" class="vcard">
        <header class="v-head">
          <span class="v-cat" :style="{ background: card.color }">
            <span class="sr">קטגוריה: </span>{{ card.catName }}
          </span>
          <span :class="'st st-' + card.expense.status">{{
            STATUS_LABELS[card.expense.status]
          }}</span>
        </header>
        <h3>{{ card.expense.vendor_name || card.expense.title }}</h3>
        <p class="v-sub">{{ card.expense.title }}</p>
        <div class="v-money">
          <div>
            <span>{{ card.moneyLabel }}</span>
            <b><IlsText :value="card.expected" /></b>
          </div>
          <div>
            <span>שולם</span>
            <b><IlsText :value="card.paid" /></b>
          </div>
          <div>
            <span>יתרה</span>
            <b><IlsText :value="card.closed ? card.expected - card.paid : 0" /></b>
          </div>
        </div>
        <div class="prog" role="img" :aria-label="card.pct + ' אחוז שולם'">
          <span :style="{ width: card.pct + '%' }" />
        </div>
        <ul v-if="card.expense.payments.length" class="insts">
          <li
            v-for="p in sortedPays(card.expense)"
            :key="p.id"
            :class="['inst', 'inst-' + payStatus(p)]"
          >
            <div class="i-main">
              <b>{{ p.label }}</b>
              <span>
                <template v-if="p.is_paid"
                  >שולם ב-{{ fdate(p.paid_at) }}{{ p.method ? " · " + kindLabel(p.method) : "" }}</template
                >
                <template v-else
                  >עד {{ fdate(p.due_date) }} · {{ p.due_date ? daysLabel(p.due_date) : "—" }}</template
                >
              </span>
            </div>
            <div class="i-amt"><IlsText :value="p.amount" /></div>
            <span :class="'st st-' + payStatus(p)">{{ PAY_STATUS_LABELS[payStatus(p)] }}</span>
            <div class="i-act">
              <button
                v-if="p.is_paid"
                type="button"
                class="link-btn"
                @click="$emit('mark-unpaid', card.expense.id, p.id)"
              >
                ביטול סימון
              </button>
              <template v-else>
                <button
                  type="button"
                  class="btn btn-ghost btn-sm"
                  @click="$emit('mark-paid', card.expense.id, p.id)"
                >
                  סימון כשולם
                </button>
                <router-link v-if="p.task_id" class="task-link" to="/event/tasks">
                  <span v-html="ICONS.task" />משימה
                </router-link>
              </template>
              <button
                type="button"
                class="icon-btn"
                :aria-label="'עריכת תשלום ' + p.label"
                @click="$emit('edit-payment', card.expense, p)"
              >
                <span v-html="ICONS.edit" />
              </button>
            </div>
          </li>
        </ul>
        <p v-else class="v-empty">
          {{
            card.closed
              ? "אין עדיין לוח תשלומים."
              : "עוד אין חוזה. כשתסגרו, אפשר לבנות כאן לוח תשלומים."
          }}
        </p>
        <p v-if="card.gap !== 0" class="v-gap">
          <span v-html="ICONS.warn" />
          <template v-if="card.gap > 0"
            >עוד <IlsText :value="card.gap" /> שלא שובצו בלוח התשלומים.</template
          >
          <template v-else
            >התשלומים עולים על החוזה ב-<IlsText :value="-card.gap" />.</template
          >
        </p>
        <div class="v-foot">
          <button
            type="button"
            class="btn btn-ghost btn-sm"
            @click="$emit('add-payment', card.expense)"
          >
            <span v-html="ICONS.plus" />הוספת תשלום
          </button>
          <button
            v-if="card.closed"
            type="button"
            class="link-btn"
            @click="$emit('split', card.expense)"
          >
            פיצול ל-3 תשלומים
          </button>
          <button
            v-else
            type="button"
            class="btn btn-dark btn-sm"
            @click="$emit('close-deal', card.expense)"
          >
            סגירת עסקה
          </button>
          <button
            type="button"
            class="link-btn"
            @click="$emit('edit-expense', card.expense)"
          >
            עריכת ההוצאה
          </button>
        </div>
      </article>
      <p v-if="!cards.length" class="empty card">אין ספקים בסינון הזה.</p>
    </div>

    <section
      v-for="qcard in quoteCards"
      :key="'q' + qcard.expense.id"
      class="card"
    >
      <h2>השוואת הצעות · {{ qcard.expense.title }}</h2>
      <p class="hint">בחירה מעדכנת את הסכום הסגור בהוצאה.</p>
      <div class="qtable" role="table" aria-label="השוואת הצעות">
        <div class="qrow qhead" role="row">
          <span role="columnheader">ספק</span>
          <span role="columnheader" class="r">מחיר</span>
          <span role="columnheader">פירוט</span>
          <span role="columnheader"><span class="sr">בחירה</span></span>
        </div>
        <div
          v-for="q in qcard.expense.quotes"
          :key="q.id"
          class="qrow"
          :class="{ chosen: q.picked }"
          role="row"
        >
          <span class="c name" role="cell">
            <b>{{ q.vendor_name }}</b>
            <small v-if="q.includes">{{ q.includes }}</small>
          </span>
          <span class="c r" data-l="מחיר" role="cell"><IlsText :value="q.amount" /></span>
          <span class="c" data-l="פירוט" role="cell">{{ q.includes || "—" }}</span>
          <span class="c act" role="cell">
            <span v-if="q.picked" class="st st-booked">נבחרה</span>
            <button
              v-else
              type="button"
              class="btn btn-ghost btn-sm"
              @click="$emit('pick-quote', qcard.expense.id, q.id)"
            >
              בחירה
            </button>
          </span>
        </div>
      </div>
    </section>

    <section class="card terms">
      <h2>לפני שמשלמים: מה לוודא בחוזה</h2>
      <p class="hint">סמנו מה כבר סגרתם מול כל ספק.</p>
      <ul class="checks">
        <li v-for="(t, i) in TERMS_CHECKS" :key="i">
          <label>
            <input v-model="terms[i]" type="checkbox" />
            {{ t }}
          </label>
        </li>
      </ul>
    </section>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, reactive, ref, watch } from "vue";
import type { BudgetExpense, BudgetStateResponse } from "@/helpers/budget/types";
import { KIND_LABELS, STATUS_LABELS } from "@/helpers/budget/types";
import {
  allPayments,
  daysLabel,
  expectedOf,
  fdate,
  paidOf,
  payStatus,
  PAY_STATUS_LABELS,
  scheduledOf,
} from "@/helpers/budget/money";
import { ICONS, TERMS_CHECKS } from "@/helpers/budget/constants";
import IlsText from "@/helpers/budget/IlsText.vue";

export default defineComponent({
  name: "BudgetPayments",
  components: { IlsText },
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
    initialFilter: { type: String, default: "all" },
  },
  emits: [
    "add-payment",
    "edit-payment",
    "split",
    "edit-expense",
    "mark-paid",
    "mark-unpaid",
    "close-deal",
    "pick-quote",
  ],
  setup(props) {
    const filter = ref(props.initialFilter || "all");
    watch(
      () => props.initialFilter,
      (v) => {
        if (v) filter.value = v;
      }
    );
    const filters = [
      { id: "all", label: "הכל" },
      { id: "overdue", label: "באיחור" },
      { id: "soon", label: "ב-14 הימים הקרובים" },
      { id: "open", label: "יש יתרה לתשלום" },
      { id: "paid", label: "שולמו במלואם" },
      { id: "quoted", label: "הצעות פתוחות" },
    ];
    const storageKey = computed(
      () => `snapshare.budget.terms.${props.state.event.id}`
    );
    const terms = reactive(
      TERMS_CHECKS.map((_, i) => {
        try {
          const raw = localStorage.getItem(storageKey.value);
          if (raw) return JSON.parse(raw)[i] ?? i < 2;
        } catch {
          /* ignore */
        }
        return i < 2;
      })
    );
    watch(
      terms,
      () => {
        try {
          localStorage.setItem(storageKey.value, JSON.stringify([...terms]));
        } catch {
          /* ignore */
        }
      },
      { deep: true }
    );

    const pays = computed(() => allPayments(props.state));
    const contracts = computed(() =>
      props.state.expenses.filter(
        (e) => !e.reserve && (e.status === "booked" || e.status === "paid")
      )
    );
    const sumContracts = computed(() =>
      contracts.value.reduce((a, e) => a + expectedOf(e), 0)
    );
    const sumPaid = computed(() => contracts.value.reduce((a, e) => a + paidOf(e), 0));
    const paidPct = computed(() =>
      Math.round((sumPaid.value / Math.max(sumContracts.value, 1)) * 100)
    );
    const overdue = computed(() =>
      pays.value.filter((x) => payStatus(x.payment) === "overdue")
    );
    const overdueSum = computed(() => overdue.value.reduce((a, x) => a + x.payment.amount, 0));
    const soon = computed(() => pays.value.filter((x) => payStatus(x.payment) === "soon"));
    const soonSum = computed(() => soon.value.reduce((a, x) => a + x.payment.amount, 0));

    const catOf = (id: number | null) =>
      props.state.categories.find((c) => c.id === id) || {
        name: "ללא",
        color: "#5e564e",
      };

    const cards = computed(() => {
      return props.state.expenses
        .filter((e) => !e.reserve && (e.status !== "idea" || e.payments.length))
        .filter((e) => {
          const f = filter.value;
          if (f === "all") return true;
          if (f === "quoted") return e.status === "quoted";
          if (f === "paid") return e.status === "paid";
          if (f === "open") return e.status === "booked";
          return e.payments.some((p) => payStatus(p) === f);
        })
        .map((e) => {
          const exp = expectedOf(e);
          const paid = paidOf(e);
          const closed = e.status === "booked" || e.status === "paid";
          const cat = catOf(e.category_id);
          const gap = closed ? exp - scheduledOf(e) : 0;
          return {
            expense: e,
            expected: exp,
            paid,
            closed,
            pct: Math.round((paid / Math.max(exp, 1)) * 100),
            color: cat.color,
            catName: cat.name,
            moneyLabel: closed ? "חוזה" : e.quote != null ? "הצעה" : "מתוכנן",
            gap,
          };
        });
    });

    const quoteCards = computed(() =>
      props.state.expenses.filter((e) => e.quotes && e.quotes.length > 0)
    );

    const sortedPays = (e: BudgetExpense) =>
      [...e.payments].sort((a, b) => (a.due_date || "").localeCompare(b.due_date || ""));
    const kindLabel = (k: string) => KIND_LABELS[k] || k;

    return {
      filter,
      filters,
      terms,
      TERMS_CHECKS,
      contracts,
      sumContracts,
      sumPaid,
      paidPct,
      overdue,
      overdueSum,
      soon,
      soonSum,
      cards,
      quoteCards,
      sortedPays,
      kindLabel,
      payStatus,
      PAY_STATUS_LABELS,
      STATUS_LABELS,
      fdate,
      daysLabel,
      ICONS,
    };
  },
});
</script>
