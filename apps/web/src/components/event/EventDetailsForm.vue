<template>
  <form @submit.prevent="submit()" class="event-form">
    <div class="card details-card">
      <div class="details-grid">
        <div class="fields">
          <label class="field">
            <span>שם האירוע</span>
            <input v-model="form.name" class="txt" type="text" />
            <small v-if="errors.name" class="hint hint--error">{{ errors.name }}</small>
          </label>

          <label class="field">
            <span>שמות הזוג / בעלי השמחה</span>
            <input
              v-model="form.couple_names"
              class="txt"
              type="text"
              maxlength="255"
              placeholder="לדוגמה: נועה וגל"
            />
            <small class="hint">משמש בהודעות ובהזמנות. אם ריק — ייעשה שימוש בשם האירוע.</small>
          </label>

          <div class="field" :class="{ disabled: !isPending }">
            <span>תאריך ושעת קבלת פנים</span>
            <VueDatePicker
              :disabled="!isPending"
              class="date-picker"
              :min-date="minDate"
              locale="he"
              :format="format"
              v-model="form.starts_at"
              select-text="בחר"
              cancel-text="בטל"
              :day-names="days"
            />
            <small class="hint" v-show="!isPending">
              ניתן לשנות את התאריך רק בסטטוס ממתין
            </small>
            <small class="hint hint--error" v-if="errors.starts_at">{{ errors.starts_at }}</small>
          </div>

          <div class="field">
            <span>
              סוג האירוע
              <em class="neu">הצעה חדשה</em>
            </span>
            <div class="type-pills">
              <button
                v-for="t in eventTypes"
                :key="t.id"
                type="button"
                class="pill"
                :class="{ on: form.event_type === t.id }"
                @click="form.event_type = t.id"
              >
                {{ t.label }}
              </button>
            </div>
          </div>

          <label class="field">
            <span>טקסט ברכה</span>
            <textarea
              v-model="form.welcome_text"
              class="txt area"
              rows="3"
              maxlength="255"
              placeholder="תעלו ותשתפו"
            ></textarea>
            <small class="hint">מופיע לאורחים בעמוד ההעלאה.</small>
          </label>
        </div>

        <div
          class="cover"
          :class="{ 'cover--empty': !previewUrl, 'is-dragging': isDragging }"
          :style="previewUrl ? { backgroundImage: `url(${previewUrl})` } : undefined"
          role="button"
          tabindex="0"
          @dragenter.prevent="isDragging = true"
          @dragover.prevent="isDragging = true"
          @dragleave.prevent="isDragging = false"
          @drop.prevent="onDrop"
          @click="openFilePicker"
          @keydown.enter.prevent="openFilePicker"
          @keydown.space.prevent="openFilePicker"
        >
          <input
            ref="fileInput"
            type="file"
            accept="image/*"
            hidden
            @change="onFileInput"
          />
          <div v-if="!previewUrl" class="cover-empty">
            <span class="material-symbols-outlined" aria-hidden="true">add_photo_alternate</span>
            <strong>העלאת תמונת כיסוי</strong>
            <span>לחצו או גררו תמונה לכאן</span>
          </div>
          <button v-else type="button" class="cover-swap" @click.stop="openFilePicker">
            החלפת תמונת הכיסוי
          </button>
        </div>
      </div>
    </div>

    <div class="card venue-card">
      <h2 class="card-title">מקום וקישורים</h2>
      <p class="card-lede">בחרו מקום מהמפה או הקלידו ידנית. פרטים אלה מופיעים בהודעות לאורחים כברירת מחדל.</p>
      <EventVenuePicker
        v-model:venue-name="form.venue_name"
        v-model:venue-address="form.venue_address"
        @select-venue="onVenuePicked"
      />
      <div class="venue-grid">
        <label class="field">
          <span>קישור Waze</span>
          <input
            v-model="form.waze_link"
            class="txt"
            type="url"
            maxlength="500"
            placeholder="https://waze.com/ul?q=..."
            dir="ltr"
          />
          <small class="hint">אם ריק — ייווצר אוטומטית משם המקום והכתובת.</small>
          <small v-if="errors.waze_link" class="hint hint--error">{{ errors.waze_link }}</small>
        </label>
      </div>
    </div>

    <div class="card gifts-card">
      <h2 class="card-title">מתנות</h2>
      <p class="card-lede">קישור חיצוני לאורחים שרוצים להעביר מתנה. כבוי כברירת מחדל.</p>
      <p v-if="giftPaymentsOn" class="card-lede">
        תשלומי מתנה באתר זמינים בעמוד
        <router-link to="/event/gifts">מתנות</router-link>.
      </p>

      <div class="gift-toggle-row">
        <div>
          <strong>הצגת מתנה לאורחים</strong>
          <small class="hint">כשכבוי, אזור המתנה מוסתר בדף האירוע וקישור המתנה לא זמין בהודעות.</small>
        </div>
        <MainCheckbox :value="form.gift_enabled" @onClick="form.gift_enabled = !form.gift_enabled" />
      </div>

      <div class="field">
        <span>אופן קבלת המתנה</span>
        <div class="type-pills">
          <button
            v-for="opt in giftModeOptions"
            :key="opt.value"
            type="button"
            class="pill"
            :class="{ on: form.gift_mode === opt.value }"
            @click="form.gift_mode = opt.value"
          >
            {{ opt.label }}
          </button>
        </div>
      </div>

      <label class="field">
        <span>קישור למתנה (Bit / PayBox / העברה בנקאית)</span>
        <input
          v-model="form.gift_link"
          class="txt"
          type="url"
          maxlength="500"
          placeholder="https://"
          dir="ltr"
        />
        <small class="hint">רק קישורי https, עד 500 תווים. דוגמאות:</small>
        <ul class="gift-examples">
          <li>Bit: <span dir="ltr">https://www.bitpay.co.il/app/me/XXXXXXXX</span></li>
          <li>PayBox: <span dir="ltr">https://payboxapp.page.link/XXXXXXXX</span></li>
          <li>דף העברה בנקאית: <span dir="ltr">https://www.example-bank.co.il/transfer</span></li>
        </ul>
        <small v-if="errors.gift_link" class="hint hint--error">{{ errors.gift_link }}</small>
        <small v-if="giftWarning" class="hint hint--warn">{{ giftWarning }}</small>
      </label>
    </div>

    <div class="details-save-dock">
      <div class="details-save-spacer" aria-hidden="true"></div>
      <EventDetailsSaveBar :dirty="isDirty" :saving="loading" :saved="saved" />
    </div>
  </form>
