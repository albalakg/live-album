<template>
  <div class="esw-page" dir="rtl">
    <header class="esw-topbar">
      <div class="esw-brand">
        <span class="esw-brand__mark" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3" y="5" width="18" height="14" rx="3" />
            <circle cx="12" cy="12" r="3.2" />
          </svg>
        </span>
        <span class="esw-brand__name">SnapShare</span>
      </div>

      <ol class="esw-steps" aria-label="שלבי הקמת האירוע">
        <li
          v-for="s in steps"
          :key="s.num"
          class="esw-step"
          :class="{ 'is-active': step === s.num, 'is-done': step > s.num }"
        >
          <button
            type="button"
            class="esw-step__btn"
            :disabled="s.num > maxVisitedStep"
            @click="goToStep(s.num)"
          >
            <span class="esw-step__num">{{ step > s.num ? "✓" : s.num }}</span>
            <span class="esw-step__lbl">{{ s.label }}</span>
          </button>
        </li>
      </ol>

      <div class="esw-top-actions">
        <router-link v-if="hasExistingEvent" to="/event" class="esw-exit">
          חזרה לסקירה
        </router-link>
      </div>
    </header>

    <main class="esw-main">
      <!-- STEP 1: EVENT TYPE -->
      <section v-if="step === 1" class="esw-card">
        <p class="esw-kicker">שלב 1 מתוך 4</p>
        <h1>איזה אירוע אתם מתכננים?</h1>
        <p class="esw-lede">
          סוג האירוע עוזר לנו להמליץ על הכלים, המשימות והתקציב המתאימים ביותר עבורכם. תמיד אפשר לשנות אחר כך.
        </p>

        <div class="esw-type-grid" role="radiogroup" aria-label="סוג האירוע">
          <button
            v-for="t in eventTypes"
            :key="t.id"
            type="button"
            role="radio"
            class="esw-type-card"
            :class="{ 'is-selected': form.eventType === t.id }"
            :aria-checked="form.eventType === t.id"
            @click="selectEventType(t.id)"
          >
            <span class="esw-type-ico" aria-hidden="true" v-html="iconSvg(t.icon)"></span>
            <strong>{{ t.label }}</strong>
            <small>{{ t.hint }}</small>
          </button>
        </div>

        <div class="esw-foot">
          <span class="esw-foot__hint">נבחר: <strong>{{ selectedTypeLabel }}</strong></span>
          <button type="button" class="esw-btn esw-btn--primary" @click="nextStep">
            המשך לפרטי האירוע ←
          </button>
        </div>
      </section>

      <!-- STEP 2: EVENT DETAILS & VENUE PICKER -->
      <section v-else-if="step === 2" class="esw-card">
        <p class="esw-kicker">שלב 2 מתוך 4</p>
        <h1>פרטי האירוע והמיקום</h1>
        <p class="esw-lede">
          אפשר למלא מה שכבר ידוע ולעדכן כל פרט בהמשך. בחרו מקום מהמפה או הקלידו ידנית.
        </p>

        <div class="esw-form-grid">
          <label class="esw-field esw-field--full">
            <span>שם האירוע *</span>
            <input
              v-model.trim="form.name"
              type="text"
              maxlength="255"
              class="esw-input"
              :placeholder="namePlaceholder"
            />
          </label>

          <div class="esw-field">
            <span id="esw-date-label">תאריך האירוע</span>
            <VueDatePicker
              v-model="form.date"
              class="esw-picker esw-picker--date"
              model-type="yyyy-MM-dd"
              format="dd/MM/yyyy"
              locale="he"
              :enable-time-picker="false"
              :min-date="minDate"
              :day-names="dayNames"
              :week-start="0"
              auto-apply
              :clearable="false"
              placeholder="DD/MM/YYYY"
              aria-labelledby="esw-date-label"
              :teleport="false"
            />
          </div>

          <div class="esw-field">
            <span id="esw-time-label">שעת קבלת פנים</span>
            <VueDatePicker
              v-model="form.time"
              class="esw-picker esw-picker--time"
              time-picker
              :is-24="true"
              model-type="HH:mm"
              format="HH:mm"
              locale="he"
              auto-apply
              :clearable="false"
              placeholder="HH:mm"
              select-text="בחר"
              cancel-text="בטל"
              aria-labelledby="esw-time-label"
              :teleport="false"
            />
          </div>

          <label class="esw-field">
            <span>מספר אורחים משוער</span>
            <DsSelect v-model="form.guestEstimate" class="esw-input">
              <option value="">עדיין לא יודעים</option>
              <option value="up-to-80">עד 80 אורחים</option>
              <option value="80-180">80–180 אורחים</option>
              <option value="180-350">180–350 אורחים</option>
              <option value="350+">מעל 350 אורחים</option>
            </DsSelect>
          </label>

          <label class="esw-field">
            <span>איפה אתם בתהליך?</span>
            <DsSelect v-model="form.stage" class="esw-input">
              <option value="just-started">רק התחלנו לתכנן</option>
              <option value="has-venue">יש תאריך ומקום</option>
              <option value="invites-soon">לקראת שליחת הזמנות</option>
              <option value="almost-there">האירוע ממש בקרוב</option>
            </DsSelect>
          </label>
        </div>

        <div class="esw-venue-block">
          <h2>מיקום האירוע</h2>
          <EventVenuePicker
            v-model:venue-name="form.venueName"
            v-model:venue-address="form.venueAddress"
            :guest-estimate="form.guestEstimate"
          />
        </div>

        <p v-if="detailsError" class="esw-err" role="alert">{{ detailsError }}</p>

        <div class="esw-foot">
          <button type="button" class="esw-btn esw-btn--ghost" @click="step = 1">
            → חזרה לסוג האירוע
          </button>
          <button type="button" class="esw-btn esw-btn--primary" @click="nextStep">
            המשך ליכולות המומלצות ←
          </button>
        </div>
      </section>

      <!-- STEP 3: RECOMMENDED CAPABILITIES -->
      <section v-else-if="step === 3" class="esw-card">
        <p class="esw-kicker">שלב 3 מתוך 4</p>
        <h1>אילו כלים תרצו בתפריט הניהול?</h1>
        <p class="esw-lede">{{ recommendationReason }}</p>

        <div class="esw-cap-bar">
          <button type="button" class="esw-pill-btn" @click="resetToRecommended">
            ברירת מחדל מומלצת ({{ recommendedTools.length }})
          </button>
          <button type="button" class="esw-pill-btn" @click="selectAllTools">
            בחר את כל הכלים ({{ availableTools.length }})
          </button>
          <span class="esw-cap-count">נבחרו {{ form.chosenTools.length }} כלים</span>
        </div>

        <div class="esw-cap-grid">
          <label
            v-for="tool in availableTools"
            :key="tool.id"
            class="esw-cap-item"
            :class="{ 'is-selected': isToolSelected(tool.id) }"
          >
            <input
              type="checkbox"
              :checked="isToolSelected(tool.id)"
              @change="toggleTool(tool.id)"
            />
            <span class="esw-cap-chk" aria-hidden="true">
              <svg v-if="isToolSelected(tool.id)" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                <path d="M5 12l5 5 9-10" />
              </svg>
            </span>
            <span class="esw-cap-body">
              <span class="esw-cap-head">
                <strong>{{ tool.name }}</strong>
                <em v-if="isToolRecommended(tool.id)" class="esw-badge-reco">מומלץ</em>
              </span>
              <small>{{ tool.desc }}</small>
              <span v-if="tool.paidNote" class="esw-cap-note">{{ tool.paidNote }}</span>
            </span>
          </label>
        </div>

        <p class="esw-reassure">
          התפריט יציג רק את הכלים שבחרתם. אפשר להוסיף או להסיר כלים בכל רגע מתוך «עריכת כלים» — הסרת כלי אף פעם לא מוחקת נתונים.
        </p>

        <div class="esw-foot">
          <button type="button" class="esw-btn esw-btn--ghost" @click="step = 2">
            → חזרה לפרטי האירוע
          </button>
          <button type="button" class="esw-btn esw-btn--primary" @click="nextStep">
            המשך לבחירת חבילה ←
          </button>
        </div>
      </section>

      <!-- STEP 4: OPTIONAL PLAN -->
      <section v-else class="esw-card">
        <p class="esw-kicker">שלב 4 מתוך 4 · אופציונלי</p>
        <h1>בחרו חבילה, או המשיכו בחינם</h1>
        <p class="esw-lede">
          אפשר להתחיל עכשיו בניסיון חינם בלי כרטיס אשראי, ולשדרג בכל רגע מתוך «חבילה». בכל החבילות מדובר בתשלום חד-פעמי לאירוע — בשדרוג משלמים רק את ההפרש.
        </p>

        <div class="esw-plan-grid">
          <article
            v-for="plan in planCards"
            :key="plan.id"
            class="esw-plan-card"
            :class="{ 'is-featured': plan.recommended }"
          >
            <div class="esw-plan-head">
              <h2>{{ plan.name }}</h2>
              <span v-if="plan.badge" class="esw-plan-badge">{{ plan.badge }}</span>
            </div>
            <div class="esw-plan-price">{{ plan.priceLabel }}</div>
            <p class="esw-plan-sub">{{ plan.sub }}</p>
            <ul class="esw-plan-list">
              <li v-for="feat in plan.features" :key="feat">✓ {{ feat }}</li>
            </ul>
            <button
              type="button"
              class="esw-btn esw-plan-cta"
              :class="plan.recommended ? 'esw-btn--primary' : 'esw-btn--outline'"
              :disabled="submitting"
              @click="finishWithPlan(plan.id)"
            >
              {{ submitting && pendingPlan === plan.id ? "מכין את האירוע…" : plan.cta }}
            </button>
          </article>
        </div>

        <div class="esw-addons-note">
          <strong>תוספות הודעות מראש (אופציונלי):</strong>
          WhatsApp Pro ב-₪129 · תוספת הודעות ב-₪59. ניתן לרכוש מתוך מסך החבילה או ההודעות בכל שלב.
        </div>

        <p v-if="submitError" class="esw-err" role="alert">{{ submitError }}</p>

        <div class="esw-foot">
          <button type="button" class="esw-btn esw-btn--ghost" :disabled="submitting" @click="step = 3">
            → חזרה ליכולות
          </button>
          <button
            type="button"
            class="esw-btn esw-btn--primary"
            :disabled="submitting"
            @click="finishWithPlan('demo')"
          >
            {{ submitting && pendingPlan === "demo" ? "פותח את האירוע…" : "דלג והמשך בחינם ←" }}
          </button>
        </div>
      </section>
    </main>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import VueDatePicker from "@vuepic/vue-datepicker";
