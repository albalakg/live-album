<template>
  <div class="qr-design-panel">
    <details class="qr-sec" open>
      <summary>טקסט</summary>
      <div class="qr-sec__body">
        <div class="field" v-if="showTaglineField">
          <span>משפט על הכרטיס</span>
          <input
            class="txt"
            :value="cardText"
            type="text"
            maxlength="200"
            @input="$emit('update:cardText', ($event.target as HTMLInputElement).value)"
          />
        </div>
        <p v-else class="sample-note">
          בכרטיס הזה המשפט מודפס על הרקע עצמו, לכן השדה מוסתר.
        </p>

        <label class="slider">
          <span>גודל שם האירוע <b>{{ cardStyle.nameSize }}%</b></span>
          <input
            type="range"
            min="70"
            max="160"
            step="5"
            :value="cardStyle.nameSize"
            @input="patch({ nameSize: Number(($event.target as HTMLInputElement).value) })"
          />
        </label>
        <label class="slider" v-if="showTaglineField">
          <span>גודל המשפט <b>{{ cardStyle.taglineSize }}%</b></span>
          <input
            type="range"
            min="70"
            max="160"
            step="5"
            :value="cardStyle.taglineSize"
            @input="patch({ taglineSize: Number(($event.target as HTMLInputElement).value) })"
          />
        </label>

        <div class="field">
          <span>צבע שם האירוע</span>
          <div class="swatches" role="list">
            <button
              type="button"
              class="swatch swatch--auto"
              :class="{ on: !cardStyle.textColor }"
              title="צבע התבנית"
              @click="patch({ textColor: null })"
            >
              תבנית
            </button>
            <button
              v-for="preset in textPresets"
              :key="'name-' + preset.value"
              type="button"
              class="swatch"
              :class="{ on: cardStyle.textColor === preset.value }"
              :style="{ background: preset.value }"
              :title="preset.label"
              :aria-label="preset.label"
              @click="patch({ textColor: preset.value })"
            />
            <label class="swatch swatch--custom" title="צבע מותאם">
              <input
                type="color"
                :value="cardStyle.textColor || templateTextColor"
                @input="patch({ textColor: ($event.target as HTMLInputElement).value })"
              />
            </label>
          </div>
        </div>

        <div class="field" v-if="showTaglineField">
          <span>צבע המשפט</span>
          <div class="swatches">
            <button
              type="button"
              class="swatch swatch--auto"
              :class="{ on: !cardStyle.taglineColor }"
              @click="patch({ taglineColor: null })"
            >
              כמו השם
            </button>
            <button
              v-for="preset in textPresets"
              :key="'tag-' + preset.value"
              type="button"
              class="swatch"
              :class="{ on: cardStyle.taglineColor === preset.value }"
              :style="{ background: preset.value }"
              :title="preset.label"
              :aria-label="preset.label"
              @click="patch({ taglineColor: preset.value })"
            />
            <label class="swatch swatch--custom" title="צבע מותאם">
              <input
                type="color"
                :value="cardStyle.taglineColor || cardStyle.textColor || templateTextColor"
                @input="patch({ taglineColor: ($event.target as HTMLInputElement).value })"
              />
            </label>
          </div>
        </div>

        <div class="grid-2">
          <div class="field">
            <span>יישור טקסט</span>
            <DsSelect
              :model-value="cardStyle.textAlign"
              :options="alignOptions"
              aria-label="יישור טקסט"
              @update:model-value="patch({ textAlign: $event })"
            />
          </div>
          <div class="field">
            <span>מיקום אנכי</span>
            <DsSelect
              :model-value="cardStyle.textVAlign"
              :options="vAlignOptions"
              aria-label="מיקום אנכי של הטקסט"
              @update:model-value="patch({ textVAlign: $event })"
            />
          </div>
        </div>

        <div class="grid-2">
          <div class="field">
            <span>גופן</span>
            <DsSelect
              :model-value="cardStyle.fontFamily"
              :options="fontOptions"
              aria-label="גופן"
              @update:model-value="patch({ fontFamily: $event })"
            />
          </div>
          <div class="check">
            <MainCheckbox
              :value="cardStyle.bold"
              @on-click="patch({ bold: !cardStyle.bold })"
            />
            <span>מודגש</span>
          </div>
        </div>
      </div>
    </details>

    <details class="qr-sec" open>
      <summary>קוד QR</summary>
      <div class="qr-sec__body">
        <div class="grid-2">
          <div class="field">
            <span>מיקום אנכי</span>
            <DsSelect
              :model-value="cardStyle.qrVPos"
              :options="qrVOptions"
              aria-label="מיקום אנכי של הקוד"
              @update:model-value="patch({ qrVPos: $event })"
            />
          </div>
          <div class="field">
            <span>מיקום אופקי</span>
            <DsSelect
              :model-value="cardStyle.qrHPos"
              :options="qrHOptions"
              aria-label="מיקום אופקי של הקוד"
              @update:model-value="patch({ qrHPos: $event })"
            />
          </div>
        </div>
        <label class="slider">
          <span>גודל הקוד <b>{{ cardStyle.qrSize }}%</b></span>
          <input
            type="range"
            min="36"
            max="72"
            step="1"
            :value="cardStyle.qrSize"
            @input="patch({ qrSize: Number(($event.target as HTMLInputElement).value) })"
          />
        </label>
        <div class="field">
          <span>צבע הקוד</span>
          <div class="swatches">
            <button
              type="button"
              class="swatch swatch--auto"
              :class="{ on: !cardStyle.qrForeground }"
              @click="patch({ qrForeground: null })"
            >
              תבנית
            </button>
            <button
              v-for="preset in qrPresets"
              :key="'qr-' + preset.value"
              type="button"
              class="swatch"
              :class="{ on: cardStyle.qrForeground === preset.value }"
              :style="{ background: preset.value }"
              :title="preset.label"
              :aria-label="preset.label"
              @click="patch({ qrForeground: preset.value })"
            />
            <label class="swatch swatch--custom" title="צבע מותאם">
              <input
                type="color"
                :value="cardStyle.qrForeground || templateQrColor"
                @input="patch({ qrForeground: ($event.target as HTMLInputElement).value })"
              />
            </label>
          </div>
          <p v-if="qrAdjusted" class="sample-note">
            הצבע שנבחר בהיר מדי לסריקה, לכן הקוד ייצבע בגוון כהה.
          </p>
        </div>
      </div>
    </details>

    <details class="qr-sec">
      <summary>כרטיס ורקע</summary>
      <div class="qr-sec__body">
        <div class="field">
          <span>צבע שכבה על הרקע</span>
          <div class="swatches">
            <button
              v-for="preset in overlayPresets"
              :key="'ov-' + preset.value"
              type="button"
              class="swatch"
              :class="{ on: cardStyle.overlayColor === preset.value }"
              :style="{ background: preset.value }"
              :title="preset.label"
              :aria-label="preset.label"
              @click="patch({ overlayColor: preset.value })"
            />
            <label class="swatch swatch--custom" title="צבע מותאם">
              <input
                type="color"
                :value="cardStyle.overlayColor"
                @input="patch({ overlayColor: ($event.target as HTMLInputElement).value })"
              />
            </label>
          </div>
        </div>
        <label class="slider">
          <span>שקיפות השכבה <b>{{ cardStyle.overlayOpacity }}%</b></span>
          <input
            type="range"
            min="0"
            max="70"
            step="1"
            :value="cardStyle.overlayOpacity"
            @input="patch({ overlayOpacity: Number(($event.target as HTMLInputElement).value) })"
          />
        </label>
        <label class="slider">
          <span>עיגול פינות <b>{{ cardStyle.cornerRadius }}px</b></span>
          <input
            type="range"
            min="0"
            max="48"
            step="1"
            :value="cardStyle.cornerRadius"
            @input="patch({ cornerRadius: Number(($event.target as HTMLInputElement).value) })"
          />
        </label>
        <label class="slider">
          <span>ריווח פנימי <b>{{ cardStyle.padding }}%</b></span>
          <input
            type="range"
            min="8"
            max="24"
            step="1"
            :value="cardStyle.padding"
            @input="patch({ padding: Number(($event.target as HTMLInputElement).value) })"
          />
        </label>
      </div>
    </details>

    <button type="button" class="btn-reset" @click="$emit('reset-style')">
      איפוס לעיצוב התבנית
    </button>
  </div>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import DsSelect from "@snapshare/design/components/DsSelect.vue";
