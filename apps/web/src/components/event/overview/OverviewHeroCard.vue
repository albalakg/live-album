<template>
  <section class="ov2-hero" aria-labelledby="ov2-hero-name">
    <div class="ov2-hero__id">
      <p class="ov2-hero__eyebrow">האירוע שלכם</p>
      <h2 id="ov2-hero-name" class="ov2-hero__name">{{ name }}</h2>
      <p class="ov2-hero__meta">
        <span v-if="dateLabel">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect fill="none" x="3.5" y="5" width="17" height="15" rx="2.5"/><path fill="none" d="M3.5 10h17M8 3v4M16 3v4"/></svg>
          {{ dateLabel }}
        </span>
        <span v-if="venue">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path fill="none" d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle fill="none" cx="12" cy="10" r="2.3"/></svg>
          {{ venue }}
        </span>
      </p>
      <div v-if="chips.length" class="ov2-hero__chips">
        <component
          :is="chip.to ? 'router-link' : 'span'"
          v-for="chip in chips"
          :key="chip.text"
          class="ov2-hchip"
          :class="{ 'ov2-hchip--warn': chip.tone === 'warn', 'ov2-hchip--live': chip.tone === 'live' }"
          v-bind="chip.to ? { to: chip.to } : {}"
        >
          <i v-if="chip.dot !== false" class="ov2-hchip__dot" aria-hidden="true" />
          {{ chip.text }}
        </component>
      </div>
      <div v-if="actions.length" class="ov2-hero__actions">
        <router-link
          v-for="(a, i) in actions"
          :key="a.to + a.label"
          class="ov2-hbtn"
          :class="i === 0 ? 'ov2-hbtn--light' : 'ov2-hbtn--outline'"
          :to="a.to"
        >
          {{ a.label }}
        </router-link>
      </div>
    </div>

    <div v-if="phase === 'upcoming'" class="ov2-timer">
      <p class="ov2-timer__cap">הספירה לאחור לאירוע</p>
      <div v-if="startMs != null" class="ov2-units" role="timer" aria-live="off" :aria-label="timerAria">
        <div class="ov2-unit" :class="{ 'is-tick': ticks.days }">
          <div class="ov2-unit__box"><b>{{ pad(parts.days) }}</b></div>
          <span>ימים</span>
        </div>
        <div class="ov2-unit" :class="{ 'is-tick': ticks.hours }">
          <div class="ov2-unit__box"><b>{{ pad(parts.hours) }}</b></div>
          <span>שעות</span>
        </div>
        <div class="ov2-unit" :class="{ 'is-tick': ticks.minutes }">
          <div class="ov2-unit__box"><b>{{ pad(parts.minutes) }}</b></div>
          <span>דקות</span>
        </div>
        <div class="ov2-unit ov2-unit--sec" :class="{ 'is-tick': ticks.seconds }">
          <div class="ov2-unit__box"><b>{{ pad(parts.seconds) }}</b></div>
          <span>שניות</span>
        </div>
      </div>
      <p v-else class="ov2-timer__missing">הוסיפו תאריך ושעה לאירוע כדי לראות את הספירה לאחור.</p>
      <p v-if="startMs != null && timeLabel" class="ov2-timer__foot">עד תחילת האירוע · {{ timeLabel }}</p>
    </div>

    <div v-else-if="phase === 'live'" class="ov2-timer">
      <p class="ov2-timer__cap ov2-timer__cap--live">● האירוע קורה עכשיו</p>
      <div class="ov2-timer__live">
        <div class="ov2-timer__big">מזל טוב!</div>
        <div v-if="showAlbum" class="ov2-timer__sub">האלבום החי מתעדכן בזמן אמת</div>
        <div v-if="showAlbum" class="ov2-timer__stats">
          <div><b>{{ liveFiles }}</b><span>קבצים עלו</span></div>
          <div><b>{{ liveUploaders }}</b><span>אורחים העלו</span></div>
          <div><b>{{ pending }}</b><span>ממתינים לבדיקה</span></div>
        </div>
      </div>
    </div>

    <div v-else class="ov2-timer">
      <p class="ov2-timer__cap">האירוע הסתיים</p>
      <div class="ov2-timer__live">
        <div class="ov2-timer__big">תודה שחגגתם איתנו</div>
        <div v-if="showAlbum" class="ov2-timer__sub">האלבום זמין להורדה ולשיתוף</div>
        <div v-if="showAlbum" class="ov2-timer__stats">
          <div><b>{{ storageDays != null ? storageDays : "—" }}</b><span>ימים לאחסון</span></div>
          <div><b>{{ liveFiles }}</b><span>קבצים</span></div>
          <div><b>{{ downloads != null ? downloads : "—" }}</b><span>הורדות</span></div>
        </div>
      </div>
    </div>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import type { OverviewPhase } from "@/helpers/overviewTiming";
