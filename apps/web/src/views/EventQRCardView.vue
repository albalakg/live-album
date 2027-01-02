<template>
  <div class="qr-page">
    <EventAlbumTabs />
    <section class="qr-purpose" aria-label="למה משמש כרטיס ה-QR">
      <span class="qr-purpose__ico" aria-hidden="true"
        ><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <rect fill="none" x="4" y="4" width="7" height="7" rx="1.2" />
          <rect fill="none" x="13" y="4" width="7" height="7" rx="1.2" />
          <rect fill="none" x="4" y="13" width="7" height="7" rx="1.2" />
          <path d="M14 14h2v2h-2zm3 0h3v3h-2v2h-3v-3h2z" fill="currentColor" stroke="none" /></svg
      ></span>
      <div>
        <strong>למה משמש כרטיס ה‑QR?</strong>
        <p>מדפיסים את הכרטיס, שמים על השולחנות, והאורחים סורקים כדי להעלות תמונות לאלבום.</p>
        <ol>
          <li>בוחרים עיצוב ומורידים להדפסה</li>
          <li>מניחים על השולחנות, בבר או בכניסה</li>
          <li>הסריקה פותחת את עמוד ההעלאה של האירוע</li>
        </ol>
      </div>
    </section>

    <div class="page">
      <div class="qr-layout">
        <div class="qr-settings-col">
          <div class="qr-tabs" role="tablist" aria-label="עריכת כרטיס QR">
            <button
              type="button"
              class="qr-tab"
              role="tab"
              :class="{ on: settingsTab === 'template' }"
              :aria-selected="settingsTab === 'template'"
              @click="settingsTab = 'template'"
            >
              תבנית
            </button>
            <button
              type="button"
              class="qr-tab"
              role="tab"
              :class="{ on: settingsTab === 'design' }"
              :aria-selected="settingsTab === 'design'"
              @click="settingsTab = 'design'"
            >
              עיצוב
            </button>
          </div>

          <QrCardGallery
            v-show="settingsTab === 'template'"
            selectable
            :selected="selectedQR"
            :event-name="eventName"
            @select="onSelectDesign"
          />

          <div v-show="settingsTab === 'design'" class="card meta-card">
            <h3>{{ selectedCard?.label || "כרטיס" }}</h3>
            <p class="hint">
              צבע הקוד
              <span dir="ltr">{{ qrForeground }}</span>
            </p>

            <QrCardDesignPanel
              :card-style="cardStyle"
              :card-text="cardText"
              :show-tagline-field="showCardTagline"
              :template-text-color="templateTextColor"
              :template-qr-color="templateQrColor"
              @update:card-style="cardStyle = $event"
              @update:card-text="cardText = $event"
              @reset-style="resetStyleToTemplate"
            />

            <div class="meta-actions">
              <button
                type="button"
                class="btn btn-primary"
                :disabled="isSaving"
                @click="saveSettings"
              >
                שמירה
              </button>

              <div class="meta-actions__downloads">
                <button
                  type="button"
                  class="btn btn-outline"
                  :disabled="isDownloadingCard"
                  @click="downloadCard"
                >
                  <span class="material-symbols-outlined" aria-hidden="true"
                    >download</span
                  >
                  {{ downloadCardText }}
                </button>
                <button
                  type="button"
                  class="btn btn-ghost"
                  :disabled="isDownloadingQR"
                  @click="downloadQRCode"
                >
                  {{ downloadQRText }}
                </button>
              </div>

              <button
                type="button"
                class="btn-reset"
                :disabled="isSaving || isDefaultSelection"
                @click="resetToDefaults"
              >
                איפוס לברירת המחדל
              </button>
            </div>
          </div>
        </div>

        <div class="qr-preview-col">
          <p class="qr-preview-label">תצוגה מקדימה</p>
          <div
            ref="eventCard"
            class="qr-live"
            :class="{ inv: selectedCard?.inverted }"
            :style="cardSurfaceStyle"
            data-qr-card-live
          >
            <QrCardBackdrop
              v-if="selectedV2"
              class="bg"
              :design="selectedV2"
            />
            <img
              v-else
              class="bg"
              :src="`/assets/${selectedQR}`"
              alt=""
            />
            <div
              v-if="cardStyle.overlayOpacity > 0"
              class="qr-overlay"
              :style="overlayStyle"
            />
            <QrCardFrame
              :event-name="eventName"
              :text-color="templateTextColor"
              :show-tagline="showCardTagline"
              :tagline="cardTagline"
              :inverted="Boolean(selectedCard?.inverted)"
              :card-style="cardStyle"
            >
              <template #qr>
                <EventQR
                  ref="qrComp"
                  :background="qrBackground"
                  :foreground="qrForeground"
                  :inverted="false"
                  :size="qrRenderSize"
                  :margin="4"
                />
              </template>
            </QrCardFrame>
          </div>
        </div>
      </div>
    </div>

    <button
      type="button"
      class="qr-preview-fab"
      @click="scrollToPreview"
    >
      תצוגה
    </button>

    <!-- Off-screen export clone: html2canvas still renders it; never in layout -->
    <div
      ref="exportCard"
      class="qr-export-card"
      aria-hidden="true"
      data-qr-card-export
      :class="{ inv: selectedCard?.inverted }"
      :style="exportSurfaceStyle"
    >
      <QrCardBackdrop
        v-if="selectedV2"
        class="bg"
        :design="selectedV2"
      />
      <img
        v-else
        class="bg"
        :src="`/assets/${selectedQR}`"
        alt=""
      />
      <div
        v-if="cardStyle.overlayOpacity > 0"
        class="qr-overlay"
        :style="overlayStyle"
      />
      <QrCardFrame
        :event-name="eventName"
        :text-color="templateTextColor"
        :show-tagline="showCardTagline"
        :tagline="cardTagline"
        :inverted="Boolean(selectedCard?.inverted)"
        :card-style="cardStyle"
      >
        <template #qr>
          <EventQR
            :background="qrBackground"
            :foreground="qrForeground"
            :inverted="false"
            :size="qrRenderSize"
            :margin="4"
          />
        </template>
      </QrCardFrame>
    </div>
  </div>