import MainCheckbox from "@/components/library/inputs/MainCheckbox.vue";
import {
  QR_CARD_FONT_OPTIONS,
  QR_FG_PRESETS,
  QR_PLACE_H_OPTIONS,
  QR_PLACE_V_OPTIONS,
  QR_TEXT_ALIGN_OPTIONS,
  QR_TEXT_COLOR_PRESETS,
  QR_TEXT_VALIGN_OPTIONS,
  qrForegroundWasAdjusted,
  type QrCardStyle,
} from "@/helpers/qrCardStyle";

export default defineComponent({
  name: "QrCardDesignPanel",
  components: { DsSelect, MainCheckbox },
  props: {
    cardStyle: { type: Object as PropType<QrCardStyle>, required: true },
    cardText: { type: String, required: true },
    showTaglineField: { type: Boolean, default: true },
    templateTextColor: { type: String, default: "#161310" },
    templateQrColor: { type: String, default: "#12100e" },
  },
  emits: ["update:cardStyle", "update:cardText", "reset-style"],
  computed: {
    textPresets() {
      return QR_TEXT_COLOR_PRESETS;
    },
    qrPresets() {
      return QR_FG_PRESETS;
    },
    overlayPresets() {
      return QR_TEXT_COLOR_PRESETS;
    },
    alignOptions() {
      return QR_TEXT_ALIGN_OPTIONS;
    },
    vAlignOptions() {
      return QR_TEXT_VALIGN_OPTIONS;
    },
    fontOptions() {
      return QR_CARD_FONT_OPTIONS.map((f) => ({ value: f.value, label: f.label }));
    },
    qrVOptions() {
      return QR_PLACE_V_OPTIONS;
    },
    qrHOptions() {
      return QR_PLACE_H_OPTIONS;
    },
    qrAdjusted(): boolean {
      return qrForegroundWasAdjusted(this.cardStyle.qrForeground, this.templateQrColor);
    },
  },
  methods: {
    patch(partial: Partial<QrCardStyle>) {
      this.$emit("update:cardStyle", { ...this.cardStyle, ...partial });
    },
  },
});
</script>