import EventVenuePicker from "@/components/event/EventVenuePicker.vue";
import { SubscriptionTypesEnum } from "@/helpers/enums";
import Time from "@/helpers/time";
import DsSelect from "@snapshare/design/components/DsSelect.vue";
import {
  EVENT_TYPES,
  RECOMMENDATION_REASON_BY_TYPE,
  SETUP_PLAN_CARDS,
  buildWazeSearchUrl,
  clearSetupDraft,
  clearPaidSetupPending,
  markSetupDraftPendingPaid,
  getAvailableEventTools,
  getRecommendedTools,
  loadSetupDraft,
  encodeChosenTools,
  saveChosenTools,
  saveSetupDraft,
  type EventToolDefinition,
  type EventToolId,
  type EventTypeId,
} from "@/helpers/eventTools";

const TYPE_ICONS: Record<string, string> = {
  rings:
    '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="14" r="5.5"/><circle cx="15" cy="14" r="5.5"/><path d="M12 3l1.5 2.5h-3z"/></svg>',
  star:
    '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/></svg>',
  baby:
    '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M9 11h.01M15 11h.01M9 15c1.8 1.4 4.2 1.4 6 0M12 4c0-1.5 1.5-2 2.5-1"/></svg>',
  cake:
    '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 20h16v-7a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2z"/><path d="M4 15c2 1.5 3 1.5 4 0s2-1.5 4 0 3 1.5 4 0 2-1.5 4 0M12 11V7M12 4v.5"/></svg>',
  brief:
    '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 12h18"/></svg>',
  music:
    '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 18V6l11-2v12"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/></svg>',
  flag:
    '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 21V4M5 4h12l-2 4 2 4H5"/></svg>',
};

