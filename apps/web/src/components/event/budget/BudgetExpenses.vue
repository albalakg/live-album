<template>
  <div class="ex">
    <div class="toolbar">
      <div class="search">
        <label class="sr" for="exp-q">חיפוש הוצאה</label>
        <input id="exp-q" v-model="query" type="search" placeholder="חיפוש הוצאה או ספק" />
      </div>
      <div class="sel">
        <label class="sr" for="exp-st">סטטוס</label>
        <DsSelect id="exp-st" v-model="status">
          <option value="">כל הסטטוסים</option>
          <option v-for="(label, key) in STATUS_LABELS" :key="key" :value="key">{{ label }}</option>
        </DsSelect>
      </div>
      <button type="button" class="btn btn-ghost" @click="$emit('add-category')">
        <span v-html="ICONS.plus" />קטגוריה חדשה
      </button>
      <button type="button" class="btn btn-ghost" @click="$emit('goto-templates')">החלת תבנית</button>
    </div>

    <div class="chips" role="group" aria-label="סינון לפי קטגוריה">
      <button
        type="button"
        class="chip"
        :class="{ on: catFilter === 'all' }"
        :aria-pressed="catFilter === 'all'"
        @click="catFilter = 'all'"
      >
        הכל
      </button>
      <button
        v-for="c in state.categories"
        :key="c.id"
        type="button"
        class="chip"
        :class="{ on: catFilter === String(c.id) }"
        :aria-pressed="catFilter === String(c.id)"
        @click="catFilter = String(c.id)"
      >
        <i class="dot" :style="{ background: c.color }" />{{ c.name }}
      </button>
    </div>

    <section
      v-for="group in groups"
      :key="String(group.id)"
      class="card cat-card"
      :style="{ '--cc': group.color }"
    >
      <button
        type="button"
        class="cat-head"
        :aria-expanded="!collapsed.has(String(group.id))"
        @click="toggle(String(group.id))"
      >
        <i class="dot big" :style="{ background: group.color }" />
        <span class="cat-t">{{ group.name }}</span>
        <span class="cat-s">{{ group.expenses.length }} פריטים</span>
        <span class="cat-n"
          >צפוי <IlsText :value="group.expected" />
          <small>מתוכנן <IlsText :value="group.planned" /></small
        ></span>
        <span v-if="!group.reserve && group.expected > group.planned" class="tag tag-bad">
          <span v-html="ICONS.warn" />+{{ Math.round(group.expected - group.planned).toLocaleString("he-IL") }}
        </span>
        <span v-html="ICONS.chev" />
      </button>
      <template v-if="!collapsed.has(String(group.id))">
        <div class="xtable" role="table" :aria-label="group.name">
          <div class="xrow xhead" role="row">
            <span role="columnheader">הוצאה</span>
            <span role="columnheader">סטטוס</span>
            <span role="columnheader" class="r">מתוכנן</span>
            <span role="columnheader" class="r">הצעה</span>
            <span role="columnheader" class="r">סגור</span>
            <span role="columnheader" class="r">שולם</span>
            <span role="columnheader" class="r">יתרה</span>
            <span role="columnheader"><span class="sr">פעולות</span></span>
          </div>
          <div
            v-for="e in group.expenses"
            :key="e.id"
            class="xrow clickable"
            role="row"
            tabindex="0"
            @click="$emit('edit', e)"
            @keydown.enter="$emit('edit', e)"
          >
            <span class="c name" role="cell">
              <b>{{ e.title }}</b>
              <small>
                {{ e.vendor_name || "ללא ספק" }}
                <template v-if="e.mode === 'per_head' && e.qty != null && e.unit_price != null">
                  · {{ e.qty }} × {{ e.unit_price.toLocaleString("he-IL") }} ₪
                </template>
                <template v-if="nextPay(e) && !e.reserve">
                  · תשלום הבא {{ fdate(nextPay(e)!.due_date) }}
                </template>
              </small>
            </span>
            <span class="c" data-l="סטטוס" role="cell">
              <span :class="'st st-' + e.status">{{ STATUS_LABELS[e.status] }}</span>
            </span>
            <span class="c r" data-l="מתוכנן" role="cell"><IlsText :value="e.planned || 0" /></span>
            <span class="c r" data-l="הצעה" role="cell">{{
              e.quote != null ? "" : "—"
            }}<IlsText v-if="e.quote != null" :value="e.quote" /></span>
            <span class="c r" data-l="סגור" role="cell">{{
              e.agreed != null ? "" : "—"
            }}<IlsText v-if="e.agreed != null" :value="e.agreed" /></span>
            <span class="c r" data-l="שולם" role="cell">{{
              e.paid ? "" : "—"
            }}<IlsText v-if="e.paid" :value="e.paid" /></span>
            <span class="c r" data-l="יתרה" role="cell">{{
              bal(e) == null ? "—" : ""
            }}<IlsText v-if="bal(e) != null" :value="bal(e)!" /></span>
            <span class="c act" role="cell">
              <button
                type="button"
                class="icon-btn"
                :aria-label="'עריכה: ' + e.title"
                @click.stop="$emit('edit', e)"
              >
                <span v-html="ICONS.edit" />
              </button>
            </span>
          </div>
          <p v-if="!group.expenses.length" class="empty">
            אין פריטים.
            <button type="button" class="link-btn" @click="$emit('add', group.id)">
              להוסיף הוצאה
            </button>
          </p>
        </div>
        <div class="cat-foot">
          <button type="button" class="link-btn" @click="$emit('add', group.id)">
            <span v-html="ICONS.plus" />הוספת הוצאה לקטגוריה
          </button>
        </div>
      </template>
    </section>
    <div v-if="!groups.length && !state.expenses.length" class="empty card">
      <p>אין עדיין הוצאות בתקציב.</p>
      <div class="empty-cta">
        <button type="button" class="btn btn-dark btn-sm" @click="$emit('add')">
          <span v-html="ICONS.plus" />הוספת הוצאה
        </button>
        <button type="button" class="btn btn-ghost btn-sm" @click="$emit('goto-templates')">
          החלת תבנית
        </button>
      </div>
    </div>
    <p v-else-if="!groups.length" class="empty card">לא נמצאו הוצאות. נסו לנקות את הסינון.</p>

    <div v-if="state.expenses.length" class="save-as-tpl">
      <button type="button" class="btn btn-ghost" @click="$emit('save-mine')">
        שמירת התקציב הזה כתבנית לאירועים הבאים
      </button>
      <p class="hint">
        השמירה מעתיקה את התקציב הנוכחי (קטגוריות, סכומים, אורחים) לשימוש באירוע אחר, ולא משנה אותו.
        ״החלת תבנית״ עושה את ההפך: ממלאת את האירוע הזה מתבנית.
      </p>
    </div>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, reactive, ref } from "vue";
