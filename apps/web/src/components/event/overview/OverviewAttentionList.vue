<template>
  <section class="ov2-card ov2-attn" aria-labelledby="ov2-attn-title">
    <div class="ov2-card__head"><h2 id="ov2-attn-title">דורש טיפול</h2></div>
    <ul v-if="items.length" class="ov2-attn__list">
      <li v-for="item in items" :key="item.id">
        <component :is="item.to ? 'router-link' : 'div'" class="ov2-attn__row" v-bind="item.to ? { to: item.to } : {}">
          <span class="ov2-attn__ico" :class="{ 'is-alert': item.alert }" aria-hidden="true" v-html="icon(item.icon)" />
          <span class="ov2-attn__copy">
            <strong>{{ item.title }}</strong>
            <small v-if="item.detail">{{ item.detail }}</small>
          </span>
          <span v-if="item.to" class="ov2-attn__go" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M14 6l-6 6 6 6"/></svg>
          </span>
        </component>
      </li>
    </ul>
    <p v-else class="ov2-attn__calm">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path fill="none" d="M5 12.5l4.5 4.5L19 7.5"/></svg>
      הכול מטופל כרגע
    </p>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";

export interface OverviewAttentionItem {
  id: string;
  icon: "msg" | "album" | "budget" | "guests" | "gift" | "plan" | "tasks";
  title: string;
  detail?: string;
  to: string; // empty when the target screen is not part of this build

  alert?: boolean;
}

const ICONS: Record<OverviewAttentionItem["icon"], string> = {
  msg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path fill="none" d="M4 5.5h16v11H9l-5 4v-15z"/></svg>',
  album: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect fill="none" x="3.5" y="5" width="17" height="14" rx="2.5"/><circle fill="none" cx="9" cy="10" r="1.6"/><path fill="none" d="M4 17l5-4.5 4 3.5 3-2.5 4 3.5"/></svg>',
  budget: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path fill="none" d="M3.5 8.5h17v10a1.5 1.5 0 0 1-1.5 1.5h-14A1.5 1.5 0 0 1 3.5 18.5z"/><path fill="none" d="M3.5 8.5l1.8-3.2A1.5 1.5 0 0 1 6.6 4.5h10.8a1.5 1.5 0 0 1 1.3.8L20.5 8.5"/><circle fill="none" cx="16.5" cy="13.5" r="1.4"/></svg>',
  guests: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle fill="none" cx="9" cy="8.5" r="3.2"/><path fill="none" d="M3.5 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5"/><circle fill="none" cx="16.5" cy="9.5" r="2.4"/><path fill="none" d="M15.5 14.2c2.4.2 4.2 1.8 4.8 4.3"/></svg>',
  gift: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect fill="none" x="3.5" y="8" width="17" height="4" rx="1"/><path fill="none" d="M5 12v7.5A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V12"/><path fill="none" d="M12 8v13"/></svg>',
  plan: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path fill="none" d="M4 8.5l8-4.5 8 4.5-8 4.5-8-4.5z"/><path fill="none" d="M4 12.5l8 4.5 8-4.5"/></svg>',
  tasks: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M9 6h11M9 12h11M9 18h11"/><path fill="none" d="M4 6.2l1.2 1.2L7 5"/></svg>',
};

export default defineComponent({
  name: "OverviewAttentionList",
  props: {
    items: { type: Array as PropType<OverviewAttentionItem[]>, default: () => [] },
  },
  methods: {
    icon(name: OverviewAttentionItem["icon"]): string {
      return ICONS[name] || ICONS.tasks;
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

.ov2-attn__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.ov2-attn__row {
  display: grid;
  grid-template-columns: 34px minmax(0, 1fr) auto;
  gap: 10px;
  align-items: center;
  padding: 10px;
  border-radius: 14px;
  background: #f8f3eb;
  text-decoration: none;
  color: #161310;
}

.ov2-attn__row:hover,
.ov2-attn__row:focus-visible {
  background: #f1e9dc;
  color: #161310;
}

.ov2-attn__ico {
  width: 34px;
  height: 34px;
  border-radius: 10px;
  display: grid;
  place-items: center;
  background: #fff;
  color: #5a4420;
  border: 1px solid rgba(22, 19, 16, 0.1);
}

.ov2-attn__ico :deep(svg) {
  width: 18px;
  height: 18px;
}

.ov2-attn__ico.is-alert {
  color: #8e2430;
}

.ov2-attn__copy strong {
  display: block;
  font-size: 0.9rem;
  font-weight: 800;
  color: #161310;
}

.ov2-attn__copy small {
  display: block;
  color: #5e564e;
  font-size: 0.8rem;
  font-weight: 600;
}

.ov2-attn__go {
  color: #5e564e;
}

.ov2-attn__go svg {
  width: 16px;
  height: 16px;
}

.ov2-attn__calm {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  color: #1f5a37;
  font-weight: 800;
  font-size: 0.9rem;
}

.ov2-attn__calm svg {
  width: 16px;
  height: 16px;
}

@media (max-width: 600px) {
  .ov2-card {
    padding: 16px 14px;
    border-radius: 18px;
  }
}
</style>