export default defineComponent({
  name: "EventSetupView",

  components: { DsSelect, EventVenuePicker, VueDatePicker },

  data() {
    const existing = this.$store.getters["event/getEvent"];
    const draft = loadSetupDraft();
    const initialType: EventTypeId =
      (existing?.event_type as EventTypeId) ||
      draft?.eventType ||
      "wedding";
    const initialTools =
      draft?.chosenTools?.length
        ? draft.chosenTools
        : getRecommendedTools(initialType);

    let initialDate = draft?.date || "";
    let initialTime = draft?.time || "19:30";
    if (!initialDate && existing?.starts_at) {
      const d = new Date(existing.starts_at);
      if (!Number.isNaN(d.getTime())) {
        initialDate = d.toISOString().slice(0, 10);
        initialTime = d.toTimeString().slice(0, 5);
      }
    }

    return {
      step: 1 as 1 | 2 | 3 | 4,
      maxVisitedStep: 1 as number,
      steps: [
        { num: 1 as const, label: "סוג האירוע" },
        { num: 2 as const, label: "פרטים ומקום" },
        { num: 3 as const, label: "יכולות" },
        { num: 4 as const, label: "חבילה" },
      ],
      eventTypes: EVENT_TYPES,
      planCards: SETUP_PLAN_CARDS,
      form: {
        eventType: initialType,
        name: existing?.name || draft?.name || "",
        date: initialDate,
        time: initialTime,
        guestEstimate: draft?.guestEstimate || existing?.config?.guest_estimate || "",
        stage: draft?.stage || existing?.config?.planning_stage || "just-started",
        venueName: existing?.config?.venue_name || draft?.venueName || "",
        venueAddress: existing?.config?.venue_address || draft?.venueAddress || "",
        chosenTools: initialTools as EventToolId[],
      },
      detailsError: "" as string,
      submitError: "" as string,
      submitting: false as boolean,
      pendingPlan: "" as string,
    };
  },

  computed: {
    hasExistingEvent(): boolean {
      return Boolean(this.$store.getters["event/getEvent"]?.id);
    },
    availableTools(): EventToolDefinition[] {
      return getAvailableEventTools();
    },
    recommendedTools(): EventToolId[] {
      return getRecommendedTools(this.form.eventType);
    },
    recommendedSet(): Set<EventToolId> {
      return new Set(this.recommendedTools);
    },
    recommendationReason(): string {
      return (
        RECOMMENDATION_REASON_BY_TYPE[this.form.eventType] ||
        RECOMMENDATION_REASON_BY_TYPE.wedding
      );
    },
    selectedTypeLabel(): string {
      return (
        this.eventTypes.find((t) => t.id === this.form.eventType)?.label ||
        "חתונה"
      );
    },
    namePlaceholder(): string {
      const opt = this.eventTypes.find((t) => t.id === this.form.eventType);
      return opt ? opt.suggestedName + "נועה ואיתי" : "שם האירוע";
    },
    minDate(): Date {
      const d = new Date();
      d.setDate(d.getDate() + 1);
      d.setHours(0, 0, 0, 0);
      return d;
    },
    dayNames(): string[] {
      return ["א", "ב", "ג", "ד", "ה", "ו", "ש"];
    },
  },

  methods: {
    iconSvg(key: string): string {
      return TYPE_ICONS[key] || TYPE_ICONS.rings;
    },
    selectEventType(id: EventTypeId) {
      const changed = this.form.eventType !== id;
      this.form.eventType = id;
      if (changed) {
        this.form.chosenTools = getRecommendedTools(id);
      }
    },
    goToStep(num: 1 | 2 | 3 | 4) {
      if (num <= this.maxVisitedStep) {
        this.step = num;
      }
    },
    nextStep() {
      this.detailsError = "";
      if (this.step === 2 && !this.form.name.trim()) {
        this.detailsError = "נא להזין שם לאירוע כדי להמשיך.";
        return;
      }
      saveSetupDraft({ ...this.form });
      if (this.step < 4) {
        this.step = (this.step + 1) as 1 | 2 | 3 | 4;
        if (this.step > this.maxVisitedStep) {
          this.maxVisitedStep = this.step;
        }
      }
    },
    isToolSelected(id: EventToolId): boolean {
      return this.form.chosenTools.includes(id);
    },
    isToolRecommended(id: EventToolId): boolean {
      return this.recommendedSet.has(id);
    },
    toggleTool(id: EventToolId) {
      if (this.form.chosenTools.includes(id)) {
        this.form.chosenTools = this.form.chosenTools.filter((t) => t !== id);
      } else {
        this.form.chosenTools = [...this.form.chosenTools, id];
      }
    },
    resetToRecommended() {
      this.form.chosenTools = [...this.recommendedTools];
    },
    selectAllTools() {
      this.form.chosenTools = this.availableTools.map((t) => t.id);
    },
    buildStartsAtIso(): string | undefined {
      if (!this.form.date) return undefined;
      const time = this.form.time || "19:30";
      const local = new Date(this.form.date + "T" + time + ":00");
      if (Number.isNaN(local.getTime()) || local.getTime() <= Date.now()) {
        return undefined;
      }
      return Time.toUTC(local);
    },
    async applyDetailsToCurrentEvent() {
      const ev = this.$store.getters["event/getEvent"];
      if (!ev?.id) return;
      saveChosenTools(this.form.chosenTools, ev.id);
      const waze = buildWazeSearchUrl(this.form.venueName, this.form.venueAddress);
      const payload: Record<string, unknown> = {
        name: this.form.name.trim() || ev.name || "האירוע שלי",
        event_type: this.form.eventType,
        config: {
          venue_name: this.form.venueName.trim(),
          venue_address: this.form.venueAddress.trim(),
          ...(waze ? { waze_link: waze } : {}),
          // JSON string so an empty tool selection survives multipart encoding.
          chosen_tools: encodeChosenTools(this.form.chosenTools),
          guest_estimate: this.form.guestEstimate || "",
          planning_stage: this.form.stage || "",
        },
      };
      const startsAt = this.buildStartsAtIso();
      if (startsAt) {
        payload.starts_at = startsAt;
      }
      await this.$store.dispatch("event/update", payload);
    },
    async finishWithPlan(planId: "demo" | "classic" | "premium") {
      this.submitError = "";
      this.submitting = true;
      this.pendingPlan = planId;
      saveSetupDraft({ ...this.form });
      saveChosenTools(this.form.chosenTools, this.$store.getters["event/getEvent"]?.id);

      try {
        if (planId === "demo") {
          if (!this.hasExistingEvent) {
            const created = await this.$store.dispatch("store/orderDemo", {
              subscription: SubscriptionTypesEnum.DEMO,
            });
            if (!created) {
              this.submitError = "לא הצלחנו לפתוח את אירוע הניסיון כרגע. נסו שוב.";
              return;
            }
            await this.$store.dispatch("user/getProfile");
          }
          await this.applyDetailsToCurrentEvent();
          clearSetupDraft();
          clearPaidSetupPending();
          this.$router.push("/event");
          return;
        }

        if (this.hasExistingEvent) {
          await this.applyDetailsToCurrentEvent();
        }
        if (!this.hasExistingEvent) {
          // New user paying straight from the wizard: the details stay in the
          // draft, marked as pending for this user's paid order, and the event
          // shell applies them once the payment has created the event.
          const userId = Number(this.$store.getters["user/getUser"]?.id || 0);
          markSetupDraftPendingPaid(userId, planId);
        }
        this.$router.push({ path: "/order", query: { subscription: planId } });
      } finally {
        this.submitting = false;
        this.pendingPlan = "";
      }
    },
  },
});
</script>