<style lang="scss" scoped>
.qr-design-panel {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.qr-sec {
  background: #fff;
  border-radius: 18px;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.06);
  padding: 4px 14px 8px;
}
.qr-sec summary {
  cursor: pointer;
  font-weight: 800;
  padding: 10px 2px;
  list-style: none;
}
.qr-sec summary::-webkit-details-marker {
  display: none;
}
.qr-sec summary::after {
  content: "▾";
  float: left;
  color: #8a8278;
  font-weight: 700;
}
.qr-sec:not([open]) summary::after {
  content: "◂";
}
.qr-sec__body {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding-bottom: 8px;
}
.field {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.field > span,
.slider > span {
  font-size: 0.78rem;
  letter-spacing: 0.04em;
  font-weight: 800;
  color: #8a8278;
}
.slider {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.slider input[type="range"] {
  width: 100%;
  accent-color: #c9a36a;
}
.txt {
  border: 1.5px solid rgba(22, 19, 16, 0.11);
  border-radius: 14px;
  padding: 12px 14px;
  font: inherit;
  background: #fffcfa;
}
.sample-note {
  margin: 0;
  color: var(--muted, #5e564e);
  font-size: 0.88rem;
}
.grid-2 {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  align-items: end;
}
.swatches {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}
.swatch {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  border: 2px solid rgba(22, 19, 16, 0.12);
  cursor: pointer;
  padding: 0;
  background: #fff;
}
.swatch.on {
  outline: 2px solid #c9a36a;
  outline-offset: 2px;
}
.swatch--auto {
  width: auto;
  border-radius: 999px;
  padding: 0 10px;
  font: inherit;
  font-size: 0.75rem;
  font-weight: 800;
  color: #5e564e;
}
.swatch--custom {
  position: relative;
  overflow: hidden;
  background:
    conic-gradient(#dc5b66, #c9a36a, #2fbe6a, #3b82f6, #dc5b66);
}
.swatch--custom input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  border: 0;
  padding: 0;
}
.check {
  display: flex;
  align-items: center;
  gap: 10px;
  font-weight: 700;
  min-height: 40px;
}
.btn-reset {
  appearance: none;
  background: none;
  border: 0;
  padding: 4px 2px;
  font: inherit;
  font-size: 0.88rem;
  font-weight: 600;
  color: #8a8278;
  cursor: pointer;
  text-decoration: underline;
  text-underline-offset: 3px;
  width: fit-content;
}
.btn-reset:hover {
  color: var(--ink, #161310);
}
@media (max-width: 520px) {
  .grid-2 {
    grid-template-columns: 1fr;
  }
}
</style>