import { countdownParts, pad2, type CountdownParts } from "@/helpers/overviewDashboard";

export interface OverviewHeroChip {
  text: string;
  tone?: "ok" | "warn" | "live" | "neutral";
  dot?: boolean;
  to?: string;
}

export interface OverviewHeroAction {
  label: string;
  to: string;
}

export default defineComponent({
  name: "OverviewHeroCard",

  props: {
    name: { type: String, required: true },
    dateLabel: { type: String, default: "" },
    timeLabel: { type: String, default: "" },
    venue: { type: String, default: "" },
    phase: { type: String as PropType<OverviewPhase>, default: "upcoming" },
    startMs: { type: Number as PropType<number | null>, default: null },
    chips: { type: Array as PropType<OverviewHeroChip[]>, default: () => [] },
    actions: { type: Array as PropType<OverviewHeroAction[]>, default: () => [] },
    liveFiles: { type: Number, default: 0 },
    liveUploaders: { type: Number, default: 0 },
    pending: { type: Number, default: 0 },
    storageDays: { type: Number as PropType<number | null>, default: null },
    downloads: { type: Number as PropType<number | null>, default: null },
    showAlbum: { type: Boolean, default: true },
  },

  data() {
    return {
      nowMs: Date.now(),
      timer: null as ReturnType<typeof setInterval> | null,
      prevParts: null as CountdownParts | null,
      ticks: {
        days: false,
        hours: false,
        minutes: false,
        seconds: false,
      },
      tickClearTimer: null as ReturnType<typeof setTimeout> | null,
    };
  },

  watch: {
    parts(next: CountdownParts) {
      if (!this.prevParts) {
        this.prevParts = { ...next };
        return;
      }
      const changed = {
        days: next.days !== this.prevParts.days,
        hours: next.hours !== this.prevParts.hours,
        minutes: next.minutes !== this.prevParts.minutes,
        seconds: next.seconds !== this.prevParts.seconds,
      };
      this.prevParts = { ...next };
      if (changed.days || changed.hours || changed.minutes || changed.seconds) {
        this.ticks = changed;
        if (this.tickClearTimer) clearTimeout(this.tickClearTimer);
        this.tickClearTimer = setTimeout(() => {
          this.ticks = { days: false, hours: false, minutes: false, seconds: false };
        }, 280);
      }
    },
  },

  computed: {
    parts(): CountdownParts {
      return countdownParts(this.startMs ?? this.nowMs, this.nowMs);
    },
    timerAria(): string {
      const p = this.parts;
      return `${p.days} ימים, ${p.hours} שעות, ${p.minutes} דקות ו־${p.seconds} שניות עד האירוע`;
    },
  },

  mounted() {
    this.timer = setInterval(() => {
      this.nowMs = Date.now();
    }, 1000);
  },

  beforeUnmount() {
    if (this.timer) clearInterval(this.timer);
    if (this.tickClearTimer) clearTimeout(this.tickClearTimer);
  },

  methods: {
    pad(n: number): string {
      return pad2(n);
    },
  },
});
</script>

