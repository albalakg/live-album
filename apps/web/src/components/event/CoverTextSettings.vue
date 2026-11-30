<template>
  <section class="cover-text-settings" aria-label="מיקום וצבע של הטקסט על הכיסוי">
    <h3>טקסט על תמונת הכיסוי</h3>
    <p class="cover-text-lede">
      בחרו איפה יופיעו שם האירוע והתאריך, ובאיזה צבע. ברירת המחדל: טקסט בהיר למטה, מעל הכפתורים.
    </p>

    <div
      v-for="row in rows"
      :key="row.key"
      class="cover-text-row"
      :class="{ 'cover-text-row--off': !row.visible }"
    >
      <div class="cover-text-head">
        <strong>{{ row.title }}</strong>
        <small v-if="!row.visible">מוסתר כרגע. הפעילו את המתג למעלה כדי להציג.</small>
      </div>

      <div class="cover-text-field">
        <span class="cover-text-label" :id="`pos-${row.key}`">מיקום</span>
        <div class="cover-text-seg" role="radiogroup" :aria-labelledby="`pos-${row.key}`">
          <button
            v-for="pos in positions"
            :key="pos.value"
            type="button"
            role="radio"
            class="cover-text-seg-btn"
            :class="{ 'is-active': modelValue[row.key].position === pos.value }"
            :aria-checked="modelValue[row.key].position === pos.value"
            @click="setPosition(row.key, pos.value)"
          >
            {{ pos.label }}
          </button>
        </div>
      </div>

      <div class="cover-text-field">
        <span class="cover-text-label" :id="`color-${row.key}`">צבע</span>
        <div class="cover-text-swatches" role="radiogroup" :aria-labelledby="`color-${row.key}`">
          <button
            v-for="sw in swatches"
            :key="sw.value"
            type="button"
            role="radio"
            class="cover-text-swatch"
            :class="{ 'is-active': modelValue[row.key].color === sw.value }"
            :style="{ background: sw.value }"
            :aria-checked="modelValue[row.key].color === sw.value"
            :aria-label="sw.label"
            :title="sw.label"
            @click="setColor(row.key, sw.value)"
          >
            <svg
              v-if="modelValue[row.key].color === sw.value"
              viewBox="0 0 24 24"
              aria-hidden="true"
            >
              <path d="M5 12.5l4.5 4.5L19 7.5" :style="{ stroke: inkOn(sw.value) }" />
            </svg>
          </button>
          <label
            class="cover-text-custom"
            :class="{ 'is-active': isCustom(row.key) }"
            :title="'צבע אחר'"
          >
            <input
              type="color"
              :value="modelValue[row.key].color"
              :aria-label="`צבע אחר ל${row.title}`"
              @input="onCustom(row.key, $event)"
            />
            <span>אחר</span>
          </label>
        </div>
      </div>

      <p v-if="isDarkTextColor(modelValue[row.key].color)" class="cover-text-warn" role="note">
        צבע כהה עלול להיבלע על תמונת כיסוי כהה. הוספנו לו הילה בהירה, אבל מומלץ צבע בהיר.
      </p>
    </div>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import {
  COVER_TEXT_SWATCHES,
  inkOn,
  isDarkTextColor,
  isHexColor,
  type CoverTextKey,
  type CoverTextPosition,
  type UploadPageOptions,
} from "@/helpers/uploadPageOptions";

export default defineComponent({
  name: "CoverTextSettings",

  props: {
    modelValue: { type: Object as PropType<UploadPageOptions>, required: true },
    showName: { type: Boolean, default: true },
    showDate: { type: Boolean, default: true },
  },

  emits: ["update:modelValue"],

  data() {
    return {
      swatches: COVER_TEXT_SWATCHES,
      positions: [
        { value: "top" as CoverTextPosition, label: "למעלה" },
        { value: "bottom" as CoverTextPosition, label: "למטה, מעל הכפתורים" },
      ],
    };
  },

  computed: {
    rows(): { key: CoverTextKey; title: string; visible: boolean }[] {
      return [
        { key: "name", title: "שם האירוע", visible: this.showName },
        { key: "date", title: "התאריך", visible: this.showDate },
      ];
    },
  },

  methods: {
    inkOn,
    isDarkTextColor,

    patch(key: CoverTextKey, change: Partial<UploadPageOptions[CoverTextKey]>) {
      const next: UploadPageOptions = {
        name: { ...this.modelValue.name },
        date: { ...this.modelValue.date },
      };
      next[key] = { ...next[key], ...change };
      this.$emit("update:modelValue", next);
    },

    setPosition(key: CoverTextKey, position: CoverTextPosition) {
      this.patch(key, { position });
    },

    setColor(key: CoverTextKey, color: string) {
      if (isHexColor(color)) this.patch(key, { color: color.toLowerCase() });
    },

    onCustom(key: CoverTextKey, ev: Event) {
      this.setColor(key, (ev.target as HTMLInputElement).value);
    },

    isCustom(key: CoverTextKey): boolean {
      const c = this.modelValue[key].color;
      return !this.swatches.some((s) => s.value === c);
    },
  },
});
</script>