<style lang="scss" scoped>
.esw-page {
  min-height: 100vh;
  background: #f3eee6;
  color: #161310;
  display: flex;
  flex-direction: column;
}

.esw-topbar {
  position: sticky;
  top: 0;
  z-index: 20;
  background: #12100e;
  color: #f7f1e8;
  padding: 14px 24px;
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  gap: 18px;
}

.esw-brand {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  font-weight: 900;
  font-size: 1.08rem;
  color: #f7f1e8;
}

.esw-brand__mark {
  width: 34px;
  height: 34px;
  border-radius: 10px;
  background: rgba(201, 163, 106, 0.2);
  color: #e6c58f;
  display: grid;
  place-items: center;
}

.esw-steps {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  justify-content: center;
  gap: 8px;
  flex-wrap: wrap;
}

.esw-step__btn {
  border: 1px solid rgba(247, 241, 232, 0.2);
  background: transparent;
  color: #cfc4b4;
  border-radius: 999px;
  padding: 6px 14px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 0.85rem;
  font-weight: 700;
  cursor: pointer;
}

.esw-step__btn:disabled {
  opacity: 0.55;
  cursor: default;
}

.esw-step.is-active .esw-step__btn {
  background: #f7f1e8;
  color: #161310;
  border-color: #f7f1e8;
}

