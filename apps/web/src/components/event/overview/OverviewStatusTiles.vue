<template>
  <div
    class="ov2-tiles"
    :class="{ 'ov2-tiles--two': tiles.length === 2, 'ov2-tiles--one': tiles.length === 1 }"
  >
    <router-link v-for="tile in tiles" :key="tile.id" class="ov2-card ov2-tile" :to="tile.to">
      <div class="ov2-tile__head">
        <span class="ov2-tile__lbl"><span class="ov2-tile__ico" aria-hidden="true" v-html="icon(tile.icon)" />{{ tile.label }}</span>
        <span class="ov2-tile__go" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M14 6l-6 6 6 6"/></svg>
        </span>
      </div>

      <template v-if="tile.empty">
        <p class="ov2-tile__empty">{{ tile.empty }}</p>
      </template>
      <template v-else>
        <div class="ov2-big">
          <b>{{ tile.value }}</b>
          <span v-if="tile.valueLabel">{{ tile.valueLabel }}</span>
        </div>

        <div v-if="tile.segments && tile.segments.length" class="ov2-bar" aria-hidden="true">
          <i v-for="(s, i) in tile.segments" :key="i" :style="{ width: s.pct + '%', background: s.color }" />
        </div>
        <div v-else-if="tile.progress != null" class="ov2-bar" aria-hidden="true">
          <i class="ov2-bar__gold" :style="{ width: tile.progress + '%' }" />
        </div>

        <div v-if="tile.legend && tile.legend.length" class="ov2-legend">
          <span v-for="l in tile.legend" :key="l.text">
            <i v-if="l.color" :style="{ background: l.color }" />{{ l.text }}
          </span>
        </div>

        <div v-for="kv in tile.kvs || []" :key="kv.label" class="ov2-kv">
          <span>{{ kv.label }}</span>
          <b>{{ kv.value }}</b>
        </div>

        <div v-if="tile.pill" class="ov2-tile__pillrow">
          <span class="ov2-pill" :class="'ov2-pill--' + (tile.pillTone || 'neutral')">{{ tile.pill }}</span>
        </div>
      </template>
    </router-link>
  </div>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";

export interface OverviewTile {
  id: string;
  label: string;
  icon: "guests" | "seating" | "budget" | "analytics";
  to: string;
  value?: string | number;
  valueLabel?: string;
  segments?: Array<{ pct: number; color: string }>;
  progress?: number | null;
  legend?: Array<{ text: string; color?: string }>;
  kvs?: Array<{ label: string; value: string }>;
  pill?: string;
  pillTone?: "warn" | "bad" | "good" | "neutral";
  empty?: string;
}

const ICONS: Record<OverviewTile["icon"], string> = {
  guests: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle fill="none" cx="9" cy="8.5" r="3.2"/><path fill="none" d="M3.5 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5"/><circle fill="none" cx="16.5" cy="9.5" r="2.4"/><path fill="none" d="M15.5 14.2c2.4.2 4.2 1.8 4.8 4.3"/></svg>',
  seating: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle fill="none" cx="12" cy="12" r="5"/><circle fill="none" cx="12" cy="4" r="1.5"/><circle fill="none" cx="12" cy="20" r="1.5"/><circle fill="none" cx="4" cy="12" r="1.5"/><circle fill="none" cx="20" cy="12" r="1.5"/></svg>',
  budget: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path fill="none" d="M3.5 8.5h17v10a1.5 1.5 0 0 1-1.5 1.5h-14A1.5 1.5 0 0 1 3.5 18.5z"/><path fill="none" d="M3.5 8.5l1.8-3.2A1.5 1.5 0 0 1 6.6 4.5h10.8a1.5 1.5 0 0 1 1.3.8L20.5 8.5"/><circle fill="none" cx="16.5" cy="13.5" r="1.4"/></svg>',
  analytics: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path fill="none" d="M4 19V5M4 19h16"/><path fill="none" d="M8 15v-4M12 15V8M16 15v-6"/></svg>',
};

export default defineComponent({
  name: "OverviewStatusTiles",
  props: {
    tiles: { type: Array as PropType<OverviewTile[]>, default: () => [] },
  },
  methods: {
    icon(name: OverviewTile["icon"]): string {
      return ICONS[name];
    },
  },
});
</script>

<style lang="scss" scoped>
.ov2-tiles {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
}

.ov2-card {
  background: #fffcfa;
  border: 1px solid rgba(22, 19, 16, 0.05);
  border-radius: 22px;
  box-shadow: 0 6px 20px rgba(18, 16, 14, 0.06);
  padding: 20px 22px;
  min-width: 0;
}

.ov2-tile {
  display: flex;
  flex-direction: column;
  gap: 10px;
  text-decoration: none;
  color: #161310;
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.ov2-tile:hover,
.ov2-tile:focus-visible {
  transform: translateY(-1px);
  box-shadow: 0 10px 26px rgba(18, 16, 14, 0.1);
  color: #161310;
}

.ov2-tile__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.ov2-tile__lbl {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-weight: 900;
  font-size: 1rem;
  color: #161310;
}

.ov2-tile__ico {
  display: inline-flex;
  color: #5a4420;
}

.ov2-tile__ico :deep(svg) {
  width: 18px;
  height: 18px;
}

.ov2-tile__go svg {
  width: 16px;
  height: 16px;
  color: #5e564e;
}

.ov2-big {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
}

.ov2-big b {
  font-family: "Outfit", "Heebo", sans-serif;
  font-size: 2rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: 1;
  color: #161310;
}

.ov2-big span {
  color: #5e564e;
  font-weight: 700;
  font-size: 0.88rem;
}

.ov2-bar {
  height: 8px;
  border-radius: 999px;
  background: #ece4d8;
  overflow: hidden;
  display: flex;
}

.ov2-bar i {
  display: block;
  height: 100%;
}

.ov2-bar__gold {
  background: #c9a36a;
}

.ov2-legend {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  font-size: 0.82rem;
  color: #5e564e;
  font-weight: 700;
}

.ov2-legend span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.ov2-legend i {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  display: inline-block;
}

.ov2-kv {
  display: flex;
  justify-content: space-between;
  gap: 8px;
  font-size: 0.86rem;
  color: #5e564e;
  font-weight: 600;
}

.ov2-kv b {
  color: #161310;
  font-weight: 800;
}

.ov2-pill {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 0.76rem;
  font-weight: 800;
}

.ov2-pill--warn { background: #f6e7c9; color: #5a4420; }
.ov2-pill--bad { background: #fbe3e5; color: #8e2430; }
.ov2-pill--good { background: #dff0e5; color: #1f5a37; }
.ov2-pill--neutral { background: #efe9df; color: #4a433c; }

.ov2-tile__empty {
  margin: 0;
  color: #5e564e;
  font-weight: 600;
  font-size: 0.9rem;
}

@media (min-width: 981px) {
  .ov2-tiles--two {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .ov2-tiles--one {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 980px) {
  .ov2-tiles {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 600px) {
  .ov2-card {
    padding: 16px 14px;
    border-radius: 18px;
  }
}
</style>
