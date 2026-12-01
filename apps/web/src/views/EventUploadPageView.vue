<template>
  <div class="upload-page">
    <header class="page-head">
      <div>
        <h1>עמוד העלאה לאורחים</h1>
        <p class="lede">הגדרות תצוגה עם תצוגה מקדימה חיה בטלפון.</p>
      </div>
    </header>

    <div class="layout">
      <form class="settings" @submit.prevent="submit">
        <EventSwitchPanel
          title="תצוגה בעמוד העלאות"
          :items="displaySwitches"
          :values="config"
          @toggle="toggle"
        />

        <CoverTextSettings
          v-model="coverText"
          :show-name="config.preview_site_display_name"
          :show-date="config.preview_site_display_date"
        />

        <EventSwitchPanel
          title="עורך התמונות לאורחים"
          lede="כשאורח בוחר תמונה אחת, העורך נפתח לפני ההעלאה. כבו כלים שלא מתאימים לאירוע. כשכל הכלים כבויים, התמונות עולות בלי עורך."
          :items="editorSwitches"
          :values="editorTools"
          @toggle="toggleEditorTool"
        />

        <details class="more">
          <summary>הגדרות נוספות</summary>
          <EventSwitchPanel
            title="הרשאות אורחים"
            :items="permissionSwitches"
            :values="config"
            @toggle="toggle"
          />
        </details>

        <div class="form-actions">
          <MainButton type="submit" :loading="loading" text="שמור" />
        </div>

        <section class="links-card">
          <h2>קישור לעמוד העלאות</h2>
          <div class="link-row">
            <div class="link-meta">
              <strong>עמוד העלאות</strong>
              <small class="link-url" dir="ltr">{{ uploadPageUrl }}</small>
            </div>
            <CopyLinkButton :text="uploadPageUrl" />
          </div>
        </section>
      </form>

      <aside class="phone-wrap" aria-label="תצוגה מקדימה">
        <div class="phone">
          <div
            class="phone-bg"
            :style="phoneBgStyle"
          ></div>
          <div class="phone-content" :class="{ 'phone-content--top': hasTopText }">
            <div v-if="hasTopText" class="phone-top">
              <h3 v-if="showNameAt('top')" :style="previewTextStyle('name')">{{ eventName }}</h3>
              <p v-if="showDateAt('top')" class="date" :style="previewTextStyle('date')">
                {{ eventDate }}
              </p>
            </div>
            <div class="phone-spacer" aria-hidden="true"></div>
            <h3 v-if="showNameAt('bottom')" :style="previewTextStyle('name')">{{ eventName }}</h3>
            <p v-if="showDateAt('bottom')" class="date" :style="previewTextStyle('date')">
              {{ eventDate }}
            </p>
            <button type="button" class="phone-cta">{{ welcomePreview }}</button>
            <button
              v-if="config.preview_link_to_album_page_from_upload_page"
              type="button"
              class="phone-link"
            >
              צפו באלבום
            </button>
            <small v-if="config.video_upload_enabled">אפשר גם סרטון</small>
            <small v-if="enabledEditorToolCount">
              עריכה לפני העלאה · {{ enabledEditorToolCount }} כלים
            </small>
          </div>
        </div>
      </aside>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import type {
  NavigationGuardNext,
  RouteLocationNormalized,
} from "vue-router";
import MainButton from "@/components/library/buttons/MainButton.vue";
import CopyLinkButton from "@/components/ui/CopyLinkButton.vue";
import EventSwitchPanel, {
  SwitchItem,
} from "@/components/event/EventSwitchPanel.vue";
import { IEvent } from "@/helpers/interfaces";
import {
  TOOLS,
  ALL_TOOL_IDS,
  type EditorToolId,
} from "@/components/photo-editor/editorData";
import { disabledEditorTools } from "@/components/photo-editor/editorEventInfo";
import CoverTextSettings from "@/components/event/CoverTextSettings.vue";
import {
  coverTextShadow,
  uploadPageOptionsOf,
  DEFAULT_UPLOAD_PAGE_OPTIONS,
  type CoverTextKey,
  type CoverTextPosition,
  type UploadPageOptions,
} from "@/helpers/uploadPageOptions";

const EDITOR_TOOL_HINTS: Record<EditorToolId, string> = {
  crop: "יחסים קבועים, יישור והיפוך",
  rotate: "סיבוב 90° ויישור עדין",
  filters: "10 פילטרים מוכנים",
  adjust: "בהירות, ניגודיות, רוויה, חמימות",
  text: "8 גופנים בעברית",
  draw: "מכחול, מרקר ומחק",
  stickers: "מדבקות עם שמות ותאריך האירוע",
  frames: "מסגרות עם שמות ותאריך האירוע",
};

