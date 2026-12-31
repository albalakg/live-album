<template>
  <aside class="stub" aria-label="החבילה של האירוע">
    <span class="stub-orb" aria-hidden="true"></span>
    <div class="stub-top">
      <span class="stub-lbl">SNAPSHARE · EVENT PASS</span>
      <svg class="stub-star" viewBox="0 0 40 40" aria-hidden="true">
        <path d="M20 0c2.2 12.4 7.6 17.8 20 20-12.4 2.2-17.8 7.6-20 20-2.2-12.4-7.6-17.8-20-20C12.4 17.8 17.8 12.4 20 0z" fill="currentColor" />
      </svg>
    </div>

    <h2>
      <small>{{ hasEvent ? "החבילה של האירוע" : "עדיין לא נרכשה חבילה" }}</small>
      {{ planLabel }}
    </h2>

    <dl class="stub-fields">
      <div>
        <dt>חבילה</dt>
        <dd>{{ planLabel }}</dd>
      </div>
      <div>
        <dt>סטטוס</dt>
        <dd><SubscriptionStatus :status="eventStatus" /></dd>
      </div>
      <div v-if="hasEvent && purchaseDate">
        <dt>תאריך רכישה</dt>
        <dd><bdi>{{ purchaseDate }}</bdi></dd>
      </div>
    </dl>

    <p v-if="hasEvent" class="note" :class="{ warn: showUpgradeBlocked }">
      <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
        <circle cx="12" cy="12" r="9" />
        <path v-if="showUpgradeBlocked" d="M12 8v5M12 16h.01" />
        <path v-else d="M12 11v5M12 8h.01" />
      </svg>
      <span>
        <strong>שימו לב:</strong>
        שדרוג החבילה ניתן כאשר האירוע בסטטוס ממתין. עלות שדרוג החבילה הינו 50₪.
        <template v-if="showUpgradeBlocked"> האירוע כבר לא בסטטוס ממתין, ולכן אי אפשר לשדרג את החבילה מכאן.</template>
      </span>
    </p>

    <div class="pkg-actions">
      <router-link v-if="canUpgradeSubscription" class="btn gold" :to="upgradeTo">שדרגו חבילה</router-link>
      <router-link v-if="!hasEvent" class="btn gold" to="/order">רכשו עכשיו</router-link>
      <router-link v-if="hasEvent" class="btn line" to="/event/plan">לעמוד החבילה</router-link>
    </div>

    <div class="barcode" aria-hidden="true">
      <div class="qr">
        <i v-for="n in 25" :key="n" :class="{ on: qrOn(n) }"></i>
      </div>
      <div class="bars"></div>
      <span class="code">SNAPSHARE</span>
    </div>
  </aside>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import SubscriptionStatus from "./SubscriptionStatus.vue";
import { StatusEnum, SubscriptionTypesEnum } from "@/helpers/enums";
import { formatProfileDate } from "@/helpers/profileDate";

export default defineComponent({
  name: "ProfileSubscriptionCard",

  components: {
    SubscriptionStatus,
  },

  computed: {
    eventStatus(): number | null {
      return this.$store.getters["event/getEventStatus"];
    },

    hasEvent(): boolean {
      return this.eventStatus !== null;
    },

    subscriptionName(): string | null {
      return this.$store.getters["user/getSubscriptionName"];
    },

    planLabel(): string {
      return this.hasEvent ? this.subscriptionName || "—" : "אין חבילה";
    },

    purchaseDate(): string {
      return formatProfileDate(this.$store.getters["user/getSubscriptionStartDate"]);
    },

    canUpgradeSubscription(): boolean {
      if (this.eventStatus === null) {
        return false;
      }

      return (
        [StatusEnum.READY, StatusEnum.PENDING].includes(this.eventStatus) &&
        this.subscriptionName === SubscriptionTypesEnum.CLASSIC
      );
    },

    showUpgradeBlocked(): boolean {
      return (
        this.hasEvent &&
        this.subscriptionName === SubscriptionTypesEnum.CLASSIC &&
        !this.canUpgradeSubscription
      );
    },

    upgradeTo(): string {
      return "/order?subscription=premium";
    },
  },

  methods: {
    qrOn(n: number): boolean {
      const pattern = [
        1, 1, 1, 0, 1, 1, 0, 1, 0, 1, 1, 1, 1, 0, 0, 1, 0, 1, 1, 0, 1, 1, 1, 0, 1,
      ];
      return Boolean(pattern[(n - 1) % pattern.length]);
    },
  },
});
</script>

<style lang="scss" scoped>
.stub {
  position: relative;
  min-width: 0;
  display: flex;
  flex-direction: column;
  padding: 28px 26px 22px;
  border-start-end-radius: 30px;
  border-end-end-radius: 30px;
  overflow: hidden;
  color: #fff8ec;
  background:
    radial-gradient(circle at 100% 0%, rgba(125, 105, 211, 0.42), transparent 48%),
    radial-gradient(circle at 0% 100%, rgba(224, 100, 110, 0.25), transparent 45%),
    #19151c;
}

/* Global `* { color: #161310 }` paints every node, including bdi/span/p.
   Inherit the stub colour, then set explicit light colours below. */
.stub,
.stub * {
  color: inherit;
}