</template>

<script lang="ts">
import EventAlbumTabs from "@/components/event/album/EventAlbumTabs.vue";
import { IEvent } from "@/helpers/interfaces";
import { defineComponent } from "vue";
import html2canvas from "html2canvas";
import EventQR from "@/components/event/EventQR.vue";
import QrCardFrame from "@/components/event/QrCardFrame.vue";
import QrCardGallery from "@/components/event/QrCardGallery.vue";
import QrCardBackdrop from "@/components/event/qrDesigns/QrCardBackdrop.vue";
import QrCardDesignPanel from "@/components/event/QrCardDesignPanel.vue";
import {
  DEFAULT_QR_CARD_DESIGN,
  DEFAULT_QR_CARD_TEXT,
  isValidQrCardDesign,
} from "@/helpers/qrCardOptions";
import {
  findQrCardByFile,
  type QrCardDesign,
} from "@/helpers/qrCardCatalog";
import {
  findV2DesignByFile,
  type QrV2Design,
} from "@/helpers/qrCardDesignsV2";
import {
  cloneQrCardStyle,
  DEFAULT_QR_CARD_STYLE,
  isDefaultQrCardStyle,
  resolveQrCardStyle,
  scannableQrForeground,
  serializeQrCardStyle,
  type QrCardStyle,
} from "@/helpers/qrCardStyle";
import { notify } from "@/helpers/notify";