.esw-step.is-done .esw-step__btn {
  border-color: rgba(201, 163, 106, 0.55);
  color: #f7f1e8;
}

.esw-step__num {
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: rgba(247, 241, 232, 0.14);
  display: grid;
  place-items: center;
  font-size: 0.76rem;
  font-weight: 900;
}

.esw-step.is-active .esw-step__num {
  background: #161310;
  color: #f7f1e8;
}

.esw-step.is-done .esw-step__num {
  background: #1d6b3a;
  color: #fff;
}

.esw-exit {
  color: #f7f1e8;
  text-decoration: none;
  font-weight: 700;
  font-size: 0.86rem;
  padding: 7px 14px;
  border-radius: 999px;
  border: 1px solid rgba(247, 241, 232, 0.28);
}

.esw-exit:hover {
  background: rgba(247, 241, 232, 0.12);
}

.esw-main {
  width: min(980px, calc(100% - 32px));
  margin: 28px auto 56px;
}

.esw-card {
  background: #fffcfa;
  border-radius: 28px;
  padding: 32px;
  box-shadow: 0 18px 50px rgba(18, 16, 14, 0.08);
  border: 1px solid rgba(22, 19, 16, 0.09);
}

.esw-kicker {
  margin: 0 0 6px;
  font-size: 0.84rem;
  font-weight: 800;
  color: #7a5821;
}

