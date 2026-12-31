<template>
  <div
    class="qr-card-frame"
    :class="frameClass"
    :style="frameVars"
  >
    <div v-if="useZones" class="qr-card-frame__zones">
      <div
        v-for="zone in zones"
        :key="zone"
        class="qr-card-frame__zone"
        :class="`qr-card-frame__zone--${zone}`"
      >
        <div
          v-if="qrZone === zone"
          class="qr-card-frame__qr"
          :style="qrBoxStyle"
        >
          <div class="qr-card-frame__qr-plate">
            <slot name="qr" />
          </div>
        </div>
        <div
          v-if="textZone === zone"
          class="qr-card-frame__plate"
          :style="plateStyle"
        >
          <div class="qr-card-frame__name" :style="nameStyle">
            {{ eventName }}
          </div>
          <div
            v-if="showTagline"
            class="qr-card-frame__tagline"
            :style="taglineStyle"
          >
            {{ tagline }}
          </div>
        </div>
      </div>
    </div>
    <div v-else class="qr-card-frame__stack">
      <div class="qr-card-frame__qr" :style="qrBoxStyle">
        <div class="qr-card-frame__qr-plate">
          <slot name="qr" />
        </div>
      </div>
      <div class="qr-card-frame__plate" :style="plateStyle">
        <div class="qr-card-frame__name" :style="nameStyle">
          {{ eventName }}
        </div>
        <div
          v-if="showTagline"
          class="qr-card-frame__tagline"
          :style="taglineStyle"
        >
          {{ tagline }}
        </div>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import {
  DEFAULT_QR_CARD_STYLE,
  fontStack,
  resolveQrCardStyle,
  type QrCardStyle,
  type QrPlaceV,
  type QrVAlign,
} from "@/helpers/qrCardStyle";

type Zone = "top" | "mid" | "bot";

/** Shared QR + event-name composition for live preview, export, and gallery thumbs. */
export default defineComponent({
  name: "QrCardFrame",

  props: {
    eventName: {
      type: String,
      default: "האירוע שלכם",
    },
    textColor: {
      type: String,
      default: "#161310",
    },
    showTagline: {
      type: Boolean,
      default: false,
    },
    tagline: {
      type: String,
      default: "סרקו והעלו תמונות",
    },
    mini: {
      type: Boolean,
      default: false,
    },
    inverted: {
      type: Boolean,
      default: false,
    },
    /** Optional design overrides. Gallery thumbs omit this and keep template defaults. */
    cardStyle: {
      type: Object as PropType<Partial<QrCardStyle> | null>,
      default: null,
    },
  },

  computed: {
    resolved(): QrCardStyle {
      if (this.mini || !this.cardStyle) return { ...DEFAULT_QR_CARD_STYLE };
      return resolveQrCardStyle(this.cardStyle);
    },

    useZones(): boolean {
      if (this.mini) return false;
      const s = this.resolved;
      return !(
        s.qrVPos === "center" &&
        s.qrHPos === "center" &&
        s.textVAlign === "center" &&
        s.textAlign === "center"
      );
    },

    zones(): Zone[] {
      return ["top", "mid", "bot"];
    },

    qrZone(): Zone {
      return this.placeToZone(this.resolved.qrVPos);
    },

    textZone(): Zone {
      return this.vAlignToZone(this.resolved.textVAlign);
    },

    frameClass(): Record<string, boolean> {
      return {
        "qr-card-frame--mini": this.mini,
        "qr-card-frame--inverted": this.inverted,
        "qr-card-frame--with-tagline": this.showTagline,
        "qr-card-frame--zones": this.useZones,
        [`qr-card-frame--qr-${this.resolved.qrHPos}`]: this.useZones,
        [`qr-card-frame--text-${this.resolved.textAlign}`]: true,
      };
    },

    frameVars(): Record<string, string> {
      const s = this.resolved;
      const pad = this.mini ? 14 : s.padding;
      const padInline = this.mini ? 15 : s.padding + 1;
      return {
        "--qr-pad-block": `${pad}%`,
        "--qr-pad-inline": `${padInline}%`,
        "--qr-size": `${this.mini ? 52 : s.qrSize}%`,
        "--qr-name-scale": String((this.mini ? 100 : s.nameSize) / 100),
        "--qr-tag-scale": String((this.mini ? 100 : s.taglineSize) / 100),
        "--qr-font": this.mini ? "inherit" : fontStack(s.fontFamily),
      };
    },

    resolvedTextColor(): string {
      return this.resolved.textColor || this.textColor;
    },

    resolvedTaglineColor(): string {
      return this.resolved.taglineColor || this.resolved.textColor || this.textColor;
    },

    nameStyle(): Record<string, string> {
      return {
        color: this.resolvedTextColor,
        textAlign: this.mini ? "center" : this.resolved.textAlign,
        fontWeight: this.mini ? "800" : this.resolved.bold ? "900" : "600",
        fontFamily: this.mini ? "inherit" : fontStack(this.resolved.fontFamily),
      };
    },

    taglineStyle(): Record<string, string> {
      return {
        color: this.resolvedTaglineColor,
        textAlign: this.mini ? "center" : this.resolved.textAlign,
        fontWeight: this.mini ? "700" : this.resolved.bold ? "700" : "500",
        fontFamily: this.mini ? "inherit" : fontStack(this.resolved.fontFamily),
      };
    },

    plateStyle(): Record<string, string> {
      const align = this.mini ? "center" : this.resolved.textAlign;
      const items =
        align === "right" ? "flex-end" : align === "left" ? "flex-start" : "center";
      return {
        alignItems: items,
        textAlign: align,
      };
    },

    qrBoxStyle(): Record<string, string> {
      if (!this.useZones) return {};
      const h = this.resolved.qrHPos;
      const margin =
        h === "start"
          ? { marginInlineStart: "0", marginInlineEnd: "auto" }
          : h === "end"
            ? { marginInlineStart: "auto", marginInlineEnd: "0" }
            : { marginInlineStart: "auto", marginInlineEnd: "auto" };
      return margin;
    },
  },

  methods: {
    placeToZone(pos: QrPlaceV): Zone {
      if (pos === "top") return "top";
      if (pos === "bottom") return "bot";
      return "mid";
    },
    vAlignToZone(pos: QrVAlign): Zone {
      if (pos === "start") return "top";
      if (pos === "end") return "bot";
      return "mid";
    },
  },
});
</script>