<style lang="scss" scoped>
.ov2-hero {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 24px;
  align-items: center;
  background: #12100e;
  color: #f6f0e6;
  border-radius: 26px;
  padding: 26px 30px;
  position: relative;
  overflow: hidden;
  box-shadow: 0 14px 36px rgba(18, 16, 14, 0.18);
}

.ov2-hero::after {
  content: "";
  position: absolute;
  inset: auto -80px -120px auto;
  width: 360px;
  height: 360px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(201, 163, 106, 0.28), rgba(201, 163, 106, 0) 70%);
  pointer-events: none;
}

.ov2-hero__id {
  position: relative;
  z-index: 1;
  min-width: 0;
}

.ov2-hero__eyebrow {
  margin: 0 0 6px;
  color: #d9b98a;
  font-weight: 800;
  font-size: 0.82rem;
  letter-spacing: 0.04em;
}

.ov2-hero__name {
  margin: 0;
  font-size: clamp(1.6rem, 2.6vw, 2.3rem);
  font-weight: 900;
  letter-spacing: -0.03em;
  line-height: 1.15;
  color: #fff;
  overflow-wrap: anywhere;
}

.ov2-hero__meta {
  margin: 10px 0 0;
  color: #e6dccd;
  font-weight: 600;
  font-size: 1rem;
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
}

.ov2-hero__meta span {
  /* The global `* { color: #161310 }` paints every element directly, so the
     bare date/venue text inside these spans would not inherit the light
     colour set on .ov2-hero__meta. Set it here explicitly. */
  color: #e6dccd;
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.ov2-hero__meta svg {
  width: 16px;
  height: 16px;
  color: #d9b98a;
  flex: none;
}

.ov2-hero__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 16px;
}

.ov2-hchip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border-radius: 999px;
  padding: 5px 12px;
  font-size: 0.8rem;
  font-weight: 800;
  background: rgba(246, 240, 230, 0.1);
  color: #f6f0e6;
  border: 1px solid rgba(246, 240, 230, 0.18);
  text-decoration: none;
}

a.ov2-hchip:hover,
a.ov2-hchip:focus-visible {
  background: rgba(246, 240, 230, 0.2);
  color: #fff;
}

.ov2-hchip__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #7fd6a0;
}

.ov2-hchip--warn .ov2-hchip__dot {
  background: #f0b35a;
}

.ov2-hchip--live .ov2-hchip__dot {
  background: #ff7a85;
}

.ov2-hero__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 18px;
}

.ov2-hbtn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 34px;
  padding: 6px 13px;
  border-radius: 999px;
  font-weight: 700;
  font-size: 0.84rem;
  text-decoration: none;
  border: 1px solid transparent;
  white-space: nowrap;
}

.ov2-hbtn--light {
  background: #f6f0e6;
  color: #161310;
}

.ov2-hbtn--light:hover,
.ov2-hbtn--light:focus-visible {
  background: #fff;
  color: #161310;
}

.ov2-hbtn--outline {
  background: transparent;
  color: #f6f0e6;
  border-color: rgba(246, 240, 230, 0.45);
}

.ov2-hbtn--outline:hover,
.ov2-hbtn--outline:focus-visible {
  background: rgba(246, 240, 230, 0.12);
  color: #fff;
}

.ov2-timer {
  position: relative;
  z-index: 1;
  text-align: center;
}

.ov2-timer__cap {
  margin: 0 0 10px;
  color: #d9b98a;
  font-weight: 800;
  font-size: 0.86rem;
  letter-spacing: 0.03em;
}

.ov2-timer__cap--live {
  color: #ff9aa3;
}

.ov2-units {
  display: flex;
  gap: 10px;
  justify-content: center;
}

