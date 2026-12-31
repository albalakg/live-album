<template>
  <section class="pass" aria-label="כרטיס המארח והחבילה">
    <div class="pass-main">
      <svg class="garland" viewBox="0 0 760 70" preserveAspectRatio="none" aria-hidden="true">
        <path d="M40 14 Q380 48 720 14" fill="none" stroke="rgba(22,19,16,.35)" stroke-width="1.5" />
        <path d="M48 15 L81 18 L64 41 Z" fill="#fff8ec" />
        <path d="M97 19 L129 22 L113 46 Z" fill="#6f5bd1" />
        <path d="M145 23 L178 25 L161 49 Z" fill="#fff8ec" />
        <path d="M194 26 L226 28 L210 52 Z" fill="#147f78" />
        <path d="M242 28 L275 29 L259 54 Z" fill="#ffdc70" />
        <path d="M291 30 L323 31 L307 55 Z" fill="#fff8ec" />
        <path d="M339 31 L372 31 L356 56 Z" fill="#161310" />
        <path d="M388 31 L421 31 L404 56 Z" fill="#6f5bd1" />
        <path d="M437 31 L469 30 L453 55 Z" fill="#fff8ec" />
        <path d="M485 29 L518 28 L501 54 Z" fill="#147f78" />
        <path d="M534 28 L566 26 L550 52 Z" fill="#ffdc70" />
        <path d="M582 25 L615 23 L599 49 Z" fill="#6f5bd1" />
        <path d="M631 22 L663 19 L647 46 Z" fill="#fff8ec" />
        <path d="M679 18 L712 16 L696 42 Z" fill="#147f78" />
      </svg>

      <span class="confetti-bit c1" aria-hidden="true"></span>
      <span class="confetti-bit c2" aria-hidden="true"></span>
      <span class="confetti-bit c3" aria-hidden="true"></span>
      <span class="confetti-bit c4" aria-hidden="true"></span>
      <span class="confetti-bit c5" aria-hidden="true"></span>

      <div class="pass-main-in">
        <div class="photo-stack" aria-hidden="true">
          <div class="mini-polaroid back-a">
            <div class="mini-art">
              <svg viewBox="0 0 120 120">
                <rect width="120" height="120" fill="#cfc3f5" />
                <path d="M42 65c0 18 12 22 16 45M78 58c0 20-14 28-18 52" fill="none" stroke="#3e306e" stroke-width="2" />
                <circle cx="60" cy="48" r="16" fill="#f4c477" />
              </svg>
            </div>
          </div>
          <div class="mini-polaroid back-b">
            <div class="mini-art">
              <svg viewBox="0 0 120 120">
                <rect width="120" height="120" fill="#b9e6dc" />
                <circle cx="22" cy="24" r="5" fill="#fff" />
                <circle cx="98" cy="30" r="4" fill="#fff" />
                <rect x="38" y="46" width="44" height="36" rx="4" fill="#fff8ec" />
                <circle cx="60" cy="64" r="10" fill="#e97883" />
              </svg>
            </div>
          </div>
          <div class="polaroid">
            <span class="tape"></span>
            <div class="avatar">{{ initials }}</div>
            <div class="cap">כרטיס מארח/ת</div>
            <span class="sticker">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#161310" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4z" />
                <path d="M19 15l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z" />
              </svg>
            </span>
          </div>
          <span class="fun-sticker">הכוכב/ת<br />של הערב</span>
        </div>

        <div class="who">
          <p class="kicker">הפרופיל שלי · <bdi>SnapShare</bdi></p>
          <h1>{{ displayName }}</h1>
          <p class="mail"><bdi>{{ email }}</bdi></p>

          <dl class="fields">
            <div>
              <dt>מארח/ת</dt>
              <dd>{{ displayName }}</dd>
            </div>
            <div v-if="eventName">
              <dt>אירוע</dt>
              <dd>{{ eventName }}</dd>
            </div>
            <div v-if="eventDateLabel">
              <dt>תאריך</dt>
              <dd><bdi>{{ eventDateLabel }}</bdi></dd>
            </div>
          </dl>

          <p v-if="eventChip" class="event-chip">
            <svg viewBox="0 0 24 24" fill="#e0646e" aria-hidden="true">
              <path d="M12 21s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 11c0 5.6-7 10-7 10z" />
            </svg>
            <span>{{ eventChip }}</span>
          </p>

          <div class="hero-actions">
            <router-link v-if="hasEvent" class="btn dark" to="/event">לאירוע שלי</router-link>
            <router-link v-else class="btn dark" to="/order">רכשו עכשיו</router-link>
            <button class="btn light" type="button" @click="scrollToDetails">עריכת פרטים</button>
          </div>
        </div>
      </div>
    </div>

    <div class="tear" aria-hidden="true">
      <span class="notch start"></span>
      <span class="notch end"></span>
    </div>

    <ProfileSubscriptionCard />
  </section>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import ProfileSubscriptionCard from "./ProfileSubscriptionCard.vue";