type ConfigKey =
  | "preview_site_display_image"
  | "preview_site_display_name"
  | "preview_site_display_date"
  | "video_upload_enabled"
  | "preview_link_to_album_page_from_upload_page";

export default defineComponent({
  name: "EventUploadPageView",

  components: { MainButton, CopyLinkButton, EventSwitchPanel, CoverTextSettings },

  data() {
    return {
      loading: false,
      config: {
        preview_site_display_image: false,
        preview_site_display_name: false,
        preview_site_display_date: false,
        video_upload_enabled: true,
        preview_link_to_album_page_from_upload_page: false,
      } as Record<ConfigKey, boolean>,
      displaySwitches: [
        {
          key: "preview_site_display_image",
          title: "תמונת כיסוי ברקע",
          hint: "כרקע של עמוד ההעלאה",
        },
        {
          key: "preview_site_display_name",
          title: "שם האירוע",
          hint: "על תמונת הכיסוי · מיקום וצבע בהמשך",
        },
        {
          key: "preview_site_display_date",
          title: "התאריך",
          hint: "על תמונת הכיסוי · מיקום וצבע בהמשך",
        },
      ] as SwitchItem[],
      permissionSwitches: [
        {
          key: "video_upload_enabled",
          title: "אפשרות להעלות סרטון",
          hint: "כבוי — רק תמונות",
        },
        {
          key: "preview_link_to_album_page_from_upload_page",
          title: "כפתור «צפו באלבום»",
          hint: "קישור לאלבום מעמוד ההעלאה",
        },
      ] as SwitchItem[],
      editorTools: Object.fromEntries(
        ALL_TOOL_IDS.map((id) => [id, true])
      ) as Record<EditorToolId, boolean>,
      editorSwitches: TOOLS.map((t) => ({
        key: t.id,
        title: t.name,
        hint: EDITOR_TOOL_HINTS[t.id],
      })) as SwitchItem[],
      coverText: {
        name: { ...DEFAULT_UPLOAD_PAGE_OPTIONS.name },
        date: { ...DEFAULT_UPLOAD_PAGE_OPTIONS.date },
      } as UploadPageOptions,
      savedSnapshot: "" as string,
    };
  },

  beforeRouteLeave(
    _to: RouteLocationNormalized,
    _from: RouteLocationNormalized,
    next: NavigationGuardNext
  ) {
    if (this.isDirty && !window.confirm("יש שינויים שלא נשמרו. לעזוב בלי לשמור?")) {
      next(false);
      return;
    }
    next();
  },

  computed: {
    event(): IEvent {
      return this.$store.getters["event/getEvent"];
    },
    eventPath(): string {
      return this.$store.getters["event/getEventPath"];
    },
    eventName(): string {
      return this.$store.getters["event/getEventName"] || "";
    },
    eventDate(): string {
      return this.$store.getters["event/getEventDate"] || "";
    },
    eventImage(): string {
      return this.$store.getters["event/getEventImage"] || "";
    },
    welcomePreview(): string {
      return this.event?.config?.welcome_text || "תעלו ותשתפו";
    },
    phoneBgStyle(): Record<string, string> {
      if (this.config.preview_site_display_image && this.eventImage) {
        return {
          backgroundImage: `url(${this.eventImage})`,
          backgroundSize: "cover",
          backgroundPosition: "center",
        };
      }
      return { background: "#12100e" };
    },
    uploadPageUrl(): string {
      return `${window.location.origin}/event/uploads/${this.eventPath}`;
    },
    currentSnapshot(): string {
      return JSON.stringify([this.config, this.editorTools, this.coverText]);
    },
    enabledEditorToolCount(): number {
      return ALL_TOOL_IDS.filter((id) => this.editorTools[id]).length;
    },
    hasTopText(): boolean {
      return this.showNameAt("top") || this.showDateAt("top");
    },
    isDirty(): boolean {
      return this.currentSnapshot !== this.savedSnapshot;
    },
  },

  watch: {
    event: {
      immediate: true,
      handler() {
        this.syncFromEvent();
      },
    },
  },

  methods: {
    syncFromEvent() {
      const cfg = this.event?.config;
      this.config.preview_site_display_image =
        cfg?.preview_site_display_image ?? false;
      this.config.preview_site_display_name =
        cfg?.preview_site_display_name ?? false;
      this.config.preview_site_display_date =
        cfg?.preview_site_display_date ?? false;
      this.config.video_upload_enabled = cfg?.video_upload_enabled ?? true;
      this.config.preview_link_to_album_page_from_upload_page =
        cfg?.preview_link_to_album_page_from_upload_page ?? false;
      this.coverText = uploadPageOptionsOf(this.event);
      const off = disabledEditorTools(this.event);
      ALL_TOOL_IDS.forEach((id) => {
        this.editorTools[id] = !off.includes(id);
      });
      this.$nextTick(() => {
        this.savedSnapshot = this.currentSnapshot;
      });
    },

    showNameAt(pos: CoverTextPosition): boolean {
      return this.config.preview_site_display_name && this.coverText.name.position === pos;
    },
    showDateAt(pos: CoverTextPosition): boolean {
      return this.config.preview_site_display_date && this.coverText.date.position === pos;
    },
    previewTextStyle(key: CoverTextKey): Record<string, string> {
      const color = this.coverText[key].color;
      return { color, textShadow: coverTextShadow(color) };
    },

    toggleEditorTool(key: string) {
      const id = key as EditorToolId;
      this.editorTools[id] = !this.editorTools[id];
    },

    toggle(key: string) {
      const k = key as ConfigKey;
      this.config[k] = !this.config[k];
    },

    async submit() {
      this.loading = true;
      const configPayload: Record<string, string> = {};
      (Object.keys(this.config) as ConfigKey[]).forEach((key) => {
        configPayload[key] = this.config[key] ? "true" : "false";
      });
      // Sent as a JSON string so an empty list survives multipart/form-data.
      configPayload.photo_editor_options = JSON.stringify({
        disabled_tools: ALL_TOOL_IDS.filter((id) => !this.editorTools[id]),
      });
      configPayload.upload_page_options = JSON.stringify(this.coverText);
      const result = await this.$store.dispatch("event/update", {
        config: configPayload,
      });
      this.loading = false;
      if (result) {
        this.savedSnapshot = this.currentSnapshot;
      }
    },
  },
});
</script>