.esw-card h1 {
  margin: 0;
  font-size: clamp(1.7rem, 3vw, 2.3rem);
  font-weight: 900;
  letter-spacing: -0.03em;
  color: #161310;
}

.esw-lede {
  margin: 10px 0 22px;
  color: #5b534b;
  font-size: 1rem;
  max-width: 52em;
}

.esw-type-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}

.esw-type-card {
  text-align: right;
  border: 1.5px solid rgba(22, 19, 16, 0.15);
  background: #fff;
  color: #161310;
  border-radius: 20px;
  padding: 18px;
  display: flex;
  flex-direction: column;
  gap: 6px;
  cursor: pointer;
  transition: border-color 0.15s ease, background 0.15s ease, transform 0.15s ease;
}

.esw-type-card:hover {
  border-color: rgba(22, 19, 16, 0.45);
  transform: translateY(-1px);
}

.esw-type-card.is-selected {
  background: #161310;
  border-color: #161310;
  color: #f7f1e8;
}

.esw-type-ico {
  width: 42px;
  height: 42px;
  border-radius: 12px;
  background: #f3eee6;
  color: #161310;
  display: grid;
  place-items: center;
  margin-bottom: 4px;
}

.esw-type-card.is-selected .esw-type-ico {
  background: rgba(247, 241, 232, 0.14);
  color: #e6c58f;
}

.esw-type-card strong {
  font-size: 1.05rem;
  font-weight: 800;
}

.esw-type-card small {
  font-size: 0.84rem;
  color: #5b534b;
}

.esw-type-card.is-selected small {
  color: #dfd4c4;
}

.esw-form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.esw-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.esw-field--full {
  grid-column: 1 / -1;
}

.esw-field > span {
  font-weight: 700;
  font-size: 0.92rem;
  color: #161310;
}

.esw-input {
  width: 100%;
  border: 1px solid rgba(22, 19, 16, 0.2);
  border-radius: 14px;
  padding: 11px 14px;
  font-size: 0.96rem;
  color: #161310;
  background: #fff;
}