import { formatEventChipDate } from "@/helpers/profileDate";

export default defineComponent({
  name: "ProfileTicket",

  components: {
    ProfileSubscriptionCard,
  },

  computed: {
    firstName(): string {
      return this.$store.getters["user/getFirstName"] || "";
    },
    lastName(): string {
      return this.$store.getters["user/getLastName"] || "";
    },
    displayName(): string {
      return `${this.firstName} ${this.lastName}`.trim() || "הפרופיל שלי";
    },
    email(): string {
      return this.$store.getters["user/getEmail"] || "";
    },
    initials(): string {
      const first = this.firstName.trim().charAt(0);
      const last = this.lastName.trim().charAt(0);
      return `${first}${last}` || "🙂";
    },
    eventName(): string {
      return this.$store.getters["event/getEventName"] || "";
    },
    eventDateLabel(): string {
      return formatEventChipDate(this.$store.getters["event/getEventDate"]);
    },
    eventChip(): string {
      if (!this.eventName && !this.eventDateLabel) return "";
      if (this.eventName && this.eventDateLabel) {
        return `${this.eventName} · ${this.eventDateLabel}`;
      }
      return this.eventName || this.eventDateLabel;
    },
    hasEvent(): boolean {
      return this.$store.getters["event/getEventStatus"] !== null;
    },
  },

  methods: {
    scrollToDetails() {
      const details = document.getElementById("details");
      const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      details?.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "start" });
      window.setTimeout(() => {
        const first = document.getElementById("profile-first-name") as HTMLInputElement | null;
        first?.focus({ preventScroll: true });
      }, reduce ? 0 : 420);
    },
  },
});
</script>

<style lang="scss" scoped>
.pass {
  display: grid;
  grid-template-columns: minmax(0, 1.55fr) 22px minmax(280px, 0.9fr);
  align-items: stretch;
  filter: drop-shadow(0 22px 30px rgba(92, 47, 55, 0.2));
}