<style lang="scss" scoped>
.page-head h1 {
  margin: 0;
  font-size: clamp(1.9rem, 3vw, 2.55rem);
  font-weight: 900;
  letter-spacing: -0.04em;
}
.lede {
  margin: 8px 0 0;
  color: #5e564e;
}
.layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 320px;
  gap: 28px;
  margin-top: 18px;
  align-items: start;
}
.settings {
  display: flex;
  flex-direction: column;
  gap: 18px;
}
.more summary {
  cursor: pointer;
  font-weight: 800;
  color: #5e564e;
  margin-bottom: 10px;
}
.links-card {
  background: #fff;
  border-radius: 22px;
  padding: 18px 20px;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);
}
.links-card h2 {
  margin: 0 0 10px;
  font-size: 1.1rem;
}
.link-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}
.link-meta {
  flex: 1;
  min-width: 0;
  text-align: start;
}
.link-meta strong {
  display: block;
}
.link-url {
  display: block;
  margin-top: 2px;
  color: #8a8278;
  font-size: 0.82rem;
  direction: ltr;
  unicode-bidi: isolate;
  text-align: right;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.phone-wrap {
  position: sticky;
  top: 88px;
}
.phone {
  position: relative;
  width: 280px;
  height: 560px;
  margin-inline: auto;
  border-radius: 36px;
  overflow: hidden;
  box-shadow: 0 24px 60px rgba(18, 16, 14, 0.2);
  border: 10px solid #12100e;
}
.phone-bg {
  position: absolute;
  inset: 0;
}
.phone-content {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-start;
  gap: 8px;
  padding: 28px 18px 36px;
  background: linear-gradient(180deg, transparent 20%, rgba(18, 16, 14, 0.72));
  color: #fff;
  text-align: center;
}
.phone-content--top {
  background: linear-gradient(
    180deg,
    rgba(18, 16, 14, 0.62) 0%,
    transparent 30%,
    transparent 45%,
    rgba(18, 16, 14, 0.72) 100%
  );
}
.phone-top {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  width: 100%;
}
.phone-spacer {
  flex: 1 0 0;
}
.phone-content h3 {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 900;
  letter-spacing: -0.03em;
}
.date {
  margin: 0;
  opacity: 0.92;
}
.phone-cta,
.phone-link {
  border: 0;
  border-radius: 999px;
  padding: 12px 18px;
  font-weight: 800;
  font-family: inherit;
}
.phone-cta {
  background: linear-gradient(135deg, var(--rose, #dc5b66), var(--gold, #c9a36a));
  color: #fff;
  width: 100%;
}
.phone-link {
  background: rgba(255, 255, 255, 0.16);
  color: #fff;
  width: 100%;
}
.phone-content small {
  opacity: 0.85;
  font-weight: 600;
}
@media (max-width: 900px) {
  .layout {
    grid-template-columns: 1fr;
  }
  .phone-wrap {
    order: -1;
    position: static;
  }
}
</style>