.stub::before {
  content: "";
  position: absolute;
  inset: 0;
  background: repeating-linear-gradient(
    135deg,
    rgba(255, 255, 255, 0.025) 0 2px,
    transparent 2px 14px
  );
  pointer-events: none;
}

.stub > * {
  position: relative;
}

.stub-orb {
  position: absolute;
  width: 140px;
  height: 140px;
  border-radius: 50%;
  background: rgba(255, 220, 112, 0.08);
  top: -40px;
  inset-inline-end: -30px;
  pointer-events: none;
}

.stub-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
}

.stub .stub-lbl {
  font-family: var(--brand, "Outfit", "Heebo", sans-serif);
  font-size: 12px;
  letter-spacing: 0.18em;
  color: #f3d9a8;
  font-weight: 700;
}

.stub .stub-star {
  width: 26px;
  height: 26px;
  color: #ffdc70;
}

.stub h2 {
  display: flex;
  flex-direction: column;
  margin: 16px 0 0;
  font-size: clamp(34px, 3.4vw, 46px);
  line-height: 1.05;
  color: #fff8ec;
}

.stub h2 small {
  order: -1;
  font-size: 13px;
  font-weight: 700;
  color: #ffdc70;
  margin: 0 0 3px;
}

.stub-fields {
  display: grid;
  gap: 10px;
  margin: 18px 0 0;
  padding: 12px 14px;
  border-radius: 16px;
  background: rgba(255, 255, 255, 0.06);
}

.stub-fields div {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

.stub .stub-fields dt {
  color: #efe6da;
  font-size: 13.5px;
}

.stub .stub-fields dd,
.stub .stub-fields dd * {
  margin: 0;
  font-weight: 800;
  color: #fff8ec;
}

.stub .note,
.stub .note span,
.stub .note strong {
  color: #fff8ec;
}

.stub .note {
  display: flex;
  gap: 8px;
  align-items: flex-start;
  margin: 14px 0 0;
  font-size: 13px;
  line-height: 1.55;
}

.stub .note svg,
.stub .note svg * {
  flex: none;
  margin-top: 2px;
  color: #ffdc70;
}

.stub .note.warn,
.stub .note.warn span,
.stub .note.warn strong {
  color: #fff4cc;
}

.stub .note.warn {
  background: rgba(255, 220, 112, 0.18);
  padding: 10px 12px;
  border-radius: 12px;
}

.stub :deep(.status-pill) {
  background: rgba(255, 248, 236, 0.14);
  color: #fff8ec;
}

.stub :deep(.status-pill--live),
.stub :deep(.status-pill--active) {
  background: rgba(47, 190, 106, 0.24);
  color: #d4f8e2;
}

.stub :deep(.status-pill--ready) {
  background: rgba(255, 220, 112, 0.2);
  color: #ffe8a3;
}

.stub :deep(.status-pill--pending) {
  background: rgba(255, 248, 236, 0.14);
  color: #fff8ec;
}

.stub :deep(.status-pill--inactive) {
  background: rgba(220, 91, 102, 0.28);
  color: #ffd6da;
}

.pkg-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 14px;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 40px;
  padding: 9px 12px;
  border-radius: 999px;
  font: inherit;
  font-size: 13.5px;
  font-weight: 800;
  text-decoration: none;
  white-space: nowrap;
}

.btn:focus-visible {
  outline: 3px solid #ffdc70;
  outline-offset: 2px;
}

.stub .btn.gold,
.stub .btn.gold * {
  background: linear-gradient(120deg, #f4a06f, #ffdc70);
  color: #161310;
  box-shadow: 0 6px 16px rgba(0, 0, 0, 0.2);
}

.stub .btn.line,
.stub .btn.line * {
  color: #fff8ec;
  border: 1px solid rgba(255, 255, 255, 0.42);
}

.btn.line:hover {
  background: rgba(255, 255, 255, 0.08);
}

.barcode {
  margin-top: auto;
  padding-top: 18px;
  display: flex;
  align-items: flex-end;
  gap: 10px;
}

.qr {
  width: 46px;
  height: 46px;
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 2px;
  padding: 4px;
  background: #fff8ec;
  border-radius: 6px;
  flex: none;
}

.qr i {
  background: transparent;
  border-radius: 1px;
}

.qr i.on {
  background: #19151c;
}

.bars {
  flex: 1;
  height: 28px;
  opacity: 0.7;
  border-radius: 2px;
  background: repeating-linear-gradient(
    90deg,
    #f3eee6 0 2px,
    transparent 2px 5px,
    #f3eee6 5px 8px,
    transparent 8px 10px,
    #f3eee6 10px 11px,
    transparent 11px 15px,
    #f3eee6 15px 18px,
    transparent 18px 21px
  );
}

.stub .code {
  font-family: var(--brand, "Outfit", "Heebo", sans-serif);
  font-size: 11px;
  letter-spacing: 0.14em;
  color: #efe6da;
}

@media (max-width: 1100px) {
  .stub {
    border-radius: 0 0 26px 26px;
    padding-top: 26px;
  }
}

@media (max-width: 760px) {
  .stub {
    padding: 24px 18px 18px;
  }
  .stub h2 {
    font-size: 36px;
  }
  .pkg-actions .btn {
    white-space: normal;
    flex: 1 1 0;
  }
}
</style>