<style lang="scss" scoped>
.cover-text-settings {
  border: 1px solid var(--line, rgba(22, 19, 16, 0.11));
  border-radius: 18px;
  padding: 14px 16px;
  background: #fffcfa;
  color: #161310;
}
.cover-text-settings h3 {
  margin: 0 0 6px;
  font-size: 0.82rem;
  font-weight: 800;
  color: #5e564e;
  letter-spacing: 0.02em;
}
.cover-text-lede {
  margin: 0 0 10px;
  color: #5e564e;
  font-size: 0.88rem;
  line-height: 1.4;
}
.cover-text-row {
  display: grid;
  gap: 10px;
  padding: 12px 0;
  border-top: 1px solid rgba(22, 19, 16, 0.06);
}
.cover-text-row:first-of-type {
  border-top: 0;
}
.cover-text-row--off .cover-text-field {
  opacity: 0.6;
}
.cover-text-head strong {
  display: block;
  color: #161310;
  font-size: 0.95rem;
  font-weight: 700;
}
.cover-text-head small {
  display: block;
  margin-top: 2px;
  color: #5e564e;
  font-size: 0.82rem;
}
.cover-text-field {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px 12px;
}
.cover-text-label {
  min-width: 42px;
  color: #5e564e;
  font-size: 0.85rem;
  font-weight: 600;
}
.cover-text-seg {
  display: inline-flex;
  padding: 3px;
  gap: 3px;
  border-radius: 999px;
  background: #f1ebe2;
  border: 1px solid rgba(22, 19, 16, 0.1);
}
.cover-text-seg-btn {
  border: 0;
  border-radius: 999px;
  padding: 7px 14px;
  min-height: 34px;
  background: transparent;
  color: #161310;
  font: inherit;
  font-size: 0.85rem;
  font-weight: 700;
  cursor: pointer;
}
.cover-text-seg-btn:hover:not(.is-active) {
  background: #fff;
  color: #161310;
}
.cover-text-seg-btn.is-active {
  background: #161310;
  color: #fff;
}
.cover-text-seg-btn:focus-visible,
.cover-text-swatch:focus-visible,
.cover-text-custom:focus-within {
  outline: 2px solid #161310;
  outline-offset: 2px;
}
.cover-text-swatches {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.cover-text-swatch {
  width: 32px;
  height: 32px;
  padding: 0;
  border-radius: 50%;
  border: 1px solid rgba(22, 19, 16, 0.28);
  display: grid;
  place-items: center;
  cursor: pointer;
}
.cover-text-swatch.is-active {
  box-shadow: 0 0 0 2px #fffcfa, 0 0 0 4px #161310;
}
.cover-text-swatch svg {
  width: 18px;
  height: 18px;
  fill: none;
  stroke-width: 2.6;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.cover-text-custom {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 32px;
  padding: 0 10px 0 4px;
  border-radius: 999px;
  border: 1px solid rgba(22, 19, 16, 0.28);
  background: #fff;
  color: #161310;
  font-size: 0.82rem;
  font-weight: 700;
  cursor: pointer;
}
.cover-text-custom span {
  color: #161310;
}
.cover-text-custom.is-active {
  background: #161310;
  border-color: #161310;
}
.cover-text-custom.is-active span {
  color: #fff;
}
.cover-text-custom input {
  width: 24px;
  height: 24px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: none;
  cursor: pointer;
}
.cover-text-warn {
  margin: 0;
  padding: 8px 10px;
  border-radius: 10px;
  background: #fff4e0;
  color: #6b4400;
  font-size: 0.82rem;
  line-height: 1.4;
}
</style>
