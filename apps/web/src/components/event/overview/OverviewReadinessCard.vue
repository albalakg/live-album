<template>
  <section class="ov2-card" aria-labelledby="ov2-ready-title">
    <div class="ov2-card__head">
      <h2 id="ov2-ready-title">{{ title }}</h2>
      <span v-if="items.length" class="ov2-pill">{{ doneCount }}/{{ items.length }} מוכנים</span>
    </div>
    <ul class="ov2-ready">
      <li v-for="item in items" :key="item.id">
        <span class="ov2-st" :class="item.done ? 'ov2-st--done' : 'ov2-st--todo'" aria-hidden="true">
          <svg v-if="item.done" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        </span>
        <span class="ov2-ready__copy">
          <span class="ov2-ready__name">{{ item.name }}</span>
          <span class="ov2-ready__desc">{{ item.desc }}</span>
        </span>
        <span v-if="item.done && !item.action" class="ov2-ready__state">הושלם</span>
        <router-link v-else-if="item.action" class="ov2-ready__act" :to="item.to">{{ item.action }} ←</router-link>
      </li>
    </ul>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";

export interface OverviewReadyItem {
  id: string;
  name: string;
  desc: string;
  done: boolean;
  action?: string;
  to: string;
}

export default defineComponent({
  name: "OverviewReadinessCard",
  props: {
    title: { type: String, default: "מוכנות לאירוע" },
    items: { type: Array as PropType<OverviewReadyItem[]>, default: () => [] },
  },
  computed: {
    doneCount(): number {
      return this.items.filter((i) => i.done).length;
    },
  },
});
</script>

<style lang="scss" scoped>
.ov2-card {
  background: #fffcfa;
  border: 1px solid rgba(22, 19, 16, 0.05);
  border-radius: 22px;
  box-shadow: 0 6px 20px rgba(18, 16, 14, 0.06);
  padding: 20px 22px;
  min-width: 0;
}
.ov2-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 14px;
}
.ov2-card__head h2 {
  margin: 0;
  font-size: 1.08rem;
  font-weight: 900;
  color: #161310;
}
.ov2-pill {
  display: inline-flex;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 0.76rem;
  font-weight: 800;
  background: #efe9df;
  color: #4a433c;
  white-space: nowrap;
}
.ov2-ready {
  list-style: none;
  margin: 0;
  padding: 0;
}
.ov2-ready li {
  display: grid;
  grid-template-columns: 26px minmax(0, 1fr) auto;
  gap: 10px;
  align-items: center;
  padding: 10px 0;
  border-top: 1px solid rgba(22, 19, 16, 0.1);
}
.ov2-ready li:first-child {
  border-top: 0;
  padding-top: 2px;
}
.ov2-st {
  width: 24px;
  height: 24px;
  border-radius: 50%;
  display: grid;
  place-items: center;
}
.ov2-st svg {
  width: 14px;
  height: 14px;
}
.ov2-st--done {
  background: #2f7a4d;
  color: #fff;
}
.ov2-st--todo {
  background: #f6e7c9;
  border: 1.5px dashed #b08a4e;
}
.ov2-ready__name {
  display: block;
  font-weight: 800;
  font-size: 0.93rem;
  color: #161310;
}
.ov2-ready__desc {
  display: block;
  color: #5e564e;
  font-size: 0.8rem;
  font-weight: 600;
}
.ov2-ready__act {
  font-size: 0.82rem;
  font-weight: 800;
  color: #5a4420;
  text-decoration: none;
  white-space: nowrap;
}
.ov2-ready__act:hover,
.ov2-ready__act:focus-visible {
  text-decoration: underline;
  color: #5a4420;
}
.ov2-ready__state {
  font-size: 0.8rem;
  font-weight: 800;
  color: #1f5a37;
  white-space: nowrap;
}
@media (max-width: 600px) {
  .ov2-card {
    padding: 16px 14px;
    border-radius: 18px;
  }
}
</style>