export default defineComponent({
  name: "EventQRCardView",

  components: {
    EventAlbumTabs,
    EventQR,
    QrCardFrame,
    QrCardGallery,
    QrCardBackdrop,
    QrCardDesignPanel,
  },

  data() {
    return {
      isDownloadingQR: false as boolean,
      isDownloadingCard: false as boolean,
      isSaving: false as boolean,
      selectedQR: DEFAULT_QR_CARD_DESIGN as string,
      cardText: DEFAULT_QR_CARD_TEXT as string,
      cardStyle: cloneQrCardStyle(DEFAULT_QR_CARD_STYLE) as QrCardStyle,
      settingsTab: "template" as "template" | "design",
    };
  },

  watch: {
    event() {
      this.setForm();
    },
  },

  created() {
    this.setForm();
    const design = this.$route.query.design;
    if (typeof design === "string" && isValidQrCardDesign(design)) {
      this.selectedQR = design;
    }
  },

  computed: {
    event(): IEvent {
      return this.$store.getters["event/getEvent"];
    },

    eventName(): string {
      return this.$store.getters["event/getEventName"] || "האירוע שלכם";
    },

    selectedCard(): QrCardDesign | undefined {
      return findQrCardByFile(this.selectedQR);
    },

    selectedV2(): QrV2Design | undefined {
      return findV2DesignByFile(this.selectedQR);
    },

    templateQrColor(): string {
      return this.selectedCard?.qrColor || "#12100e";
    },

    /** Dark modules over the transparent quiet zone. */
    qrForeground(): string {
      return scannableQrForeground(this.cardStyle.qrForeground, this.templateQrColor);
    },

    qrBackground(): string {
      return "transparent";
    },

    templateTextColor(): string {
      return this.selectedCard?.textColor || "#161310";
    },

    qrRenderSize(): number {
      return Math.round(280 * (this.cardStyle.qrSize / 52));
    },

    overlayStyle(): Record<string, string> {
      return {
        background: this.cardStyle.overlayColor,
        opacity: String(this.cardStyle.overlayOpacity / 100),
      };
    },

    cardSurfaceStyle(): Record<string, string> {
      return {
        borderRadius: `${this.cardStyle.cornerRadius}px`,
      };
    },

    exportSurfaceStyle(): Record<string, string> {
      return {
        borderRadius: `${this.cardStyle.cornerRadius}px`,
      };
    },

    downloadCardText(): string {
      return this.isDownloadingCard ? "מוריד..." : "הורדת הכרטיס";
    },

    downloadQRText(): string {
      return this.isDownloadingQR ? "מוריד..." : "הורדת QR בלבד";
    },

    isDefaultSelection(): boolean {
      return (
        this.selectedQR === DEFAULT_QR_CARD_DESIGN &&
        this.cardText.trim() === DEFAULT_QR_CARD_TEXT &&
        isDefaultQrCardStyle(this.cardStyle)
      );
    },

    showCardTagline(): boolean {
      return !this.selectedCard?.hideCta;
    },

    cardTagline(): string {
      const trimmed = this.cardText.trim();
      return trimmed || "סרקו והעלו תמונות";
    },
  },

  methods: {
    onSelectDesign(file: string) {
      this.selectedQR = file;
    },

    setForm() {
      const savedDesign = this.event?.config?.qr_card_design;
      this.selectedQR = isValidQrCardDesign(savedDesign)
        ? savedDesign
        : DEFAULT_QR_CARD_DESIGN;
      const savedText = this.event?.config?.qr_card_text?.trim();
      this.cardText = savedText || DEFAULT_QR_CARD_TEXT;
      this.cardStyle = resolveQrCardStyle(this.event?.config?.qr_card_style);
    },

    resetStyleToTemplate() {
      this.cardStyle = cloneQrCardStyle(DEFAULT_QR_CARD_STYLE);
    },

    scrollToPreview() {
      const el = this.$refs.eventCard as HTMLElement | undefined;
      el?.scrollIntoView({ behavior: "smooth", block: "start" });
    },

    async saveSettings() {
      this.isSaving = true;
      try {
        await this.$store.dispatch("event/updateQrCardSettings", {
          design: this.selectedQR,
          text: this.cardText.trim(),
          style: serializeQrCardStyle(this.cardStyle),
        });
        notify({ text: "הכרטיס נשמר", type: "success" });
      } catch (error) {
        console.error(error);
        notify({ text: "שמירת הכרטיס נכשלה", type: "error" });
      } finally {
        this.isSaving = false;
      }
    },

    async resetToDefaults() {
      this.selectedQR = DEFAULT_QR_CARD_DESIGN;
      this.cardText = DEFAULT_QR_CARD_TEXT;
      this.cardStyle = cloneQrCardStyle(DEFAULT_QR_CARD_STYLE);
      await this.saveSettings();
    },

    async downloadCard() {
      try {
        const cardElement =
          (this.$refs.exportCard as HTMLElement) ||
          (this.$refs.eventCard as HTMLElement);
        if (!cardElement) return;
        this.isDownloadingCard = true;
        const canvas = await html2canvas(cardElement, {
          scale: 3,
          useCORS: true,
          logging: false,
          backgroundColor: null,
        });
        const link = document.createElement("a");
        link.download = "event-card-high-quality.jpeg";
        link.href = canvas.toDataURL("image/jpeg", 1.0);
        link.click();
      } catch (error) {
        console.error("Failed to download the event card as an image:", error);
      } finally {
        this.isDownloadingCard = false;
      }
    },

    downloadQRCode() {
      try {
        const qrComp = this.$refs.qrComp as any;
        const svgElement =
          qrComp?.$refs?.qrSvg?.$el ||
          qrComp?.$el?.querySelector?.("svg");
        if (!svgElement) {
          console.error("QR Code SVG not found.");
          return;
        }
        this.isDownloadingQR = true;
        const svgData = new XMLSerializer().serializeToString(svgElement);
        const canvas = document.createElement("canvas");
        const ctx = canvas.getContext("2d");
        const img = new Image();
        img.onload = () => {
          canvas.width = img.width;
          canvas.height = img.height;
          ctx?.drawImage(img, 0, 0);
          const link = document.createElement("a");
          link.download = "qr-code.jpeg";
          link.href = canvas.toDataURL("image/jpeg");
          link.click();
          this.isDownloadingQR = false;
        };
        img.onerror = () => {
          this.isDownloadingQR = false;
        };
        img.src = `data:image/svg+xml;base64,${btoa(
          unescape(encodeURIComponent(svgData))
        )}`;
      } catch (error) {
        console.error("Failed to download the QR code as an image:", error);
        this.isDownloadingQR = false;
      }
    },
  },
});
</script>

