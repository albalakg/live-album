<template>
  <div class="inc">
    <div class="kpis kpis-4">
      <section class="kpi">
        <p class="k-l">התקבל</p>
        <p class="k-v"><IlsText :value="inc.received" /></p>
        <p class="k-s">{{ inc.givers }} מתוך {{ guests.length }} אורחים/זוגות</p>
      </section>
      <section class="kpi">
        <p class="k-l">{{ after ? "צ׳קים להפקדה" : "צפוי בהמשך" }}</p>
        <p class="k-v">
          <IlsText :value="after ? inc.checksPending : inc.expected" />
        </p>
        <p class="k-s">
          {{
            after
              ? inc.checksN + " צ׳קים שטרם הופקדו"
              : "לפי ממוצעי הקבוצות ו-" + Math.round(GIFT_PARTIC * 100) + "% שמביאים"
          }}
        </p>
      </section>
      <section class="kpi">
        <p class="k-l">כיסוי הוצאות</p>
        <p class="k-v">{{ cover }}%</p>
        <div class="prog" role="img" :aria-label="Math.min(cover, 100) + ' אחוז מההוצאות מכוסים'">
          <span :style="{ width: Math.min(cover, 100) + '%' }" />
        </div>
        <p class="k-s">הוצאות צפויות <IlsText :value="cost" /></p>
      </section>
      <section class="kpi">
        <p class="k-l">ממוצע לזוג</p>
        <p class="k-v">
          <IlsText :value="inc.total / Math.max(guests.length, 1)" />
        </p>
        <p class="k-s"><IlsText :value="inc.total / Math.max(inc.heads, 1)" /> לאורח</p>
      </section>
    </div>

    <div class="grid-2">
      <section class="card">
        <h2>לפי קבוצה</h2>
        <div class="cb">
          <div v-for="g in groupBars" :key="g.key" class="cb-row cb-row-2">
            <div class="cb-name">
              <i class="dot" :style="{ background: g.color }" />{{ g.name }}
            </div>
            <div class="cb-track" aria-hidden="true">
              <div
                class="cb-bar"
                :style="{
                  width: ((g.rec + g.exp) / gmax) * 100 + '%',
                  borderColor: g.color,
                  '--c': g.color,
                }"
              >
                <span
                  class="seg seg-paid"
                  :style="{ width: (g.rec / Math.max(g.rec + g.exp, 1)) * 100 + '%' }"
                />
                <span
                  class="seg seg-open"
                  :style="{ width: (g.exp / Math.max(g.rec + g.exp, 1)) * 100 + '%' }"
                />
              </div>
            </div>
            <div class="cb-vals">
              <span
                ><b><IlsText :value="g.rec + g.exp" /></b> · {{ g.n }}
                {{ g.n === 1 ? "זוג" : "זוגות" }} · {{ g.heads }} אורחים</span
              >
            </div>
          </div>
        </div>
        <ul class="legend legend-inline">
          <li><i class="sw sw-paid" />התקבל</li>
          <li><i class="sw sw-open" />צפוי</li>
        </ul>
      </section>
      <section class="card">
        <h2>לפי אמצעי תשלום</h2>
        <BudgetKindStack :kinds="kindBars" />
      </section>
    </div>

    <section class="card">
      <h2>ממוצע צפוי לזוג, לפי קבוצה</h2>
      <p class="hint">
        נקודת פתיחה לפי נתוני שוק. ערכו לפי ההיכרות שלכם.
      </p>
      <div class="est-grid">
        <label v-for="g in state.group_avgs" :key="g.event_guest_group_id" class="est">
          <span
            ><i class="dot" :style="{ background: g.color || '#5e564e' }" />{{ g.name }}</span
          >
          <input
            type="number"
            inputmode="numeric"
            dir="ltr"
            step="50"
            min="0"
            :value="g.avg_per_couple"
            :aria-label="'ממוצע לזוג: ' + g.name"
            @change="
              $emit(
                'set-avg',
                g.event_guest_group_id,
                Number(($event.target as HTMLInputElement).value) || 0
              )
            "
          />
          <b>₪</b>
        </label>
      </div>
      <p v-if="!state.group_avgs.length" class="empty">צרו קבוצות אורחים כדי לערוך ממוצעים</p>
    </section>

    <section class="card">
      <h2>מתנות לפי אורח</h2>
      <div class="toolbar">
        <div class="search">
          <label class="sr" for="inc-q">חיפוש אורח</label>
          <input id="inc-q" v-model="q" type="search" placeholder="חיפוש לפי שם" />
        </div>
        <div class="sel">
          <label class="sr" for="inc-k">אמצעי</label>
          <DsSelect id="inc-k" v-model="kind">
            <option value="all">כל האמצעים</option>
            <option v-for="(label, key) in kindOptions" :key="key" :value="key">{{ label }}</option>
          </DsSelect>
        </div>
        <div class="sel">
          <label class="sr" for="inc-s">סטטוס</label>
          <DsSelect id="inc-s" v-model="status">
            <option value="all">כל הסטטוסים</option>
            <option v-for="(label, key) in GIFT_STATUS_LABELS" :key="key" :value="key">{{
              label
            }}</option>
          </DsSelect>
        </div>
        <button type="button" class="btn btn-dark" @click="$emit('add-gift')">
          <span v-html="ICONS.plus" />רישום מתנה
        </button>
      </div>
      <div class="chips" role="group" aria-label="סינון לפי קבוצה">
        <button
          type="button"
          class="chip"
          :class="{ on: group === 'all' }"
          @click="group = 'all'"
        >
          כל הקבוצות
        </button>
        <button
          v-for="g in state.group_avgs"
          :key="g.event_guest_group_id"
          type="button"
          class="chip"
          :class="{ on: group === String(g.event_guest_group_id) }"
          @click="group = String(g.event_guest_group_id)"
        >
          <i class="dot" :style="{ background: g.color || '#5e564e' }" />{{ g.name }}
        </button>
      </div>

      <div class="xtable gifts" role="table" aria-label="מתנות לפי אורח">
        <div class="xrow xhead" role="row">
          <span role="columnheader">אורח/ים</span>
          <span role="columnheader">קבוצה</span>
          <span role="columnheader">אמצעי</span>
          <span role="columnheader">סטטוס</span>
          <span role="columnheader">תאריך</span>
          <span role="columnheader" class="r">סכום</span>
          <span role="columnheader"><span class="sr">פעולות</span></span>
        </div>
        <div
          v-for="r in shown"
          :key="r.guestId"
          class="xrow clickable"
          role="row"
          tabindex="0"
          @click="$emit('edit-gift-row', r)"
          @keydown.enter="$emit('edit-gift-row', r)"
        >
          <span class="c name" role="cell">
            <b>{{ r.name }}</b>
            <small>{{ r.heads }} {{ r.heads === 1 ? "אורח" : "אורחים" }}</small>
          </span>
          <span class="c" data-l="קבוצה" role="cell">
            <i class="dot" :style="{ background: r.groupColor }" />{{ r.groupName }}
          </span>
          <span class="c" data-l="אמצעי" role="cell">{{
            r.status === "none" ? "—" : KIND_LABELS[r.kind] || r.kind
          }}</span>
          <span class="c" data-l="סטטוס" role="cell">
            <span :class="'st st-' + giftStClass(r.status)">{{ giftStLabel(r.status) }}</span>
          </span>
          <span class="c" data-l="תאריך" role="cell">{{ fdate(r.date) }}</span>
          <span class="c r" data-l="סכום" role="cell">
            <template v-if="r.status === 'none'">—</template>
            <span v-else :class="{ 'est-amt': r.status === 'expected' }"
              ><IlsText :value="r.amt"
            /></span>
          </span>
          <span class="c act" role="cell">
            <button
              v-if="r.status === 'check_pending' && r.giftId"
              type="button"
              class="btn btn-ghost btn-sm"
              @click.stop="$emit('deposit', r.giftId)"
            >
              סימון כהופקד
            </button>
            <button
              v-else
              type="button"
              class="icon-btn"
              :aria-label="'עריכה: ' + r.name"
              @click.stop="$emit('edit-gift-row', r)"
            >
              <span v-html="ICONS.edit" />
            </button>
          </span>
        </div>
      </div>
      <div v-if="filtered.length > limit" class="more">
        <button type="button" class="btn btn-ghost" @click="limit += 12">
          הצגת עוד {{ Math.min(12, filtered.length - limit) }} מתוך
          {{ filtered.length - limit }}
        </button>
      </div>
      <p v-if="!filtered.length" class="empty">לא נמצאו מתנות לסינון הזה.</p>
    </section>

    <p class="foot-note">
      <span v-html="ICONS.info" />
      SnapShare לא מחזיקה ולא מעבירה כסף. הסכומים נרשמים ידנית. כל אורח נשאר מקושר לרשימת האורחים
      וההושבה.
    </p>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, ref, watch } from "vue";
