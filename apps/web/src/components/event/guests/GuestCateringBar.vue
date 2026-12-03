<template>
  <section class="cater gs-card" aria-label="סיכום קייטרינג">
    <div class="cater-head">
      <h2>
        קייטרינג <small>{{ scope === "confirmed" ? "לפי מי שאישר הגעה" : "לפי מי שאישר, ממתין או אולי" }}</small>
      </h2>
      <div class="seg2" role="group" aria-label="מי נספר">
        <button type="button" :aria-pressed="scope === 'confirmed'" @click="$emit('update:scope', 'confirmed')">מגיעים בלבד</button>
        <button type="button" :aria-pressed="scope === 'all'" @click="$emit('update:scope', 'all')">כולל ממתינים ואולי</button>
      </div>
    </div>
    <div class="cater-grid">
      <div class="ct plain">
        <strong>{{ totals.people }}</strong>
        <span>אנשים</span>
      </div>
      <button v-for="c in cards" :key="c.key" type="button" class="ct" :class="c.cls" :aria-pressed="active === c.filter" @click="$emit('pick', c.filter)">
        <strong>{{ c.value }}</strong>
        <span>{{ c.label }}</span>
      </button>
      <div class="ct plain">
        <strong>{{ totals.regular }}</strong>
        <span>מנות רגילות</span>
      </div>
    </div>
    <p v-if="totals.missing" class="cater-note">
      אצל {{ totals.missing }} הזמנות שאישרו הגעה חסר מידע על תפריט.
      <button type="button" class="link" :aria-pressed="active === 'missing'" @click="$emit('pick', 'missing')">הצגה בטבלה</button>
    </p>
  </section>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import { CateringScope, CateringTotals, MenuFilter, cateringTotals } from "@/helpers/seating/catering";
import { CrmGuest } from "@/helpers/seating/types";

export default defineComponent({
  name: "GuestCateringBar",
  props: {
    guests: { type: Array as PropType<CrmGuest[]>, required: true },
    scope: { type: String as PropType<CateringScope>, required: true },
    active: { type: String as PropType<MenuFilter>, default: "all" },
  },
  emits: ["update:scope", "pick"],
  computed: {
    totals(): CateringTotals {
      return cateringTotals(this.guests, this.scope);
    },
    cards(): { key: string; filter: MenuFilter; cls: string; value: number; label: string }[] {
      const t = this.totals;
      return [
        { key: "kids", filter: "kids", cls: "kids", value: t.kids, label: "ילדים" },
        { key: "veg", filter: "veg", cls: "veg", value: t.vegetarian, label: "צמחוני" },
        { key: "vegan", filter: "vegan", cls: "vegan", value: t.vegan, label: "טבעוני" },
        { key: "alg", filter: "allergy", cls: "alg", value: t.allergyGuests, label: "הזמנות עם אלרגיה" },
      ];
    },
  },
});
</script>

<style lang="scss" scoped>
.cater {
  padding: 14px 16px;
  margin-bottom: 12px;
  border-color: #c9a36a;
}
.cater-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 10px;
  h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 900;
    small {
      font-weight: 500;
      color: #5e564e;
      font-size: 12px;
      margin-inline-start: 6px;
    }
  }
}
.seg2 {
  display: inline-flex;
  background: #e8e0d4;
  border-radius: 999px;
  padding: 3px;
  gap: 2px;
  button {
    height: 30px;
    border: 0;
    border-radius: 999px;
    padding: 0 12px;
    background: transparent;
    color: #161310;
    font: inherit;
    font-weight: 700;
    font-size: 12.5px;
    cursor: pointer;
    &:hover {
      background: #f1e8da;
    }
    &:focus-visible {
      outline: 2px solid #c9a36a;
      outline-offset: 1px;
    }
    &[aria-pressed="true"] {
      background: #12100e;
      color: #f3eee6;
    }
  }
}
.cater-grid {
  display: grid;
  grid-template-columns: repeat(6, 1fr);
  gap: 8px;
}
.ct {
  display: block;
  width: 100%;
  border: 1px solid rgba(22, 19, 16, 0.11);
  background: #f7f1e8;
  border-radius: 14px;
  padding: 10px 12px;
  text-align: start;
  font: inherit;
  color: #161310;
  cursor: pointer;
  strong {
    display: block;
    font-size: 22px;
    font-weight: 900;
    line-height: 1.1;
  }
  span {
    font-size: 12px;
    color: #4a443d;
    font-weight: 600;
  }
  &.plain {
    cursor: default;
  }
  &.kids strong { color: #1f3b78; }
  &.veg strong { color: #14502f; }
  &.vegan strong { color: #0d4527; }
  &.alg strong { color: #7d1a25; }
  &:not(.plain):not([aria-pressed="true"]):hover {
    background: #f1e8da;
  }
  &:focus-visible {
    outline: 2px solid #c9a36a;
    outline-offset: 2px;
  }
  &[aria-pressed="true"] {
    background: #12100e;
    border-color: #12100e;
    strong,
    span {
      color: #f3eee6;
    }
  }
}
.cater-note {
  margin: 8px 0 0;
  font-size: 12px;
  color: #5e564e;
}
.link {
  border: 0;
  background: none;
  padding: 0;
  font: inherit;
  font-weight: 800;
  color: #6b4b1d;
  text-decoration: underline;
  cursor: pointer;
  &:hover {
    color: #161310;
  }
  &:focus-visible {
    outline: 2px solid #c9a36a;
    outline-offset: 2px;
  }
  &[aria-pressed="true"] {
    color: #161310;
  }
}
@media (max-width: 1100px) {
  .cater-grid {
    grid-template-columns: repeat(3, 1fr);
  }
}
@media (max-width: 600px) {
  .cater-grid {
    grid-template-columns: repeat(2, 1fr);
  }
  .seg2 {
    width: 100%;
    button {
      flex: 1;
    }
  }
}
</style>