</template>

<script lang="ts">
import EventDetailsSaveBar from "@/components/event/EventDetailsSaveBar.vue";
import EventVenuePicker from "@/components/event/EventVenuePicker.vue";
import MainCheckbox from "@/components/library/inputs/MainCheckbox.vue";
import { defineComponent } from "vue";
import { IEvent } from "@/helpers/interfaces";
import Time from "@/helpers/time";
import { notify } from "@/helpers/notify";
import { QR_EVENT_TYPES } from "@/helpers/qrCardCatalog";
import { GIFT_MODE_EXTERNAL, giftLinkError, giftsAreActive } from "@/helpers/gifts";
import { isGiftPaymentsEnabled } from "@/helpers/features";

export default defineComponent({
  name: "EventDetailsForm",

  components: {
    EventDetailsSaveBar,
    EventVenuePicker,
    MainCheckbox,
  },

  data() {
    return {
      form: {
        name: "" as string,
        starts_at: "" as string,
        image: null as File | null,
        event_type: "" as string,
        welcome_text: "" as string,
        couple_names: "" as string,
        venue_name: "" as string,
        venue_address: "" as string,
        waze_link: "" as string,
        gift_link: "" as string,
        gift_enabled: false as boolean,
        gift_mode: GIFT_MODE_EXTERNAL as string,
      },
      giftModeOptions: [{ label: "קישור חיצוני", value: GIFT_MODE_EXTERNAL }],
      errors: {
        name: "" as string,
        starts_at: "" as string,
        waze_link: "" as string,
        gift_link: "" as string,
      },
      imageExists: false as boolean,
      localPreviewUrl: "" as string,
      isDragging: false as boolean,
      days: ["ראשון", "שני", "שלישי", "רביעי", "חמישי", "שישי", "שבת"],
      format: "dd/MM/yyyy HH:mm",
      loading: false as boolean,
      eventTypes: QR_EVENT_TYPES,
      savedSnapshot: "" as string,
      saved: false as boolean,
      savedTimer: 0 as number,
    };
  },

  watch: {
    event() {
      this.setEvent();
    },
    isDirty(val: boolean) {
      if (val) this.saved = false;
    },
  },

  created() {
    this.setEvent();
  },

  beforeUnmount() {
    this.revokeLocalPreview();
    if (this.savedTimer) window.clearTimeout(this.savedTimer);
  },

  computed: {
    minDate(): Date {
      return new Date();
    },
    event(): IEvent {
      return this.$store.getters["event/getEvent"];
    },
    isPending(): boolean {
      return this.$store.getters["event/isEventPending"];
    },
    previewUrl(): string {
      if (this.localPreviewUrl) return this.localPreviewUrl;
      if (this.imageExists && this.event?.image && this.event?.fullPath) {
        return this.event.fullPath;
      }
      return "";
    },
    isDirty(): boolean {
      return this.currentSnapshot !== this.savedSnapshot || Boolean(this.form.image);
    },
    currentSnapshot(): string {
      return JSON.stringify({
        name: this.form.name,
        starts_at: this.form.starts_at || "",
        event_type: this.form.event_type || "",
        welcome_text: this.form.welcome_text || "",
        couple_names: this.form.couple_names || "",
        venue_name: this.form.venue_name || "",
        venue_address: this.form.venue_address || "",
        waze_link: this.form.waze_link || "",
        gift_link: this.form.gift_link || "",
        gift_enabled: this.form.gift_enabled,
        gift_mode: this.form.gift_mode || GIFT_MODE_EXTERNAL,
      });
    },
    giftPaymentsOn(): boolean {
      return isGiftPaymentsEnabled();
    },
    giftWarning(): string {
      if (!this.form.gift_enabled) return "";
      if (giftsAreActive({ gift_enabled: true, gift_mode: this.form.gift_mode, gift_link: this.form.gift_link })) {
        return "";
      }
      return "המתנות מופעלות, אבל אין קישור תקין. עד שיוגדר קישור https האורחים לא יראו את המתנה.";
    },
  },

  methods: {
    setEvent() {
      this.form.name = this.event?.name ?? "";
      this.form.starts_at = this.event?.starts_at ?? "";
      this.form.event_type = this.event?.event_type || "";
      this.form.welcome_text = this.event?.config?.welcome_text || "";
      this.form.couple_names = this.event?.config?.couple_names || "";
      this.form.venue_name = this.event?.config?.venue_name || "";
      this.form.venue_address = this.event?.config?.venue_address || "";
      this.form.waze_link = this.event?.config?.waze_link || "";
      this.form.gift_link = this.event?.config?.gift_link || "";
      this.form.gift_enabled = Boolean(this.event?.config?.gift_enabled);
      this.form.gift_mode = this.event?.config?.gift_mode || GIFT_MODE_EXTERNAL;
      this.imageExists = Boolean(this.event?.image);
      if (!this.form.image) this.revokeLocalPreview();
      this.$nextTick(() => {
        this.savedSnapshot = this.currentSnapshot;
      });
    },

    isHttpsLink(value: string): boolean {
      const v = (value || "").trim();
      return v === "" || /^https:\/\//i.test(v);
    },

    openFilePicker() {
      (this.$refs.fileInput as HTMLInputElement | undefined)?.click();
    },

    onFileInput(event: Event) {
      const input = event.target as HTMLInputElement;
      const file = input.files?.[0];
      if (file) this.setImageFile(file);
    },

    onDrop(event: DragEvent) {
      this.isDragging = false;
      const file = event.dataTransfer?.files?.[0];
      if (file && file.type.startsWith("image/")) this.setImageFile(file);
    },

    setImageFile(file: File) {
      this.form.image = file;
      this.imageExists = true;
      this.revokeLocalPreview();
      this.localPreviewUrl = URL.createObjectURL(file);
    },

    revokeLocalPreview() {
      if (this.localPreviewUrl) {
        URL.revokeObjectURL(this.localPreviewUrl);
        this.localPreviewUrl = "";
      }
    },

    onVenuePicked(picked: { name: string; address: string; wazeUrl?: string }) {
      if (picked.wazeUrl && !this.form.waze_link) {
        this.form.waze_link = picked.wazeUrl;
      }
    },

    async submit() {
      this.errors = { name: "", starts_at: "", waze_link: "", gift_link: "" };
      if (!this.form.name) this.errors.name = "שם האירוע הינו שדה חובה";
      if (this.isPending && !this.form.starts_at) {
        this.errors.starts_at = "תאריך האירוע הינו שדה חובה";
      }
      if (!this.isHttpsLink(this.form.waze_link)) {
        this.errors.waze_link = "קישור Waze חייב להתחיל ב-https://";
      }
      const giftError = giftLinkError(this.form.gift_link);
      if (giftError) {
        this.errors.gift_link = giftError;
      }
      if (Object.values(this.errors).some(Boolean)) {
        Object.values(this.errors).forEach((error) => {
          if (error) notify({ text: error, type: "error", duration: 5000 });
        });
        return;
      }

      this.loading = true;
      const payload: Record<string, unknown> = {
        name: this.form.name,
        image: this.form.image,
        event_type: this.form.event_type || null,
        config: {
          welcome_text: this.form.welcome_text || "",
          couple_names: this.form.couple_names || "",
          venue_name: this.form.venue_name || "",
          venue_address: this.form.venue_address || "",
          waze_link: this.form.waze_link || "",
          gift_link: this.form.gift_link || "",
          gift_enabled: this.form.gift_enabled ? "true" : "false",
          gift_mode: this.form.gift_mode || GIFT_MODE_EXTERNAL,
        },
      };
      if (this.isPending) payload.starts_at = Time.toUTC(this.form.starts_at);

      const result = await this.$store.dispatch("event/update", payload);
      this.loading = false;
      if (result) {
        this.form.image = null;
        this.revokeLocalPreview();
        this.setEvent();
        this.saved = true;
        if (this.savedTimer) window.clearTimeout(this.savedTimer);
        this.savedTimer = window.setTimeout(() => {
          this.saved = false;
        }, 2500);
      }
    },
  },
});
</script>