import type { CrmGuest, GuestGroup } from "@/helpers/seating/types";
import type { BudgetStateResponse } from "@/helpers/budget/types";
import { GIFT_STATUS_LABELS, KIND_LABELS } from "@/helpers/budget/types";
import { eventPassed, fdate, totals } from "@/helpers/budget/money";
import { GIFT_PARTIC, ICONS } from "@/helpers/budget/constants";
import {
  buildIncomeRows,
  incomeByGroup,
  incomeByKind,
  incomeTotals,
} from "@/helpers/budget/incomeModel";
import IlsText from "@/helpers/budget/IlsText.vue";
import BudgetKindStack from "./charts/BudgetKindStack.vue";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

const ISTAT: Record<string, [string, string]> = {
  received: ["paid", "התקבל"],
  check_pending: ["soon", "צ׳ק להפקדה"],
  expected: ["up", "צפוי"],
  none: ["idea", "לא נמסר"],
};

export default defineComponent({
  name: "BudgetIncome",
  components: { DsSelect, IlsText, BudgetKindStack },
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
    guests: { type: Array as PropType<CrmGuest[]>, default: () => [] },
    groups: { type: Array as PropType<GuestGroup[]>, default: () => [] },
  },
  emits: ["add-gift", "edit-gift-row", "set-avg", "deposit"],
  setup(props) {
    const q = ref("");
    const kind = ref("all");
    const status = ref("all");
    const group = ref("all");
    const limit = ref(12);
    watch([q, kind, status, group], () => {
      limit.value = 12;
    });

    const rows = computed(() => buildIncomeRows(props.state, props.guests, props.groups));
    const inc = computed(() => incomeTotals(rows.value));
    const after = computed(() => eventPassed(props.state.event.starts_at));
    const cost = computed(() => totals(props.state).expected);
    const cover = computed(() =>
      Math.round((inc.value.total / Math.max(cost.value, 1)) * 100)
    );
    const groupBars = computed(() => incomeByGroup(rows.value));
    const gmax = computed(() => Math.max(...groupBars.value.map((x) => x.rec + x.exp), 1));
    const kindBars = computed(() => incomeByKind(rows.value));
    const kindOptions = computed(() => {
      const o: Record<string, string> = {};
      for (const k of ["check", "bit", "paybox", "cash", "transfer"]) {
        o[k] = KIND_LABELS[k];
      }
      return o;
    });
    const filtered = computed(() => {
      const qq = q.value.trim();
      return rows.value.filter((r) => {
        if (group.value !== "all" && String(r.groupId) !== group.value) return false;
        if (kind.value !== "all" && r.kind !== kind.value) return false;
        if (status.value !== "all" && r.status !== status.value) return false;
        if (qq && !r.name.includes(qq)) return false;
        return true;
      });
    });
    const shown = computed(() => filtered.value.slice(0, limit.value));
    const giftStClass = (s: string) => ISTAT[s]?.[0] || "up";
    const giftStLabel = (s: string) => ISTAT[s]?.[1] || s;

    return {
      q,
      kind,
      status,
      group,
      limit,
      rows,
      inc,
      after,
      cost,
      cover,
      groupBars,
      gmax,
      kindBars,
      kindOptions,
      filtered,
      shown,
      giftStClass,
      giftStLabel,
      fdate,
      GIFT_PARTIC,
      KIND_LABELS,
      GIFT_STATUS_LABELS,
      ICONS,
    };
  },
});
</script>
