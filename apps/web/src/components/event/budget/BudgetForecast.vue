<template>
  <div class="fc">
    <div class="grid-fc">
      <section class="card">
        <h2>הנחות</h2>
        <div class="presets" role="group" aria-label="תרחישים">
          <button
            v-for="p in presets"
            :key="p.id"
            type="button"
            class="chip"
            :class="{ on: preset === p.id }"
            @click="applyPreset(p.id)"
          >
            {{ p.label }}
          </button>
        </div>
        <div class="sl">
          <label for="fc-g">אורחים שיגיעו</label>
          <div class="sl-row">
            <input id="fc-g" v-model.number="guests" type="range" min="80" max="320" step="5" />
            <output for="fc-g">{{ guests }}</output>
          </div>
        </div>
        <div class="sl">
          <label for="fc-a">מתנה ממוצעת לזוג</label>
          <div class="sl-row">
            <input id="fc-a" v-model.number="avgGift" type="range" min="300" max="2000" step="50" />
            <output for="fc-a">{{ avgGift.toLocaleString("he-IL") }} ₪</output>
          </div>
        </div>
        <div class="sl">
          <label for="fc-p">אחוז הזוגות שמביאים מתנה</label>
          <div class="sl-row">
            <input id="fc-p" v-model.number="participation" type="range" min="70" max="100" step="1" />
            <output for="fc-p">{{ participation }}%</output>
          </div>
        </div>
        <p class="hint">
          ברירת המחדל: {{ guestsExp }} אורחים צפויים, וממוצע משוקלל של קבוצות המוזמנים. בממוצע
          {{ modelBase.avgHeads.toFixed(1) }} אורחים לזוג. המחיר למנה ({{
            Math.round(modelBase.unit).toLocaleString("he-IL")
          }}
          ₪) ממשיך להתחייב לפי המינימום בחוזה.
        </p>
        <button type="button" class="btn btn-ghost btn-sm" @click="save">שמור העדפות</button>
      </section>

      <section class="card res">
        <h2>התוצאה</h2>
        <div class="res-grid">
          <div>
            <p class="k-l">הכנסות מתנות</p>
            <p class="k-v"><IlsText :value="result.inc" /></p>
          </div>
          <div>
            <p class="k-l">עלויות</p>
            <p class="k-v"><IlsText :value="result.cost" /></p>
            <p class="k-s">
              קבועות <IlsText :value="modelBase.fixed" /> + מנות
              <IlsText :value="modelBase.unit * Math.max(guests, modelBase.minB)" />
            </p>
          </div>
          <div class="big" :class="result.net >= 0 ? 'pos' : 'neg'">
            <p class="k-l">{{ result.net >= 0 ? "עודף" : "חסר" }}</p>
            <p class="k-v">
              <span v-html="result.net >= 0 ? ICONS.check : ICONS.warn" />
              <IlsText :value="Math.abs(result.net)" />
            </p>
            <p class="k-s">{{ result.net >= 0 ? "אחרי כל ההוצאות" : "ייצא מהכיס" }}</p>
          </div>
        </div>
        <ul class="facts">
          <li>
            <span v-html="ICONS.info" />
            כדי לא להפסיד, צריך מתנה ממוצעת של
            <b>{{ Math.round(needGift).toLocaleString("he-IL") }} ₪</b> לזוג, עם {{ guests }}
            אורחים.
          </li>
          <li><span v-html="ICONS.info" />{{ beTxt }}</li>
          <li>
            <span v-html="ICONS.info" />
            עלות לאורח:
            <b>{{ Math.round(result.cost / guests).toLocaleString("he-IL") }} ₪</b> · מתנה לאורח:
            <b>{{ Math.round(result.inc / guests).toLocaleString("he-IL") }} ₪</b>.
          </li>
          <li v-if="modelBase.reserve">
            <span v-html="ICONS.info" />
            בלי כרית הביטחון ({{ Math.round(modelBase.reserve).toLocaleString("he-IL") }} ₪). עם
            הכרית המאזן
            {{ result.net - modelBase.reserve >= 0 ? "עדיין עודף של " : "חסר " }}
            <b
              >{{
                Math.round(Math.abs(result.net - modelBase.reserve)).toLocaleString("he-IL")
              }}
              ₪</b
            >.
          </li>
        </ul>
      </section>
    </div>

    <section class="card">
      <h2>מאזן לפי מספר אורחים</h2>
      <p class="hint">
        שלושה תרחישים של מתנה ממוצעת. הקו האפור הוא נקודת האיזון, והנקודה היא ההנחות שלכם.
      </p>
      <BudgetForecastChart
        :model="modelBase"
        :guests="guests"
        :gift="avgGift"
        :partic="participation"
      />
    </section>
    <p class="foot-note">
      <span v-html="ICONS.info" />
      התחזית מחשבת הוצאות מהסעיפים שהוזנו בלשונית ההוצאות. אין בה ייעוץ פיננסי.
    </p>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, ref, watch } from "vue";