<style lang="scss" scoped>
.qr-card-frame {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  padding: var(--qr-pad-block, 15%) var(--qr-pad-inline, 16%);
  pointer-events: none;
  z-index: 1;
  container-type: size;
  container-name: qr-card;
}

.qr-card-frame__stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  width: 100%;
  max-width: 100%;
  gap: 3.5cqh;
  box-sizing: border-box;
  transform: translateY(-4cqh);
}

.qr-card-frame--with-tagline .qr-card-frame__stack {
  transform: translateY(-5.5cqh);
}

@supports not (gap: 1cqh) {
  .qr-card-frame__stack {
    gap: clamp(6px, 3.5vw, 18px);
    transform: translateY(-3%);
  }
  .qr-card-frame--with-tagline .qr-card-frame__stack {
    transform: translateY(-4.5%);
  }
}

.qr-card-frame__zones {
  display: flex;
  flex-direction: column;
  width: 100%;
  height: 100%;
  min-height: 0;
}

.qr-card-frame__zone {
  flex: 1 1 0;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  justify-content: center;
  gap: 2.4cqh;
  min-height: 0;
}

.qr-card-frame__zone--top {
  justify-content: flex-start;
}
.qr-card-frame__zone--bot {
  justify-content: flex-end;
}

.qr-card-frame__qr {
  width: var(--qr-size, 52%);
  max-width: var(--qr-size, 52%);
  min-width: 0;
  flex: 0 0 auto;
  line-height: 0;
  background: transparent;
  overflow: visible;
  box-sizing: border-box;
}

.qr-card-frame__stack .qr-card-frame__qr {
  align-self: center;
}

.qr-card-frame__qr-plate {
  display: block;
  width: 100%;
  box-sizing: border-box;
  padding: 11%;
  background: transparent !important;
  border-radius: 2.5%;
  line-height: 0;
  box-shadow: none;
}

.qr-card-frame__qr :deep(.qr-code),
.qr-card-frame__qr :deep(.mini-qr) {
  display: block !important;
  width: 100% !important;
  max-width: 100% !important;
  min-width: 0 !important;
  height: auto !important;
  margin: 0 !important;
  background: transparent !important;
}

.qr-card-frame__qr :deep(svg) {
  display: block !important;
  width: 100% !important;
  max-width: 100% !important;
  height: auto !important;
  aspect-ratio: 1 / 1;
  background: transparent !important;
}

.qr-card-frame__plate {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.35cqh;
  max-width: 100%;
  width: auto;
  min-width: min(100%, 56cqw);
  box-sizing: border-box;
  padding: 1.6cqh 3.6cqw 2.2cqh;
  border-radius: 1.6cqw;
  background: transparent !important;
  box-shadow: none;
}

.qr-card-frame--with-tagline .qr-card-frame__plate {
  padding-bottom: 3.2cqh;
}

.qr-card-frame--inverted .qr-card-frame__plate {
  background: transparent !important;
  box-shadow: none;
}

.qr-card-frame__name {
  text-align: center;
  font-weight: 900;
  font-size: calc(clamp(0.88rem, 5.2cqw, 1.2rem) * var(--qr-name-scale, 1));
  letter-spacing: -0.02em;
  line-height: 1.25;
  max-width: 100%;
  background: none !important;
  text-shadow: none;
  font-family: var(--qr-font, inherit);
}

.qr-card-frame__tagline {
  text-align: center;
  font-weight: 700;
  font-size: calc(clamp(0.68rem, 3.6cqw, 0.88rem) * var(--qr-tag-scale, 1));
  line-height: 1.3;
  max-width: 100%;
  opacity: 0.92;
  background: none !important;
  font-family: var(--qr-font, inherit);
}

.qr-card-frame--mini {
  padding: 14% 15%;
}

.qr-card-frame--mini .qr-card-frame__stack {
  gap: 3.5cqh;
  transform: translateY(-2cqh);
}

.qr-card-frame--mini .qr-card-frame__plate {
  min-width: min(100%, 54cqw);
  padding: 1cqh 2.4cqw 1.1cqh;
  border-radius: 1.2cqw;
}

.qr-card-frame--mini .qr-card-frame__name {
  font-size: 0.55rem;
  font-weight: 800;
  line-height: 1.2;
}

.qr-card-frame--mini .qr-card-frame__tagline {
  font-size: 0.4rem;
  font-weight: 700;
}

.qr-card-frame--zones .qr-card-frame__plate {
  width: 100%;
  min-width: 0;
}
</style>
