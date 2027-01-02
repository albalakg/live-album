<template>
  <div class="tpl">
    <BudgetMyTemplates
      :items="myTemplates"
      :busy="busy"
      @apply="$emit('apply-mine', $event)"
      @remove="$emit('remove-mine', $event)"
    />

    <div class="tcards" role="group" aria-label="סוג אירוע">
      <button
        v-for="t in templates"
        :key="t.event_type"
        type="button"
        class="tcard"
        :class="{ on: type === t.event_type }"
        :aria-pressed="type === t.event_type"
        @click="type = t.event_type"
      >
        <span class="t-ic" aria-hidden="true" v-html="iconFor(t)" />
        <b>{{ t.name }}</b>
        <small>{{ t.items.length }} סעיפים · {{ t.default_guests }} אורחים</small>
      </button>
    </div>

    <div class="tctl">
      <div class="seg-ctl" role="group" aria-label="רמת תקציב">
        <button
          v-for="x in tiers"
          :key="x[0]"
          type="button"
          :class="{ on: tier === x[0] }"
          :aria-pressed="tier === x[0]"
          @click="setTier(x[0])"
        >
          {{ x[1] }}
        </button>
      </div>
      <label class="mini"
        ><span>אורחים</span>
        <input v-model.number="guests" type="number" inputmode="numeric" dir="ltr" min="10" max="800" />
      </label>
      <label class="mini"
        ><span>אזור (משפיע על מחיר המנה)</span>
        <DsSelect v-model="region">
          <option v-for="(r, key) in regions" :key="key" :value="key">{{ r.label }}</option>
        </DsSelect>
      </label>
    </div>

    <p class="hint apply-note">
      {{ budgetEmpty
        ? "לחיצה על ״החלת התבנית על האירוע״ תמלא את התקציב בסעיפים האלה כרעיונות, והכול יישאר ניתן לעריכה."
        : "בתקציב כבר יש סעיפים. אחרי הלחיצה תבחרו אם להחליף את הקיים או למזג (להוסיף בלי למחוק)." }}
      ״שמירה כתבנית שלי״ שומרת את התקציב הנוכחי של האירוע לשימוש באירוע הבא ולא משנה אותו.
    </p>

    <section class="card tsum">
      <div>
        <p class="k-l">סך התבנית</p>
        <p class="k-v"><IlsText :value="total" /></p>
        <p class="k-s">
          <IlsText :value="total / Math.max(guests, 1)" /> לאורח · {{ guests }} אורחים
        </p>
      </div>
      <div class="tact">
        <button type="button" class="btn btn-dark" :disabled="busy" @click="apply">
          החלת התבנית על האירוע
        </button>
        <button type="button" class="btn btn-ghost" @click="$emit('save-mine')">
          שמירה כתבנית שלי
        </button>
        <button type="button" class="btn btn-ghost" @click="reset">איפוס ערכים</button>
      </div>
    </section>

    <section class="card">
      <h2>{{ active?.name || "תבנית" }}: סעיפי התקציב</h2>
      <p class="hint">
        שנו כל ערך, והסכומים מתעדכנים. ההחלה על האירוע מוסיפה סעיפים כרעיונות, בלי למחוק או לשנות את
        מה שכבר הזנתם.
      </p>
      <div class="xtable ttable" role="table" aria-label="סעיפי התבנית">
        <div class="xrow xhead trow" role="row">
          <span role="columnheader">סעיף</span>
          <span role="columnheader" class="r">טווח בשוק</span>
          <span role="columnheader" class="r">הערך שלכם</span>
          <span role="columnheader" class="r">סה״כ</span>
        </div>
        <div v-for="row in rows" :key="row.key" class="xrow trow" role="row">
          <span class="c name" role="cell">
            <b>{{ row.title }}</b>
            <small
              >{{ row.category }}{{ row.notes ? " · " + row.notes : "" }}
              <template v-for="s in row.sources || []" :key="s">
                <a v-if="s !== 'E'" class="src" :href="'#src-' + s" @click.prevent="jumpSrc(s)">{{
                  s
                }}</a>
                <span v-else class="src src-est" title="הערכת מוק">הערכה</span>
              </template>
            </small>
          </span>
          <span class="c r" data-l="טווח בשוק" role="cell"
            ><bdi class="num">{{ rangeLabel(row) }}</bdi></span
          >
          <span class="c r" data-l="הערך שלכם" role="cell">
            <span class="vin">
              <input
                type="number"
                inputmode="numeric"
                dir="ltr"
                min="0"
                :value="overrides[row.key] ?? row.val"
                @change="setOver(row.key, ($event.target as HTMLInputElement).value)"
              />
              <i>{{ unitLabel(row.basis) }}</i>
            </span>
          </span>
          <span class="c r" data-l="סה״כ" role="cell"
            ><b><IlsText :value="row.tot" /></b
          ></span>
        </div>
      </div>
    </section>

    <div v-if="active?.totals && (active.totals as any[]).length" class="bench">
      <h3>לעומת מה שמפורסם</h3>
      <ul>
        <li v-for="(t, i) in (active.totals as any[])" :key="i">
          <span>{{ Array.isArray(t) ? t[0] : t.label }}</span>
          <b>{{ Array.isArray(t) ? t[1] : t.value }}</b>
        </li>
      </ul>
      <p v-if="active.guest_note" class="hint">{{ active.guest_note }}</p>
    </div>
    <p v-else-if="active?.guest_note" class="note card">{{ active.guest_note }}</p>

    <section class="card" id="sources">
      <h2>מקורות המחירים</h2>
      <p class="hint">
        טווחי שוק להמחשה ולתכנון ראשוני, לא מחירון ולא הצעת מחיר. שורות שמסומנות ״הערכה״ אין להן מקור.
      </p>
      <ol class="srcs">
        <li
          v-for="s in sources"
          :id="'src-' + s.id"
          :key="s.id"
          :class="{ flash: flashId === s.id }"
        >
          <b>{{ s.id }}</b>
          <a :href="s.url" target="_blank" rel="noopener noreferrer"
            >{{ s.label }}<span v-html="ICONS.ext"
          /></a>
        </li>
      </ol>
    </section>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, reactive, ref, watch } from "vue";
