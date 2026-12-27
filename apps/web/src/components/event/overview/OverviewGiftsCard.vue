<template>
  <section class="ov2-card ov2-gifts" aria-labelledby="ov2-gifts-title">
    <div class="ov2-card__head">
      <h2 id="ov2-gifts-title">מתנות</h2>
      <router-link v-if="linkEnabled" class="ov2-more" to="/event/gifts">לרשימת המתנות ←</router-link>
    </div>
    <div class="ov2-gifts__stats">
      <div><b>{{ totalLabel }}</b><span>סך מתנות שנרשמו</span></div>
      <div><b>{{ count }}</b><span>מתנות</span></div>
      <div><b>{{ pendingThanks }}</b><span>ממתינות לתודה</span></div>
    </div>
  </section>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import { formatIls } from "@/helpers/overviewDashboard";

export default defineComponent({
  name: "OverviewGiftsCard",
  props: {
    totalAmount: { type: Number, default: 0 },
    count: { type: Number, default: 0 },
    pendingThanks: { type: Number, default: 0 },
    linkEnabled: { type: Boolean, default: true },
  },
  computed: {
    totalLabel(): string {
      return formatIls(this.totalAmount);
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
}
.ov2-gifts__stats {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}
.ov2-gifts__stats div {
  background: #f8f3eb;
  border-radius: 14px;
  padding: 10px 12px;
}
.ov2-gifts__stats b {
  display: block;
  font-family: "Outfit", "Heebo", sans-serif;
  font-size: 1.4rem;
  font-weight: 800;
  line-height: 1.1;
  color: #161310;
}
.ov2-gifts__stats span {
  color: #5e564e;
  font-size: 0.78rem;
  font-weight: 700;
}
@media (max-width: 600px) {
  .ov2-card {
    padding: 16px 14px;
    border-radius: 18px;
  }
}
</style>