.ov2-unit {
  min-width: 86px;
  padding: 12px 10px 10px;
  border-radius: 18px;
  background: linear-gradient(180deg, rgba(246, 240, 230, 0.11), rgba(246, 240, 230, 0.05));
  border: 1px solid rgba(246, 240, 230, 0.16);
  position: relative;
  overflow: hidden;
  transition: border-color 0.25s ease;
}

.ov2-unit::before {
  content: "";
  position: absolute;
  inset-inline: 10px;
  top: 50%;
  height: 1px;
  background: rgba(246, 240, 230, 0.08);
  pointer-events: none;
}

.ov2-unit--sec {
  border-color: rgba(217, 185, 138, 0.32);
}

.ov2-unit__box {
  overflow: hidden;
}

.ov2-unit b {
  display: block;
  font-family: "Outfit", "Heebo", sans-serif;
  font-weight: 800;
  font-size: clamp(2.2rem, 3.6vw, 3.4rem);
  line-height: 1;
  color: #fff;
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.02em;
}

.ov2-unit.is-tick b {
  animation: ov2DigitTick 0.26s cubic-bezier(0.22, 1, 0.36, 1);
}

@keyframes ov2DigitTick {
  0% {
    transform: translateY(-14%);
    opacity: 0.65;
  }
  100% {
    transform: translateY(0);
    opacity: 1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ov2-unit.is-tick b {
    animation: none;
  }
}

.ov2-unit span {
  display: block;
  margin-top: 6px;
  color: #e6dccd;
  font-weight: 700;
  font-size: 0.84rem;
}

.ov2-timer__foot,
.ov2-timer__missing {
  margin: 10px 0 0;
  color: #cdbfae;
  font-size: 0.82rem;
  font-weight: 600;
}

.ov2-timer__missing {
  max-width: 280px;
  color: #e6dccd;
}

.ov2-timer__live {
  text-align: center;
  padding: 8px 10px;
}

.ov2-timer__big {
  font-size: clamp(2rem, 3.4vw, 3rem);
  font-weight: 900;
  color: #fff;
  line-height: 1.1;
}

.ov2-timer__sub {
  color: #e6dccd;
  font-weight: 600;
  margin-top: 6px;
}

.ov2-timer__stats {
  display: flex;
  gap: 10px;
  justify-content: center;
  margin-top: 14px;
}

.ov2-timer__stats div {
  min-width: 92px;
  padding: 10px;
  border-radius: 16px;
  background: rgba(246, 240, 230, 0.07);
  border: 1px solid rgba(246, 240, 230, 0.14);
}

.ov2-timer__stats b {
  display: block;
  font-family: "Outfit", "Heebo", sans-serif;
  font-size: 1.6rem;
  color: #fff;
}

.ov2-timer__stats span {
  color: #e6dccd;
  font-size: 0.8rem;
  font-weight: 700;
}

@media (max-width: 1180px) {
  .ov2-hero {
    grid-template-columns: 1fr;
  }
  .ov2-timer {
    justify-self: start;
    text-align: right;
  }
  .ov2-units,
  .ov2-timer__stats {
    justify-content: flex-start;
  }
  .ov2-timer__live {
    text-align: right;
    padding-inline: 0;
  }
}

@media (max-width: 600px) {
  .ov2-hero {
    padding: 20px 16px;
    border-radius: 22px;
    gap: 18px;
  }
  .ov2-timer {
    justify-self: stretch;
    text-align: center;
  }
  .ov2-timer__live {
    text-align: center;
  }
  .ov2-units {
    gap: 6px;
    justify-content: center;
  }
  .ov2-timer__stats {
    justify-content: center;
  }
  .ov2-unit {
    min-width: 0;
    flex: 1;
    padding: 10px 4px 8px;
    border-radius: 14px;
  }
  .ov2-unit b {
    font-size: 2rem;
  }
  .ov2-unit span {
    font-size: 0.76rem;
  }
  .ov2-hero__actions .ov2-hbtn {
    flex: 1;
  }
}
</style>