.pass-main {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  min-width: 0;
  padding: 72px 36px 32px;
  border-start-start-radius: 30px;
  border-end-start-radius: 30px;
  background: linear-gradient(245deg, #ed7582 0%, #ef8274 28%, #f39d65 63%, #f1bc62 100%);
}

.pass-main::before {
  content: "";
  position: absolute;
  inset: 11px;
  border: 1.5px dashed rgba(255, 248, 236, 0.78);
  border-start-start-radius: 22px;
  border-end-start-radius: 22px;
  pointer-events: none;
  z-index: 1;
}

.garland {
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 70px;
  z-index: 1;
  pointer-events: none;
}

.confetti-bit {
  position: absolute;
  z-index: 1;
  width: 8px;
  height: 12px;
  border-radius: 2px;
  opacity: 0.85;
  pointer-events: none;
}
.c1 { top: 86px; left: 28px; background: #6f5bd1; transform: rotate(18deg); }
.c2 { top: 128px; right: 42px; background: #147f78; transform: rotate(-22deg); }
.c3 { bottom: 48px; left: 54px; background: #fff8ec; transform: rotate(12deg); }
.c4 { bottom: 78px; right: 28px; background: #ffdc70; width: 10px; height: 10px; border-radius: 50%; }
.c5 { top: 210px; left: 18px; background: #161310; width: 6px; height: 6px; border-radius: 50%; }

.pass-main-in {
  position: relative;
  z-index: 2;
  display: grid;
  grid-template-columns: 250px minmax(0, 1fr);
  gap: 28px;
  align-items: center;
}

.photo-stack {
  position: relative;
  width: 250px;
  height: 228px;
  justify-self: center;
}

.mini-polaroid {
  position: absolute;
  top: 22px;
  width: 112px;
  padding: 7px 7px 5px;
  background: #fffdf8;
  border-radius: 5px;
  box-shadow: 0 10px 22px rgba(70, 30, 35, 0.18);
  transition: transform 0.35s cubic-bezier(0.2, 0.8, 0.2, 1);
}

.mini-art svg {
  display: block;
  width: 100%;
  height: 98px;
  border-radius: 2px;
}

.back-a { right: 0; transform: rotate(13deg); }
.back-b { left: 0; top: 38px; transform: rotate(-14deg); }

.polaroid {
  position: absolute;
  left: 50%;
  top: 24px;
  z-index: 2;
  padding: 9px 9px 7px;
  background: #fff;
  border-radius: 6px;
  box-shadow: 0 16px 30px rgba(70, 30, 35, 0.27);
  transform: translateX(-50%) rotate(-3deg);
  transition: transform 0.35s cubic-bezier(0.2, 0.8, 0.2, 1);
}

.tape {
  position: absolute;
  top: -11px;
  left: 50%;
  width: 68px;
  height: 22px;
  transform: translateX(-50%) rotate(3deg);
  background: rgba(207, 195, 245, 0.88);
}

.avatar {
  position: relative;
  width: 128px;
  height: 128px;
  display: grid;
  place-items: center;
  border-radius: 3px;
  background: radial-gradient(circle at 50% 40%, #2d2540 0, #19151f 72%);
  color: #fff8ec;
  font-weight: 900;
  font-size: 46px;
  letter-spacing: -0.02em;
}

.avatar::before {
  content: "";
  position: absolute;
  inset: 9px;
  border: 1.5px dashed rgba(255, 220, 112, 0.75);
  border-radius: 50%;
}

.cap {
  margin-top: 5px;
  text-align: center;
  font-weight: 700;
  font-size: 13px;
  color: #3a332d;
}

.sticker {
  position: absolute;
  right: -16px;
  bottom: 20px;
  width: 42px;
  height: 42px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #ffdc70;
  border: 3px solid #fff;
  box-shadow: 0 5px 12px rgba(40, 20, 20, 0.2);
}

.fun-sticker {
  position: absolute;
  z-index: 3;
  left: -6px;
  bottom: -12px;
  width: 72px;
  height: 72px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #6551c7;
  color: #fff;
  text-align: center;
  font-size: 12px;
  line-height: 1.15;
  font-weight: 900;
  transform: rotate(-12deg);
  border: 3px solid #fff8ec;
  box-shadow: 0 7px 15px rgba(50, 30, 100, 0.25);
  transition: transform 0.3s;
}

.photo-stack:hover .back-a { transform: translate(8px, -5px) rotate(18deg); }
.photo-stack:hover .back-b { transform: translate(-8px, -3px) rotate(-19deg); }
.photo-stack:hover .polaroid { transform: translateX(-50%) translateY(-5px) rotate(0deg); }
.photo-stack:hover .fun-sticker { transform: rotate(6deg) scale(1.06); }

.who { min-width: 0; }

.kicker {
  display: inline-flex;
  margin: 0;
  padding: 5px 13px;
  border-radius: 999px;
  background: rgba(255, 248, 236, 0.78);
  color: #3b2420;
  font-size: 13px;
  font-weight: 800;
  transform: rotate(-1.5deg);
}

.who h1 {
  margin: 12px 0 6px;
  font-size: clamp(34px, 4.2vw, 56px);
  line-height: 1.05;
  font-weight: 900;
  letter-spacing: -0.035em;
  color: #161310;
  overflow-wrap: anywhere;
}

.mail {
  margin: 0;
  color: #2b211d;
  font-weight: 600;
  font-size: 15px;
  overflow-wrap: anywhere;
}

.fields {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px 14px;
  margin: 16px 0 0;
}

.fields div {
  min-width: 0;
  padding: 8px 10px;
  border-radius: 12px;
  background: rgba(255, 248, 236, 0.42);
}

.fields dt {
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.08em;
  color: #5a3a32;
}

.fields dd {
  margin: 2px 0 0;
  font-weight: 800;
  font-size: 14px;
  color: #161310;
  overflow-wrap: anywhere;
}

.event-chip {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin: 14px 0 0;
  padding: 7px 13px;
  border-radius: 999px;
  background: #fffaf3;
  color: #30221e;
  font-weight: 700;
  font-size: 13.5px;
  box-shadow: 0 4px 10px rgba(80, 30, 30, 0.1);
  transform: rotate(1deg);
}

.event-chip svg { width: 15px; height: 15px; flex: none; }

.hero-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 20px;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 42px;
  padding: 9px 18px;
  border: 0;
  border-radius: 999px;
  font: inherit;
  font-weight: 800;
  text-decoration: none;
  cursor: pointer;
}

.btn:focus-visible {
  outline: 3px solid #161310;
  outline-offset: 2px;
}

.btn.dark { background: #161310; color: #fff8ec; }
.btn.light { background: rgba(255, 250, 243, 0.9); color: #161310; }
.btn:hover { transform: translateY(-1px); }

.tear {
  position: relative;
  background:
    linear-gradient(#19151c, #19151c) left / 50% 100% no-repeat,
    linear-gradient(#f1bc62, #ed7582) right / 50% 100% no-repeat;
}

.tear::before {
  content: "";
  position: absolute;
  top: 18px;
  bottom: 18px;
  left: 50%;
  border-left: 2px dashed rgba(255, 248, 236, 0.85);
  transform: translateX(-50%);
}

.notch {
  position: absolute;
  left: 50%;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--ivory, #f3eee6);
  transform: translateX(-50%);
  z-index: 3;
  box-shadow: inset 0 0 0 1px rgba(22, 19, 16, 0.06);
}
.notch.start { top: -14px; }
.notch.end { bottom: -14px; }

@media (max-width: 1100px) {
  .pass {
    grid-template-columns: minmax(0, 1fr);
    grid-template-rows: auto 22px auto;
  }

  .pass-main {
    border-radius: 26px 26px 0 0;
    padding: 64px 28px 28px;
  }

  .pass-main::before {
    border-radius: 18px 18px 0 0;
  }

  .tear {
    background:
      linear-gradient(#19151c, #19151c) bottom / 100% 50% no-repeat,
      linear-gradient(#f1bc62, #ed7582) top / 100% 50% no-repeat;
  }

  .tear::before {
    top: 50%;
    bottom: auto;
    left: 18px;
    right: 18px;
    border-left: 0;
    border-top: 2px dashed rgba(255, 248, 236, 0.85);
    transform: translateY(-50%);
  }

  .notch {
    top: 50%;
    transform: translateY(-50%);
  }
  .notch.start { left: -14px; right: auto; }
  .notch.end { left: auto; right: -14px; bottom: auto; }
}

@media (max-width: 760px) {
  .pass-main { padding: 56px 18px 22px; }
  .pass-main-in {
    grid-template-columns: minmax(0, 1fr);
    justify-items: center;
    text-align: center;
    gap: 18px;
  }
  .photo-stack { width: 230px; height: 196px; }
  .avatar { width: 108px; height: 108px; font-size: 40px; }
  .mini-polaroid { width: 94px; }
  .mini-art svg { height: 82px; }
  .who { width: 100%; }
  .who h1 { font-size: 38px; }
  .fields { grid-template-columns: minmax(0, 1fr); }
  .hero-actions, .event-chip { justify-content: center; }
  .fun-sticker { width: 60px; height: 60px; font-size: 11px; }
}

@media (prefers-reduced-motion: reduce) {
  .mini-polaroid,
  .polaroid,
  .fun-sticker,
  .btn {
    transition: none;
  }
  .photo-stack:hover .back-a,
  .photo-stack:hover .back-b,
  .photo-stack:hover .polaroid,
  .photo-stack:hover .fun-sticker,
  .btn:hover {
    transform: none;
  }
  .photo-stack:hover .polaroid {
    transform: translateX(-50%) rotate(-3deg);
  }
}
</style>
