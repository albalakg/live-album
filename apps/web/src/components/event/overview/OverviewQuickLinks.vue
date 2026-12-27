<template>
  <section class="ov2-card" aria-labelledby="ov2-qa-title">
    <div class="ov2-card__head"><h2 id="ov2-qa-title">פעולות מהירות</h2></div>
    <div class="ov2-qa">
      <router-link v-for="item in visible" :key="item.to + item.title" :to="item.to">
        <span class="ov2-qa__ico" aria-hidden="true" v-html="item.icon" />
        <span>{{ item.title }}</span>
      </router-link>
    </div>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";

export interface OverviewQuickItem {
  title: string;
  to: string;
  icon: string;
  hidden?: boolean;
}

export default defineComponent({
  name: "OverviewQuickLinks",
  props: {
    items: { type: Array as PropType<OverviewQuickItem[]>, default: () => [] },
  },
  computed: {
    visible(): OverviewQuickItem[] {
      return this.items.filter((i) => !i.hidden);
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
  margin-bottom: 14px;
}
.ov2-card__head h2 {
  margin: 0;
  font-size: 1.08rem;
  font-weight: 900;
  color: #161310;
}
.ov2-qa {
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: 10px;
}
.ov2-qa a {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  text-align: center;
  padding: 14px 8px;
  border-radius: 16px;
  background: #f8f3eb;
  text-decoration: none;
  color: #161310;
  font-weight: 800;
  font-size: 0.86rem;
}
.ov2-qa a:hover,
.ov2-qa a:focus-visible {
  background: #f1e9dc;
  color: #161310;
}
.ov2-qa__ico {
  display: inline-flex;
  color: #5a4420;
}
.ov2-qa__ico :deep(svg) {
  width: 22px;
  height: 22px;
}
@media (max-width: 1180px) {
  .ov2-qa {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
@media (max-width: 600px) {
  .ov2-card {
    padding: 16px 14px;
    border-radius: 18px;
  }
  .ov2-qa {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
</style>