import type { BudgetStateResponse } from "@/helpers/budget/types";
import { EVENT_TYPE_ICON, ICONS, TPL_ICONS } from "@/helpers/budget/constants";
import IlsText from "@/helpers/budget/IlsText.vue";
import BudgetMyTemplates from "@/components/event/budget/BudgetMyTemplates.vue";
import type { MyTemplate } from "@/helpers/budget/myTemplates";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

export default defineComponent({
  name: "BudgetTemplates",
  components: { DsSelect, IlsText, BudgetMyTemplates },
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
    busy: { type: Boolean, default: false },
    myTemplates: { type: Array as PropType<MyTemplate[]>, default: () => [] },
  },
  emits: ["apply", "toast", "save-mine", "apply-mine", "remove-mine"],
  setup(props, { emit }) {
    const catalog = computed(() => props.state.templates);
    const templates = computed(() => catalog.value.templates || []);
    const budgetEmpty = computed(() => !props.state.expenses.length);
    const regions = computed(() => catalog.value.region_factors || {});
    const sources = computed(() => catalog.value.sources || []);
    const type = ref(
      props.state.budget.template_key ||
        props.state.event.event_type ||
        templates.value[0]?.event_type ||
        "wedding"
    );
    const tier = ref<"low" | "mid" | "high">("mid");
    const region = ref("center");
    const guests = ref(220);
    const overrides = reactive<Record<string, number>>({});
    const flashId = ref("");
    const tiers: ["low" | "mid" | "high", string][] = [
      ["low", "חסכוני"],
      ["mid", "ממוצע"],
      ["high", "יוקרתי"],
    ];

    const active = computed(
      () => templates.value.find((t) => t.event_type === type.value) || null
    );

    watch(
      active,
      (t) => {
        if (t) guests.value = t.default_guests;
      },
      { immediate: true }
    );

    const setTier = (t: "low" | "mid" | "high") => {
      tier.value = t;
      Object.keys(overrides).forEach((k) => delete overrides[k]);
    };
    const reset = () => {
      Object.keys(overrides).forEach((k) => delete overrides[k]);
    };

    const rows = computed(() => {
      const t = active.value;
      if (!t) return [];
      const rf = Number(regions.value[region.value]?.factor ?? 1);
      let sub = 0;
      const mapped = t.items.map((item) => {
        const base = Number(item[tier.value] || 0);
        const regional =
          item.basis === "head" && (item.key === "venue" || item.key === "food")
            ? Math.round((base * rf) / 5) * 5
            : base;
        const val = overrides[item.key] != null ? overrides[item.key] : regional;
        const tot = item.basis === "head" ? val * guests.value : item.basis === "fixed" ? val : 0;
        if (item.basis !== "pct") sub += tot;
        return { ...item, val, tot, regional };
      });
      return mapped.map((x) =>
        x.basis === "pct" ? { ...x, tot: Math.round((sub * x.val) / 100) } : x
      );
    });

    const total = computed(() => rows.value.reduce((a, x) => a + x.tot, 0));

    const rangeLabel = (row: { basis: string; low: number; high: number }) => {
      if (row.basis === "pct") return `${row.low}%–${row.high}%`;
      const unit = row.basis === "head" ? " לאורח" : " ₪";
      return `${row.low.toLocaleString("he-IL")}–${row.high.toLocaleString("he-IL")}${
        row.basis === "head" ? unit : row.basis === "fixed" ? " ₪" : unit
      }`;
    };
    const unitLabel = (b: string) => (b === "pct" ? "%" : b === "head" ? " ₪ למנה" : " ₪");
    const setOver = (key: string, value: string) => {
      overrides[key] = Number(value) || 0;
    };
    const iconFor = (t: { event_type: string; icon: string | null }) => {
      const key = t.icon || EVENT_TYPE_ICON[t.event_type] || "star";
      return TPL_ICONS[key] || TPL_ICONS.star;
    };
    const jumpSrc = (id: string) => {
      const el = document.getElementById("src-" + id);
      if (el) {
        el.scrollIntoView({ block: "center" });
        flashId.value = id;
        setTimeout(() => {
          flashId.value = "";
        }, 1800);
      }
    };
    const apply = () =>
      emit("apply", {
        type: type.value,
        tier: tier.value,
        region: region.value,
        guests: guests.value,
        overrides: { ...overrides },
      });

    watch(region, () => {
      Object.keys(overrides).forEach((k) => delete overrides[k]);
    });

    return {
      templates,
      budgetEmpty,
      regions,
      sources,
      type,
      tier,
      region,
      guests,
      overrides,
      flashId,
      tiers,
      active,
      rows,
      total,
      setTier,
      reset,
      rangeLabel,
      unitLabel,
      setOver,
      iconFor,
      jumpSrc,
      apply,
      ICONS,
    };
  },
});
</script>
