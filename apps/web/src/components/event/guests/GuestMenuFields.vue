<template>
  <fieldset class="menu-fields">
    <legend class="gs-label">ילדים ותפריט</legend>
    <p v-if="legacyMeal && !hasAny" class="legacy">
      תשובה ישנה מהשאלון: <b>{{ legacyMeal }}</b>. אפשר להזין כאן מספרים, והתשובה הישנה נשמרת בצד.
    </p>
    <div class="counts">
      <div v-for="f in fields" :key="f.key" class="cnt">
        <span class="cnt-label" :id="'gm-' + f.key">{{ f.label }}</span>
        <small v-if="f.hint">{{ f.hint }}</small>
        <div class="stepper" role="group" :aria-labelledby="'gm-' + f.key">
          <button type="button" class="gs-btn gs-btn-sm gs-icon-btn" :aria-label="'פחות ' + f.label" :disabled="value[f.key] <= 0" @click="step(f.key, -1)">−</button>
          <span aria-live="polite">{{ value[f.key] }}</span>
          <button type="button" class="gs-btn gs-btn-sm gs-icon-btn" :aria-label="'יותר ' + f.label" :disabled="value[f.key] >= max(f.key)" @click="step(f.key, 1)">+</button>
        </div>
      </div>
    </div>
    <p class="sum" aria-live="polite">
      מתוך {{ party }} מגיעים: {{ regular }} רגילים<span v-if="value.vegetarian_count">, {{ value.vegetarian_count }} צמחוניים</span
      ><span v-if="value.vegan_count">, {{ value.vegan_count }} טבעוניים</span><span v-if="value.kids_count"> · מתוכם {{ value.kids_count === 1 ? "ילד אחד" : value.kids_count + " ילדים" }}</span>
    </p>
    <div class="gs-field alg">
      <label class="gs-label" for="ge-allergies">אלרגיות והגבלות <span class="opt">(רשות)</span></label>
      <input id="ge-allergies" v-model="allergiesModel" class="gs-input" maxlength="200" autocomplete="off" placeholder="למשל: בוטנים, ללא גלוטן, כשר למהדרין" />
    </div>
  </fieldset>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";

export interface MenuValue {
  kids_count: number;
  vegetarian_count: number;
  vegan_count: number;
  allergies: string;
}
type CountKey = "kids_count" | "vegetarian_count" | "vegan_count";

/** Kids / vegetarian / vegan steppers + allergies for one invitation. Counts sit inside the party size and are clamped to it. */
export default defineComponent({
  name: "GuestMenuFields",
  props: {
    value: { type: Object as PropType<MenuValue>, required: true },
    party: { type: Number, required: true },
    legacyMeal: { type: String as PropType<string | null>, default: null },
  },
  emits: ["update"],
  data() {
    return {
      fields: [
        { key: "kids_count" as CountKey, label: "ילדים", hint: "" },
        { key: "vegetarian_count" as CountKey, label: "צמחוניים", hint: "" },
        { key: "vegan_count" as CountKey, label: "טבעוניים", hint: "" },
      ],
    };
  },
  computed: {
    regular(): number {
      return Math.max(0, this.party - this.value.vegetarian_count - this.value.vegan_count);
    },
    hasAny(): boolean {
      return this.value.kids_count > 0 || this.value.vegetarian_count > 0 || this.value.vegan_count > 0 || !!this.value.allergies;
    },
    allergiesModel: {
      get(): string {
        return this.value.allergies;
      },
      set(v: string) {
        this.$emit("update", { ...this.value, allergies: v });
      },
    },
  },
  methods: {
    max(key: CountKey): number {
      if (key === "vegan_count") return Math.max(0, this.party - this.value.vegetarian_count);
      return this.party;
    },
    step(key: CountKey, d: number) {
      const next = Math.max(0, Math.min(this.max(key), this.value[key] + d));
      this.$emit("update", { ...this.value, [key]: next });
    },
  },
});
</script>

<style lang="scss" scoped>
.menu-fields {
  border: 1px solid rgba(22, 19, 16, 0.11);
  border-radius: 14px;
  padding: 10px 12px 12px;
  margin: 0 0 14px;
  min-width: 0;
  background: #fbf7f0;
  legend {
    padding: 0 6px;
  }
}
.legacy {
  margin: 0 0 8px;
  font-size: 12.5px;
  color: #5c4210;
  background: #f6ecd2;
  border-radius: 10px;
  padding: 6px 10px;
}
.counts {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
}
.cnt-label {
  display: block;
  font-size: 12.5px;
  font-weight: 800;
  color: #161310;
  margin-bottom: 4px;
}
.stepper {
  display: flex;
  align-items: center;
  justify-content: space-between;
  height: 38px;
  border: 1px solid rgba(22, 19, 16, 0.11);
  border-radius: 12px;
  padding: 0 3px;
  background: #fffcfa;
  span {
    font-weight: 800;
    font-size: 16px;
    color: #161310;
  }
}
.sum {
  margin: 8px 0 10px;
  font-size: 12.5px;
  color: #4a443d;
}
.alg {
  margin-bottom: 0;
}
.opt {
  font-weight: 500;
  color: #5e564e;
}
</style>