import type { BudgetExpense, BudgetStateResponse } from "@/helpers/budget/types";
import { STATUS_LABELS } from "@/helpers/budget/types";
import { expectedOf, fdate, paidOf } from "@/helpers/budget/money";
import { ICONS } from "@/helpers/budget/constants";
import IlsText from "@/helpers/budget/IlsText.vue";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

export default defineComponent({
  name: "BudgetExpenses",
  components: { DsSelect, IlsText },
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
  },
  emits: ["add", "edit", "goto-templates", "add-category", "save-mine"],
  setup(props) {
    const query = ref("");
    const status = ref("");
    const catFilter = ref("all");
    const collapsed = reactive(new Set<string>());
    const toggle = (id: string) => {
      if (collapsed.has(id)) collapsed.delete(id);
      else collapsed.add(id);
    };
    const filtered = computed(() => {
      const q = query.value.trim().toLowerCase();
      return props.state.expenses.filter((e) => {
        if (status.value && e.status !== status.value) return false;
        if (catFilter.value !== "all" && String(e.category_id) !== catFilter.value) return false;
        if (!q) return true;
        return (
          e.title.toLowerCase().includes(q) || (e.vendor_name || "").toLowerCase().includes(q)
        );
      });
    });
    const groups = computed(() => {
      const byCat = new Map<
        number | "none",
        {
          id: number | "none";
          name: string;
          color: string;
          expenses: BudgetExpense[];
          expected: number;
          planned: number;
          reserve: boolean;
        }
      >();
      for (const c of props.state.categories) {
        if (catFilter.value !== "all" && String(c.id) !== catFilter.value) continue;
        byCat.set(c.id, {
          id: c.id,
          name: c.name,
          color: c.color,
          expenses: [],
          expected: 0,
          planned: 0,
          reserve: false,
        });
      }
      for (const e of filtered.value) {
        const key = e.category_id ?? "none";
        if (catFilter.value !== "all" && String(key) !== catFilter.value) continue;
        if (!byCat.has(key)) {
          byCat.set(key, {
            id: key,
            name: "ללא קטגוריה",
            color: "#5e564e",
            expenses: [],
            expected: 0,
            planned: 0,
            reserve: false,
          });
        }
        const g = byCat.get(key)!;
        g.expenses.push(e);
        g.planned += Number(e.planned || 0);
        if (e.reserve) g.reserve = true;
        else g.expected += expectedOf(e);
      }
      return Array.from(byCat.values()).filter(
        (g) => g.expenses.length || (!query.value && !status.value)
      );
    });
    const nextPay = (e: BudgetExpense) =>
      e.payments
        .filter((p) => !p.is_paid)
        .sort((a, b) => (a.due_date || "").localeCompare(b.due_date || ""))[0] || null;
    const bal = (e: BudgetExpense) => {
      if (e.status === "idea" || e.status === "quoted") return null;
      return expectedOf(e) - paidOf(e);
    };
    return {
      query,
      status,
      catFilter,
      collapsed,
      toggle,
      groups,
      nextPay,
      bal,
      fdate,
      STATUS_LABELS,
      ICONS,
    };
  },
});
</script>
