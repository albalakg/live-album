<template>
  <section class="ov2-card" aria-labelledby="ov2-album-title">
    <div class="ov2-card__head">
      <h2 id="ov2-album-title">האלבום החי</h2>
      <router-link class="ov2-more" to="/event/assets">לכל הקבצים ←</router-link>
    </div>
    <div class="ov2-album__stats">
      <div v-for="s in stats" :key="s.label"><b>{{ s.value }}</b><span>{{ s.label }}</span></div>
    </div>
    <div v-if="thumbs.length" class="ov2-thumbs">
      <router-link v-for="t in thumbs" :key="t.id" to="/event/assets" :aria-label="t.alt">
        <img :src="t.src" :alt="t.alt" loading="lazy" decoding="async" @error="onImgError" />
        <span v-if="t.isVideo" class="ov2-thumbs__badge" aria-hidden="true">סרטון</span>
      </router-link>
    </div>
    <div v-else class="ov2-album__empty">
      <strong>{{ emptyTitle }}</strong>
      <span>{{ emptyText }}</span>
      <router-link v-if="phase === 'upcoming' && showQr" class="ov2-more" to="/event/qr">לכרטיסי QR ←</router-link>
    </div>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import type { OverviewUploadThumb } from "@/helpers/overviewRecentUploads";
import type { OverviewPhase } from "@/helpers/overviewTiming";

export default defineComponent({
  name: "OverviewAlbumCard",
  props: {
    stats: { type: Array as PropType<Array<{ label: string; value: string | number }>>, default: () => [] },
    thumbs: { type: Array as PropType<OverviewUploadThumb[]>, default: () => [] },
    phase: { type: String as PropType<OverviewPhase>, default: "upcoming" },
    showQr: { type: Boolean, default: true },
  },
  computed: {
    emptyTitle(): string {
      return this.phase === "upcoming" ? "ההעלאות ייפתחו לפני האירוע" : "עדיין אין העלאות";
    },
    emptyText(): string {
      return this.phase === "upcoming" && this.showQr
        ? "כדאי להכין כרטיסי QR לשולחנות כדי שהאורחים יוכלו להעלות."
        : "כשאורחים יעלו תמונות, הן יופיעו כאן.";
    },
  },
  methods: {
    onImgError(e: Event) {
      const img = e.target as HTMLImageElement;
      img.style.visibility = "hidden";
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
.ov2-more {
  font-size: 0.86rem;
  font-weight: 800;
  color: #5a4420;
  text-decoration: none;
  white-space: nowrap;
}
.ov2-more:hover,
.ov2-more:focus-visible {
  text-decoration: underline;
  color: #5a4420;
}
.ov2-album__stats {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin-bottom: 12px;
}
.ov2-album__stats div {
  background: #f8f3eb;
  border-radius: 14px;
  padding: 10px 12px;
}
.ov2-album__stats b {
  display: block;
  font-family: "Outfit", "Heebo", sans-serif;
  font-size: 1.4rem;
  font-weight: 800;
  line-height: 1.1;
  color: #161310;
}
.ov2-album__stats span {
  color: #5e564e;
  font-size: 0.78rem;
  font-weight: 700;
}
.ov2-thumbs {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 8px;
}
.ov2-thumbs a {
  display: block;
  border-radius: 12px;
  overflow: hidden;
  aspect-ratio: 4 / 3;
  background: #ece4d8;
  position: relative;
}
.ov2-thumbs img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}
.ov2-thumbs__badge {
  position: absolute;
  bottom: 6px;
  inset-inline-start: 6px;
  background: rgba(18, 16, 14, 0.82);
  color: #fff;
  font-size: 0.7rem;
  font-weight: 800;
  padding: 2px 7px;
  border-radius: 999px;
}
.ov2-album__empty {
  border: 1.5px dashed #cdbfae;
  border-radius: 16px;
  padding: 16px;
  text-align: center;
  color: #5e564e;
  font-weight: 600;
  font-size: 0.9rem;
  display: flex;
  flex-direction: column;
  gap: 4px;
  align-items: center;
}
.ov2-album__empty strong {
  color: #161310;
  font-weight: 800;
}
@media (max-width: 600px) {
  .ov2-card {
    padding: 16px 14px;
    border-radius: 18px;
  }
}
</style>