import type { BudgetStateResponse } from "@/helpers/budget/types";
import { fcModel, fcNet, guestsExpected } from "@/helpers/budget/money";
import { ICONS } from "@/helpers/budget/constants";
import IlsText from "@/helpers/budget/IlsText.vue";
import BudgetForecastChart from "./charts/BudgetForecastChart.vue";

export default defineComponent({
  name: "BudgetForecast",
  components: { IlsText, BudgetForecastChart },
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
    avgHeads: { type: Number, default: 2 },
    weightedGift: { type: Number, default: 1000 },
  },
  emits: ["save"],
  setup(props, { emit }) {
    const fc = props.state.budget.forecast || {};
    const guestsExp = computed(() => guestsExpected(props.state));
    const guests = ref(fc.guests ?? guestsExp.value);
    const avgGift = ref(fc.avg_gift ?? props.weightedGift);
    const participation = ref(fc.participation_pct ?? 93);
    const preset = ref(fc.preset || "expected");
    const presets = [
      { id: "conservative", label: "שמרני" },
      { id: "expected", label: "צפוי" },
      { id: "optimistic", label: "אופטימי" },
    ];
    const modelBase = computed(() =>
      fcModel(props.state, props.avgHeads, props.weightedGift)
    );
    const applyPreset = (id: string) => {
      preset.value = id;
      const baseG = guestsExp.value;
      const baseGift = modelBase.value.wAvg || avgGift.value;
      if (id === "conservative") {
        guests.value = Math.round((baseG * 0.9) / 5) * 5;
        avgGift.value = Math.round((baseGift * 0.8) / 50) * 50;
        participation.value = 80;
      } else if (id === "optimistic") {
        guests.value = Math.round((baseG * 1.05) / 5) * 5;
        avgGift.value = Math.round((baseGift * 1.2) / 50) * 50;
        participation.value = 97;
      } else {
        guests.value = baseG;
        avgGift.value = Math.round(baseGift / 50) * 50;
        participation.value = 93;
      }
    };
    const result = computed(() =>
      fcNet(modelBase.value, guests.value, avgGift.value, participation.value)
    );
    const needGift = computed(() => {
      const parties = guests.value / Math.max(modelBase.value.avgHeads, 0.5);
      return Math.ceil(result.value.cost / (parties * (participation.value / 100)) / 50) * 50;
    });
    const beTxt = computed(() => {
      let be: number | null = null;
      for (let g = 40; g <= 600; g++) {
        if (fcNet(modelBase.value, g, avgGift.value, participation.value).net >= 0) {
          be = g;
          break;
        }
      }
      if (be == null)
        return "במתנה הממוצעת הזאת אין נקודת איזון: כל אורח נוסף עולה יותר ממה שהוא מביא.";
      if (be > 500) return "צריך יותר מ-500 אורחים כדי לצאת באיזון.";
      return (
        "באיזון מ-" +
        be +
        " אורחים" +
        (be < modelBase.value.minB ? " (המינימום בחוזה " + modelBase.value.minB + " אורחים)" : "") +
        "."
      );
    });
    const save = () =>
      emit("save", {
        guests: guests.value,
        avg_gift: avgGift.value,
        participation_pct: participation.value,
        preset: preset.value,
      });
    watch(
      () => props.state.budget.forecast,
      (v) => {
        if (!v) return;
        if (v.guests != null) guests.value = v.guests;
        if (v.avg_gift != null) avgGift.value = v.avg_gift;
        if (v.participation_pct != null) participation.value = v.participation_pct;
        if (v.preset) preset.value = v.preset;
      }
    );
    watch(
      () => props.weightedGift,
      (v) => {
        if (props.state.budget.forecast?.avg_gift == null) avgGift.value = v;
      }
    );
    return {
      guests,
      avgGift,
      participation,
      preset,
      presets,
      applyPreset,
      modelBase,
      result,
      needGift,
      beTxt,
      guestsExp,
      save,
      ICONS,
    };
  },
});
</script>