<style lang="scss" scoped>
.event-form {
  display: flex;
  flex-direction: column;
  gap: 18px;
  flex: 1;
  min-height: 0;
}
.details-save-dock {
  margin-top: auto;
}
.details-save-spacer {
  height: 72px;
  flex-shrink: 0;
}
@media (max-width: 900px) {
  .details-save-spacer {
    height: 80px;
  }
}
.card {
  background: #fff;
  border-radius: 26px;
  padding: 28px 32px;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);
}
.card-title {
  margin: 0;
  font-size: 1.2rem;
  font-weight: 900;
  letter-spacing: -0.02em;
}
.card-lede {
  margin: 6px 0 18px;
  color: #5e564e;
  font-size: 0.95rem;
}
.details-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(240px, 0.9fr);
  gap: 24px;
  align-items: start;
}
.venue-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 16px;
}
.gift-toggle-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 18px;
}
.gift-toggle-row strong {
  display: block;
  font-size: 1rem;
}
.gift-toggle-row .hint {
  display: block;
  margin-top: 4px;
}
.gifts-card .field {
  margin-top: 14px;
}
.hint--warn {
  color: #9a5b12;
  font-weight: 700;
}
.gift-examples {
  margin: 0;
  padding-inline-start: 1.1em;
  color: #5e564e;
  font-size: 0.9rem;
}
.gift-examples li {
  margin: 2px 0;
}
.fields {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.field {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.field > span {
  font-size: 0.78rem;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  font-weight: 800;
  color: #8a8278;
}
.txt {
  border: 1.5px solid rgba(22, 19, 16, 0.11);
  border-radius: 14px;
  padding: 12px 14px;
  font: inherit;
  background: #fffcfa;
}
.area {
  resize: vertical;
  min-height: 88px;
}
.hint {
  color: #5e564e;
}
.hint--error {
  color: #c94a56;
  font-weight: 700;
}
.neu {
  display: inline-block;
  margin-inline-start: 8px;
  background: #fff4f4;
  color: #9a3036;
  border-radius: 999px;
  padding: 2px 8px;
  font-style: normal;
  font-size: 0.72rem;
  letter-spacing: 0;
  text-transform: none;
}
.type-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.pill {
  border: 1.5px solid rgba(22, 19, 16, 0.11);
  background: #fff;
  border-radius: 999px;
  padding: 8px 14px;
  font-weight: 700;
  cursor: pointer;
  font-family: inherit;
}
.pill.on {
  background: #12100e;
  color: #fff;
  border-color: #12100e;
}
.cover {
  position: relative;
  aspect-ratio: 4 / 5;
  border-radius: 22px;
  overflow: hidden;
  background: #f3eee6 center / cover no-repeat;
  min-height: 280px;
  cursor: pointer;
}
.cover--empty {
  background:
    radial-gradient(circle at 28% 18%, rgba(220, 91, 102, 0.28), transparent 52%),
    radial-gradient(circle at 82% 78%, rgba(201, 163, 106, 0.34), transparent 48%),
    linear-gradient(160deg, #efe7db, #e4d8c8);
  display: grid;
  place-items: center;
}
.cover-empty {
  display: grid;
  justify-items: center;
  gap: 6px;
  color: #161310;
  text-align: center;
  padding: 20px;
}
.cover-empty .material-symbols-outlined {
  font-size: 42px;
  color: #c9a36a;
}
.cover-empty strong {
  font-size: 1.05rem;
}
.cover-empty span:last-child {
  color: #5e564e;
  font-size: 0.92rem;
}
.cover-swap {
  position: absolute;
  inset-inline: 12px;
  bottom: 12px;
  border: 0;
  border-radius: 999px;
  padding: 10px 14px;
  background: rgba(18, 16, 14, 0.72);
  color: #fff;
  font-weight: 800;
  cursor: pointer;
  font-family: inherit;
}
@media (max-width: 900px) {
  .details-grid,
  .venue-grid {
    grid-template-columns: 1fr;
  }
  .cover {
    order: -1;
    max-width: 420px;
    margin-inline: auto;
    width: 100%;
  }
}
</style>