/* Israeli date (DD/MM/YYYY) and 24h time pickers, styled like .esw-input. */
.esw-picker {
  width: 100%;
}
.esw-picker :deep(.dp__input) {
  width: 100%;
  border: 1px solid rgba(22, 19, 16, 0.2) !important;
  border-radius: 14px !important;
  /* Input text is LTR (digits) but right-aligned in RTL: use physical sides so the icon never overlaps the value. */
  padding: 11px 16px 11px 46px !important;
  font-size: 0.96rem;
  font-family: inherit;
  color: #161310 !important;
  background: #fff !important;
  direction: ltr;
  text-align: right;
}
.esw-picker :deep(.dp__input::placeholder) {
  color: #6b625a;
  opacity: 1;
}
/* Popup stays inside the field (not teleported) so it never spills past the viewport on mobile. */
.esw-picker :deep(.dp__menu) {
  color: #161310;
  border-radius: 14px;
  max-width: calc(100vw - 48px);
}
.esw-picker :deep(.dp__calendar_header_item) {
  color: #5e564e;
  font-weight: 700;
}

.esw-picker :deep(.dp__input_icon) {
  color: #5e564e;
  inset-inline-start: auto;
  right: auto;
  left: 16px;
  width: 18px;
  height: 18px;
  pointer-events: none;
}

.esw-input:focus {
  outline: 2px solid #8a6424;
  outline-offset: 1px;
  border-color: #8a6424;
}

.esw-venue-block {
  margin-top: 22px;
  padding-top: 18px;
  border-top: 1px solid rgba(22, 19, 16, 0.1);
}

.esw-venue-block h2 {
  margin: 0 0 12px;
  font-size: 1.12rem;
  font-weight: 800;
  color: #161310;
}

.esw-cap-bar {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}

.esw-pill-btn {
  border: 1px solid rgba(22, 19, 16, 0.18);
  background: #f3eee6;
  color: #161310;
  border-radius: 999px;
  padding: 7px 14px;
  font-size: 0.84rem;
  font-weight: 700;
  cursor: pointer;
}

.esw-pill-btn:hover {
  background: #161310;
  color: #f7f1e8;
}

.esw-cap-count {
  margin-inline-start: auto;
  font-size: 0.88rem;
  font-weight: 800;
  color: #5b534b;
}

.esw-cap-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.esw-cap-item {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px;
  border-radius: 18px;
  border: 1.5px solid rgba(22, 19, 16, 0.14);
  background: #fff;
  cursor: pointer;
  transition: border-color 0.15s ease, background 0.15s ease;
}

.esw-cap-item input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}

.esw-cap-item.is-selected {
  border-color: #161310;
  background: #faf6ef;
}

.esw-cap-chk {
  width: 22px;
  height: 22px;
  border-radius: 7px;
  border: 1.8px solid rgba(22, 19, 16, 0.35);
  background: #fff;
  color: #fff;
  display: grid;
  place-items: center;
  flex: none;
  margin-top: 2px;
}

.esw-cap-item.is-selected .esw-cap-chk {
  background: #161310;
  border-color: #161310;
  color: #f7f1e8;
}