<style lang="scss" scoped>
.qr-purpose * {
  color: inherit;
}

.qr-purpose {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  background: var(--deep, #12100e);
  color: #fff;
  border-radius: 18px;
  padding: 16px 18px;
  margin-bottom: 16px;
}
.qr-purpose__ico {
  width: 40px;
  height: 40px;
  flex: none;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
  display: grid;
  place-items: center;
}
.qr-purpose__ico svg {
  width: 22px;
  height: 22px;
}
.qr-purpose strong {
  display: block;
  font-size: 1.02rem;
  font-weight: 800;
  margin-bottom: 2px;
}
.qr-purpose p {
  margin: 0;
  color: #ece6dc;
  font-size: 0.95rem;
  line-height: 1.45;
  font-weight: 500;
}
.qr-purpose ol {
  margin: 8px 0 0;
  padding: 0 1.1em 0 0;
  color: #ece6dc;
  font-size: 0.92rem;
  font-weight: 600;
}
.qr-purpose li {
  margin: 2px 0;
}

.qr-page {
  color: var(--ink, #161310);
  overflow-x: clip;
  overflow-y: visible;
  max-width: 100%;
  display: flex;
  flex-direction: column;
}
.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  border-radius: 999px;
  padding: 0 22px;
  height: 40px;
  font-weight: 800;
  font-size: 0.95rem;
  border: 0;
  cursor: pointer;
  font-family: inherit;
  width: auto;
  white-space: nowrap;
  box-sizing: border-box;
}
.btn .material-symbols-outlined {
  font-size: 1.2rem;
  line-height: 1;
}
.btn-primary {
  background: linear-gradient(135deg, #dc5b66, #c9a36a);
  color: #fff;
  box-shadow: 0 8px 22px rgba(201, 163, 106, 0.45);
}
.btn-outline {
  background: #fff;
  color: var(--ink, #161310);
  border: 1.5px solid rgba(22, 19, 16, 0.18);
  box-shadow: none;
}
.btn-ghost {
  background: transparent;
  color: var(--ink, #161310);
  border: 1.5px solid transparent;
  box-shadow: none;
}
.btn-ghost:hover {
  background: rgba(22, 19, 16, 0.05);
}
.btn[disabled] {
  opacity: 0.45;
  cursor: default;
}
.btn-reset {
  appearance: none;
  background: none;
  border: 0;
  padding: 4px 2px;
  margin: 0;
  font: inherit;
  font-size: 0.88rem;
  font-weight: 600;
  color: #8a8278;
  cursor: pointer;
  text-decoration: underline;
  text-underline-offset: 3px;
  width: fit-content;
  align-self: flex-start;
}
.btn-reset:hover:not([disabled]) {
  color: var(--ink, #161310);
}
.btn-reset[disabled] {
  opacity: 0.45;
  cursor: default;
  text-decoration: none;
}
.page {
  padding: 8px 0 48px;
  overflow-x: clip;
  overflow-y: visible;
}
.qr-layout {
  display: grid;
  /* RTL: first column sits on the right (gallery + controls), preview on the left. */
  grid-template-columns: minmax(0, 1.2fr) minmax(280px, 0.85fr);
  gap: 28px;
  align-items: start;
}
.qr-settings-col {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.qr-tabs {
  display: flex;
  gap: 6px;
  padding: 4px;
  background: #fff;
  border-radius: 999px;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.06);
  width: fit-content;
  max-width: 100%;
  position: sticky;
  top: calc(var(--nav, 72px) + 12px);
  z-index: 6;
}
.qr-tab {
  appearance: none;
  border: 0;
  background: transparent;
  color: #5e564e;
  font: inherit;
  font-weight: 800;
  border-radius: 999px;
  padding: 8px 18px;
  cursor: pointer;
}
.qr-tab.on {
  background: #12100e;
  color: #fff;
}
.qr-preview-col {
  position: sticky;
  top: calc(var(--nav, 72px) + 16px);
  min-width: 0;
  max-width: 100%;
  max-height: calc(100dvh - var(--nav, 72px) - 28px);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
}
.qr-preview-label {
  margin: 0;
  font-size: 0.78rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  color: #8a8278;
}
.qr-live {
  position: relative;
  /* Keep the whole card inside the sticky viewport, including short laptop screens. */
  width: min(420px, 100%, calc((100dvh - var(--nav, 72px) - 56px) * 3 / 4.2));
  margin-inline: auto;
  aspect-ratio: 3 / 4.2;
  border-radius: 22px;
  overflow: hidden;
  isolation: isolate;
  box-shadow: 0 24px 60px rgba(18, 16, 14, 0.16);
  background: #12100e;
}
.qr-live .bg,
.qr-export-card .bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}
.qr-overlay {
  position: absolute;
  inset: 0;
  z-index: 0;
  pointer-events: none;
}
.meta-card {
  background: #fff;
  border-radius: 26px;
  padding: 20px 22px;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);
}
.meta-card h3 {
  margin: 0;
  font-size: 1.22rem;
  font-weight: 800;
}
.hint {
  color: var(--muted, #5e564e);
  margin: 6px 0 14px;
}
.meta-actions {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 12px;
  margin-top: 16px;
}
.meta-actions__downloads {
  display: flex;
  flex-direction: row;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}
.qr-preview-fab {
  display: none;
}
.qr-export-card {
  position: fixed;
  left: -10000px;
  top: 0;
  width: 420px;
  aspect-ratio: 3 / 4.2;
  overflow: hidden;
  isolation: isolate;
  pointer-events: none;
  z-index: -1;
  background: #12100e;
}
@media (max-width: 1024px) {
  .qr-purpose {
    order: 3;
    margin-top: 16px;
    margin-bottom: 0;
  }
  .page {
    order: 2;
  }
  .qr-layout {
    display: flex;
    flex-direction: column;
    gap: 14px;
  }
  .qr-layout > * {
    min-width: 0;
    max-width: 100%;
  }
  /* Let tabs, preview, and the active panel reorder without a long gallery scroll. */
  .qr-settings-col {
    display: contents;
  }
  .qr-tabs {
    order: 1;
    top: 8px;
  }
  .qr-preview-col {
    position: static;
    order: 2;
    max-height: none;
  }
  .qr-gallery,
  .meta-card {
    order: 3;
  }
  .qr-live {
    width: min(168px, 52vw);
  }
  .qr-preview-label {
    display: none;
  }
  .qr-preview-fab {
    display: inline-flex;
    position: fixed;
    inset-inline-start: 16px;
    bottom: calc(88px + env(safe-area-inset-bottom, 0px));
    z-index: 30;
    border: 0;
    border-radius: 999px;
    padding: 10px 16px;
    font: inherit;
    font-weight: 800;
    background: #12100e;
    color: #fff;
    box-shadow: 0 8px 22px rgba(18, 16, 14, 0.28);
  }
  .meta-actions__downloads {
    width: 100%;
  }
  .meta-actions__downloads .btn {
    flex: 1 1 auto;
    min-width: 0;
  }
}
@media (max-width: 420px) {
  .meta-actions__downloads {
    flex-direction: column;
    align-items: stretch;
  }
  .meta-actions__downloads .btn,
  .meta-actions > .btn-primary {
    width: 100%;
  }
}
</style>

<style>
/* overflow-x:hidden on the host column computes overflow-y to auto and breaks sticky. */
.event-content:has(.qr-page) {
  overflow-x: clip;
  overflow-y: visible;
}
@media (max-width: 1024px) {
  .qr-page .album-kicker,
  .qr-page .album-lede {
    display: none;
  }
  .qr-page .album-head {
    margin-bottom: 4px;
  }
  .qr-page .album-head h1 {
    font-size: 1.25rem;
  }
  .qr-page .album-tabs {
    margin-bottom: 8px;
    padding-bottom: 8px;
  }
}
</style>