.esw-cap-body {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.esw-cap-head {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.esw-cap-head strong {
  font-size: 0.96rem;
  color: #161310;
}

.esw-badge-reco {
  font-style: normal;
  font-size: 0.72rem;
  font-weight: 800;
  background: #f1e4cc;
  color: #5b3e11;
  padding: 2px 8px;
  border-radius: 999px;
}

.esw-cap-body small {
  font-size: 0.83rem;
  color: #5b534b;
  line-height: 1.4;
}

.esw-cap-note {
  font-size: 0.76rem;
  font-weight: 700;
  color: #6b4a16;
}

.esw-reassure {
  margin: 16px 0 0;
  padding: 12px 14px;
  border-radius: 14px;
  background: #f3eee6;
  color: #3f3831;
  font-size: 0.88rem;
  font-weight: 600;
}

.esw-plan-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 14px;
}

.esw-plan-card {
  border: 1.5px solid rgba(22, 19, 16, 0.14);
  background: #fff;
  border-radius: 22px;
  padding: 20px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.esw-plan-card.is-featured {
  border-color: #161310;
  box-shadow: 0 0 0 2px rgba(201, 163, 106, 0.55);
  background: #fffdf9;
}

.esw-plan-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.esw-plan-head h2 {
  margin: 0;
  font-size: 1.18rem;
  font-weight: 900;
  color: #161310;
}

.esw-plan-badge {
  font-size: 0.72rem;
  font-weight: 800;
  background: #161310;
  color: #f7f1e8;
  padding: 3px 9px;
  border-radius: 999px;
}

.esw-plan-price {
  font-size: 2rem;
  font-weight: 900;
  color: #161310;
  letter-spacing: -0.03em;
}

.esw-plan-sub {
  margin: 0;
  font-size: 0.84rem;
  color: #5b534b;
}

.esw-plan-list {
  list-style: none;
  margin: 8px 0 14px;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: 0.86rem;
  color: #2f2a25;
}

.esw-plan-cta {
  margin-top: auto;
  width: 100%;
  justify-content: center;
}

.esw-addons-note {
  margin-top: 16px;
  padding: 12px 16px;
  border-radius: 14px;
  background: #f3eee6;
  color: #3f3831;
  font-size: 0.88rem;
}

.esw-err {
  margin: 14px 0 0;
  color: #9a3036;
  font-weight: 800;
  font-size: 0.92rem;
}

.esw-foot {
  margin-top: 26px;
  padding-top: 18px;
  border-top: 1px solid rgba(22, 19, 16, 0.1);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}

.esw-foot__hint {
  color: #5b534b;
  font-size: 0.92rem;
}

.esw-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border-radius: 999px;
  padding: 11px 22px;
  font-weight: 800;
  font-size: 0.94rem;
  cursor: pointer;
  border: 1.5px solid transparent;
  transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.esw-btn:disabled {
  opacity: 0.6;
  cursor: wait;
}

.esw-btn--primary {
  background: #161310;
  color: #f7f1e8;
}

.esw-btn--primary:hover:not(:disabled) {
  background: #2c2621;
  color: #fff;
}

.esw-btn--ghost {
  background: #f3eee6;
  color: #161310;
}

.esw-btn--ghost:hover:not(:disabled) {
  background: #e5ddd1;
}

.esw-btn--outline {
  background: #fff;
  color: #161310;
  border-color: rgba(22, 19, 16, 0.28);
}

.esw-btn--outline:hover:not(:disabled) {
  background: #161310;
  color: #f7f1e8;
  border-color: #161310;
}

@media (max-width: 820px) {
  .esw-topbar {
    grid-template-columns: 1fr;
    justify-items: center;
    padding: 12px 14px;
    gap: 10px;
  }
  .esw-card {
    padding: 22px 18px;
    border-radius: 22px;
  }
  .esw-type-grid,
  .esw-plan-grid,
  .esw-cap-grid,
  .esw-form-grid {
    grid-template-columns: 1fr;
  }
  .esw-foot .esw-btn {
    width: 100%;
  }
}

/* Explicit child colors to override global * { color: #161310 } on dark surfaces */
.esw-brand__name { color: #f7f1e8; }
.esw-brand__mark svg { color: #e6c58f; }
.esw-step__lbl { color: #d8cebf; }
.esw-step__num { color: #f7f1e8; }
.esw-step.is-active .esw-step__lbl { color: #161310; }
.esw-step.is-active .esw-step__num { color: #f7f1e8; }
.esw-step.is-done .esw-step__lbl { color: #f7f1e8; }
.esw-step.is-done .esw-step__num { color: #fff; }
.esw-type-card strong { color: #161310; }
.esw-type-card.is-selected strong { color: #f7f1e8; }
.esw-type-card.is-selected small { color: #dfd4c4; }
.esw-type-card.is-selected .esw-type-ico svg { color: #e6c58f; }
.esw-cap-item.is-selected .esw-cap-chk svg { color: #f7f1e8; }
.esw-foot__hint strong { color: #161310; }
.esw-btn--primary { color: #f7f1e8; }
.esw-plan-badge { color: #f7f1e8; }
</style>
