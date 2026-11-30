<template>
  <main
    class="upload-guest"
    :class="{
      'upload-guest--cover': showCoverShell,
      'upload-guest--ready': !loading && canShow && event,
    }"
  >
    <img
      v-if="showCoverShell && coverSrc"
      class="upload-guest-cover"
      :src="coverSrc"
      alt=""
      width="1080"
      height="1920"
      decoding="async"
    />

    <PhotoEditorModal
      :open="editorOpen"
      :file="selectedFile"
      :event-info="editorEventInfo"
      :disabled-tools="editorDisabledTools"
      @cancel="closeEditor"
      @confirm="onEditorConfirm"
    />

    <div
      v-if="loading || (canShow && event)"
      class="upload-guest-scrim"
      :class="{
        'upload-guest-scrim--loading': loading,
        'upload-guest-scrim--top': !loading && hasTopText,
      }"
    >
      <template v-if="loading">
        <div class="upload-guest-spacer" aria-hidden="true"></div>
        <p class="upload-guest-brand upload-guest-brand--on-cover">SnapShare</p>
        <h1 class="upload-guest-title upload-guest-title--skel">רק רגע, מסיים לטעון…</h1>
        <button
          class="upload-guest-cta"
          type="button"
          disabled
          aria-busy="true"
          aria-label="טוען עמוד העלאה"
        >
          <span class="upload-guest-cta-text">טוען…</span>
        </button>
      </template>

      <template v-else-if="canShow && event">
        <div v-if="hasTopText" class="upload-guest-top">
          <h1
            v-if="displayName && coverText.name.position === 'top'"
            class="upload-guest-title"
            :style="coverTextStyle('name')"
          >
            {{ event.name }}
          </h1>
          <p
            v-if="displayDate && coverText.date.position === 'top'"
            class="upload-guest-date"
            :style="coverTextStyle('date')"
          >
            {{ eventDate }}
          </p>
        </div>
        <div class="upload-guest-spacer" aria-hidden="true"></div>
        <h1
          v-if="displayName && coverText.name.position === 'bottom'"
          class="upload-guest-title"
          :style="coverTextStyle('name')"
        >
          {{ event.name }}
        </h1>
        <p
          v-if="displayDate && coverText.date.position === 'bottom'"
          class="upload-guest-date"
          :style="coverTextStyle('date')"
        >
          {{ eventDate }}
        </p>

        <button
          ref="uploadCta"
          class="upload-guest-cta"
          :class="{ 'upload-guest-cta--uploading': isUploading }"
          type="button"
          :disabled="isUploading"
          :aria-controls="fileInputId"
          @click="triggerFileUpload"
        >
          <span
            class="upload-guest-cta-progress"
            :style="{ width: `${uploadProgress}%` }"
            aria-hidden="true"
          ></span>
          <span class="upload-guest-cta-text" v-if="isUploading">
            מעלה{{ batchCounter }}... {{ uploadProgress }}%
          </span>
          <span class="upload-guest-cta-text" v-else>{{ welcomeText }}</span>
        </button>

        <GuestUploadBatch
          v-if="batch.length"
          :items="batch"
          :busy="isUploading"
          :can-edit="editorAvailable"
          :album-path="showAlbumPageLink ? albumPagePath : ''"
          @edit="editBatchItem"
          @close="clearBatch"
        />

        <router-link
          v-if="showAlbumPageLink && !batch.length"
          class="upload-guest-album"
          :to="albumPagePath"
        >
          צפו באלבום
        </router-link>
        <router-link
          v-if="showFindMeLink && !batch.length"
          class="upload-guest-album upload-guest-findme"
          :to="findMePath"
        >
          מצא אותי באלבום
        </router-link>

        <input
          :id="fileInputId"
          type="file"
          ref="fileInput"
          class="upload-guest-file"
          :accept="acceptFileTypes"
          multiple
          :aria-label="welcomeText"
          @change="handleFileChange"
        />
      </template>
    </div>

    <div v-else class="upload-guest-state">
      <p class="upload-guest-brand">SnapShare</p>
      <h1>מצטערים, אך האירוע אינו פעיל כרגע</h1>
      <p class="upload-guest-state-body">בדקו עם המארחים או נסו שוב מאוחר יותר.</p>
    </div>
  </main>
</template>

<script lang="ts">
import { IUserInfo, IEvent } from "@/helpers/interfaces";
import {
  computed,
  defineComponent,
  nextTick,
  onBeforeUnmount,
  ref,
  watch,
} from "vue";
import { useRoute, useRouter } from "vue-router";
import { useStore } from "vuex";
import { StatusEnum } from "@/helpers/enums";
import Auth from "@/helpers/Auth";
import PhotoEditorModal from "@/components/photo-editor/PhotoEditorModal.vue";
import GuestUploadBatch, {
  type GuestBatchItem,
} from "@/components/photo-editor/GuestUploadBatch.vue";
import {
  buildEditorEvent,
  disabledEditorTools,
} from "@/components/photo-editor/editorEventInfo";
import { ALL_TOOL_IDS } from "@/components/photo-editor/editorData";
import { notify } from "@/helpers/notify";
import {
  coverTextShadow,
  uploadPageOptionsOf,
  type CoverTextKey,
} from "@/helpers/uploadPageOptions";
import { validateUploadFile } from "@/helpers/uploadValidation";
import { getOrCreateDeviceId, trackEvent } from "@/helpers/deviceAnalytics";
import {
  useWebMCPTools,
  type WebMCPToolDefinition,
} from "@/composables/useWebMCPTool";

export default defineComponent({
  name: "EventUploadsView",

  components: {
    PhotoEditorModal,
    GuestUploadBatch,
  },

  setup() {
    const store = useStore();
    const route = useRoute();
    const router = useRouter();
    const fileInput = ref<HTMLInputElement | null>(null);
    const uploadCta = ref<HTMLButtonElement | null>(null);
    const fileInputId = "guest-upload-file";

    const loading = ref(true);
    const isUploading = ref(false);
    const uploadProgress = ref(0);
    const editorOpen = ref(false);
    const selectedFile = ref<File | null>(null);
    const batch = ref<GuestBatchItem[]>([]);
    const batchCounter = ref("");
    let batchSeq = 0;
    let editingBatchId: number | null = null;

    const event = computed(
      () => store.getters["event/getEvent"] as IEvent | null
    );
    const user = computed(
      () => store.getters["user/getUser"] as IUserInfo | null
    );

    const canShow = computed(() => {
      if (loading.value) return false;
      if (event.value?.status === StatusEnum.IN_PROGRESS) return true;
      if (
        event.value?.status !== StatusEnum.IN_PROGRESS &&
        event.value?.user_id === user.value?.id
      ) {
        return true;
      }
      return false;
    });

    const displayName = computed(
      () => event.value?.config.preview_site_display_name ?? false
    );
    const displayImage = computed(
      () => event.value?.config.preview_site_display_image ?? false
    );
    const displayDate = computed(
      () => event.value?.config.preview_site_display_date ?? false
    );
    const coverText = computed(() => uploadPageOptionsOf(event.value));
    const hasTopText = computed(
      () =>
        (displayName.value && coverText.value.name.position === "top") ||
        (displayDate.value && coverText.value.date.position === "top")
    );
    const coverTextStyle = (key: CoverTextKey) => {
      const color = coverText.value[key].color;
      return { color, textShadow: coverTextShadow(color) };
    };
    const showAlbumPageLink = computed(
      () =>
        event.value?.config?.preview_link_to_album_page_from_upload_page ??
        false
    );
    const welcomeText = computed(
      () => event.value?.config?.welcome_text || "תעלו ותשתפו"
    );
    const eventDate = computed(() =>
      String(store.getters["event/getEventDate"] || "").replaceAll("/", ".")
    );
    const albumPagePath = computed(() => {
      const eventPath = event.value?.path ?? route.params.event_path;
      return `/event/open-gallery/${eventPath}`;
    });
    const showFindMeLink = computed(
      () =>
        Boolean(event.value?.face_recognition?.enabled) &&
        event.value?.face_recognition?.status === "ready"
    );
    const findMePath = computed(() => `${albumPagePath.value}?findme=1`);

    const editorEventInfo = computed(() => buildEditorEvent(event.value));
    const editorDisabledTools = computed(() =>
      disabledEditorTools(event.value)
    );
    // The owner can turn tools off one by one; with every tool off the editor is skipped.
    const editorAvailable = computed(
      () => editorDisabledTools.value.length < ALL_TOOL_IDS.length
    );

    const videoUploadEnabled = computed(() => {
      return event.value?.config?.video_upload_enabled ?? true;
    });

    const acceptFileTypes = computed(() =>
      videoUploadEnabled.value ? "image/*,video/*" : "image/*"
    );

    const coverSrc = computed(() => {
      if (!(canShow.value && event.value) && !loading.value) return "";
      if (canShow.value && displayImage.value) {
        return String(store.getters["event/getEventImage"] || "");
      }
      if (canShow.value) return "/assets/upload-default-image.png";
      return "";
    });

    const showCoverShell = computed(
      () => loading.value || Boolean(canShow.value && event.value)
    );

    let prevTitle = "";

    watch(
      () => [canShow.value, event.value?.name] as const,
      ([ok, name]) => {
        if (!ok || !name) return;
        if (!prevTitle) prevTitle = document.title;
        document.title = `${name} · העלאה · SnapShare`;
      }
    );

    onBeforeUnmount(() => {
      if (prevTitle) document.title = prevTitle;
    });

    const triggerFileUpload = () => {
      fileInput.value?.click();
    };

    const focusUploadCta = async () => {
      await nextTick();
      uploadCta.value?.focus();
      uploadCta.value?.scrollIntoView({ block: "center", behavior: "smooth" });
    };

    const revokeBatch = () => {
      batch.value.forEach((i) => {
        if (i.url) URL.revokeObjectURL(i.url);
      });
    };

    const clearBatch = () => {
      if (isUploading.value) return;
      revokeBatch();
      batch.value = [];
    };

    onBeforeUnmount(revokeBatch);

    const handleFileChange = async (ev: Event) => {
      const target = ev.target as HTMLInputElement;
      const picked = Array.from(target.files || []);
      if (!picked.length) return;

      target.value = "";

      const valid: File[] = [];
      for (const file of picked) {
        const validation = validateUploadFile(file, {
          videoUploadEnabled: videoUploadEnabled.value,
        });
        if (!validation.valid) {
          notify({
            text: picked.length > 1 ? `${file.name}: ${validation.error}` : validation.error,
            type: "error",
            duration: 5000,
          });
          continue;
        }
        valid.push(file);
      }
      if (!valid.length) return;

      // One photo: open the editor straight away (as before).
      if (
        valid.length === 1 &&
        !valid[0].type.startsWith("video/") &&
        editorAvailable.value
      ) {
        editingBatchId = null;
        selectedFile.value = valid[0];
        editorOpen.value = true;
        return;
      }

      // A single video (or a photo when the owner turned every tool off) uploads as before.
      if (valid.length === 1) {
        await uploadFileWithProgress(valid[0]);
        return;
      }

      // Several files: upload directly; each photo gets an "ערוך" button.
      await uploadBatch(valid);
    };

    const uploadBatch = async (files: File[]) => {
      clearBatch();
      const items: GuestBatchItem[] = files.map((file) => {
        const kind: GuestBatchItem["kind"] = file.type.startsWith("video/")
          ? "video"
          : "image";
        return {
          id: ++batchSeq,
          file,
          url: kind === "image" ? URL.createObjectURL(file) : "",
          kind,
          status: "queued",
          progress: 0,
          edited: false,
        };
      });
      batch.value = items;
      for (let i = 0; i < items.length; i++) {
        const item = batch.value[i];
        item.status = "uploading";
        batchCounter.value = items.length > 1 ? ` ${i + 1}/${items.length}` : "";
        const success = await uploadFileWithProgress(item.file, {
          quiet: true,
          onProgress: (p) => {
            item.progress = p;
          },
        });
        item.status = success ? "done" : "error";
        item.progress = success ? 100 : 0;
      }
      batchCounter.value = "";
      // The sheet itself shows the result (title + per-item state); a toast would cover it.
    };

    const editBatchItem = (id: number) => {
      const item = batch.value.find((i) => i.id === id);
      if (!item || item.kind !== "image" || isUploading.value) return;
      editingBatchId = id;
      selectedFile.value = item.file;
      editorOpen.value = true;
    };

    const closeEditor = () => {
      editorOpen.value = false;
      selectedFile.value = null;
      editingBatchId = null;
    };

    const updateUploadProgress = (ev: ProgressEvent) => {
      if (!ev.total) return;
      uploadProgress.value = Math.min(
        100,
        Math.round((ev.loaded * 100) / ev.total)
      );
    };

    const uploadFileWithProgress = async (
      file: File,
      opts: { quiet?: boolean; onProgress?: (p: number) => void } = {}
    ): Promise<boolean> => {
      isUploading.value = true;
      uploadProgress.value = 0;
      let success = false;

      try {
        await store.dispatch("event/uploadFile", {
          file,
          isAuth: Auth.isLogged(),
          device_id: getOrCreateDeviceId(),
          onUploadProgress: (ev: ProgressEvent) => {
            updateUploadProgress(ev);
            opts.onProgress?.(uploadProgress.value);
          },
        });

        uploadProgress.value = 100;
        success = true;
        if (!opts.quiet) {
          notify({
            text: "הקובץ עלה בהצלחה",
            type: "success",
            duration: 5000,
          });
        }
      } catch (e) {
        if (!opts.quiet) {
          notify({
            text: "נכשל לעלות את הקובץ",
            type: "error",
            duration: 5000,
          });
        }
      } finally {
        isUploading.value = false;
        setTimeout(() => {
          uploadProgress.value = 0;
        }, 300);
      }
      return success;
    };

    const onEditorConfirm = async (payload: { file: File }) => {
      const batchId = editingBatchId;
      closeEditor();
      const ok = await uploadFileWithProgress(payload.file, {
        quiet: batchId != null,
      });
      if (!ok && batchId != null) {
        notify({ text: "נכשל לעלות את הגרסה הערוכה", type: "error", duration: 5000 });
      }
      if (ok && batchId != null) {
        const item = batch.value.find((i) => i.id === batchId);
        if (item) {
          if (item.url) URL.revokeObjectURL(item.url);
          item.file = payload.file;
          item.url = URL.createObjectURL(payload.file);
          item.edited = true;
        }
      }
    };

    const agentReady = computed(
      () => !loading.value && canShow.value && Boolean(event.value)
    );

    const webmcpTools = computed((): WebMCPToolDefinition[] => {
      if (!agentReady.value || !event.value) return [];
      const ev = event.value;
      const tools: WebMCPToolDefinition[] = [
        {
          name: "get_event_upload_info",
          description:
            "Returns guest upload page details for the current SnapShare event (name, date, welcome text, album link).",
          inputSchema: { type: "object", properties: {} },
          annotations: {
            readOnlyHint: true,
            untrustedContentHint: true,
          },
          execute: async () => ({
            event_name: ev.name,
            event_path: ev.path,
            event_date: eventDate.value,
            welcome_text: welcomeText.value,
            album_link_enabled: showAlbumPageLink.value,
            album_path: showAlbumPageLink.value ? albumPagePath.value : null,
            video_upload_enabled: videoUploadEnabled.value,
            status: ev.status,
          }),
        },
        {
          name: "focus_upload_cta",
          description:
            "Focuses the guest upload button so the visitor can pick a photo or video. File pickers cannot be automated by agents.",
          inputSchema: { type: "object", properties: {} },
          annotations: { readOnlyHint: false },
          execute: async () => {
            await focusUploadCta();
            return {
              focused: true,
              message:
                "Ask the guest to choose a file from the system picker after focusing the button.",
            };
          },
        },
      ];

      if (showAlbumPageLink.value) {
        tools.push({
          name: "open_event_gallery",
          description: "Navigate to the live guest gallery for this event.",
          inputSchema: { type: "object", properties: {} },
          annotations: { readOnlyHint: false },
          execute: async () => {
            await router.push(albumPagePath.value);
            return { navigated_to: albumPagePath.value };
          },
        });
      }

      return tools;
    });

    useWebMCPTools(webmcpTools, agentReady);

    async function getEventDetails() {
      const eventPath = String(route.params.event_path || "");
      await store.dispatch("event/getEventBaseInfo", eventPath);
      loading.value = false;
      if (eventPath && canShow.value) {
        trackEvent(eventPath, "upload_page_view");
      }
    }

    void getEventDetails();

    return {
      loading,
      coverText,
      hasTopText,
      coverTextStyle,
      coverSrc,
      showCoverShell,
      isUploading,
      uploadProgress,
      videoUploadEnabled,
      acceptFileTypes,
      triggerFileUpload,
      handleFileChange,
      fileInput,
      uploadCta,
      fileInputId,
      editorOpen,
      selectedFile,
      editorEventInfo,
      editorDisabledTools,
      editorAvailable,
      batch,
      batchCounter,
      editBatchItem,
      clearBatch,
      closeEditor,
      onEditorConfirm,
      canShow,
      event,
      displayName,
      displayDate,
      showAlbumPageLink,
      showFindMeLink,
      welcomeText,
      albumPagePath,
      findMePath,
      eventDate,
    };
  },
});
</script>

<style lang="scss" scoped>
.upload-guest {
  position: absolute;
  z-index: 1000;
  inset: 0;
  height: 100dvh;
  width: 100vw;
  max-width: 500px;
  margin: auto;
  display: flex;
  justify-content: center;
  align-items: stretch;
  direction: rtl;
  font-family: var(--font, "Heebo", "Segoe UI", Tahoma, sans-serif);
  background: linear-gradient(165deg, #f6f1e8 0%, #ebe4d8 48%, #e2d8c8 100%);
  color: var(--ink, #161310);
  box-sizing: border-box;
  overflow: hidden;
}

.upload-guest--cover {
  background-color: var(--espresso, #12100e);
  color: #fff;
}

.upload-guest-cover {
  position: absolute;
  inset: 0;
  z-index: 1;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  pointer-events: none;
}

.upload-guest-scrim {
  position: relative;
  z-index: 2;
  width: 100%;
  height: 100%;
  overflow-y: auto;
  overscroll-behavior: contain;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-start;
  gap: 10px;
  padding: 28px 20px calc(36px + env(safe-area-inset-bottom, 0px));
  background: linear-gradient(
    180deg,
    transparent 20%,
    rgba(18, 16, 14, 0.72)
  );
  text-align: center;
  box-sizing: border-box;
}

.upload-guest-scrim--top {
  background: linear-gradient(
    180deg,
    rgba(18, 16, 14, 0.62) 0%,
    transparent 30%,
    transparent 45%,
    rgba(18, 16, 14, 0.72) 100%
  );
}

.upload-guest-top {
  width: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding-top: calc(8px + env(safe-area-inset-top, 0px));
}

.upload-guest-spacer {
  flex: 1 0 0;
}

.upload-guest-scrim--loading .upload-guest-title--skel {
  font-size: clamp(1.35rem, 5vw, 1.85rem);
  font-weight: 700;
  opacity: 0.9;
}

.upload-guest-title {
  margin: 0;
  color: #fff;
  font-size: clamp(1.75rem, 6vw, 2.4rem);
  font-weight: 900;
  letter-spacing: -0.03em;
  line-height: 1.15;
  text-shadow: 0 4px 16px rgba(18, 16, 14, 0.35);
}

.upload-guest-date {
  margin: 0;
  color: #fff;
  font-size: 1.05rem;
  font-weight: 500;
  opacity: 0.92;
}

.upload-guest-cta {
  position: relative;
  overflow: hidden;
  width: 100%;
  border: 0;
  border-radius: 999px;
  padding: 16px 22px;
  font-size: 1.15rem;
  font-weight: 800;
  font-family: inherit;
  background: linear-gradient(
    135deg,
    var(--rose, #dc5b66),
    var(--gold, #c9a36a)
  );
  color: #fff;
  cursor: pointer;
  box-shadow: 0 12px 28px rgba(18, 16, 14, 0.28);
  transition:
    transform 0.2s ease,
    box-shadow 0.2s ease,
    filter 0.2s ease;
}

.upload-guest-cta-progress {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 0;
  background: rgba(255, 255, 255, 0.28);
  transition: width 0.2s ease;
}

.upload-guest-cta-text {
  position: relative;
  z-index: 1;
}

.upload-guest-cta--uploading {
  filter: brightness(0.92);
}

.upload-guest-cta:disabled {
  opacity: 0.95;
  cursor: not-allowed;
}

.upload-guest-cta:hover:enabled {
  transform: translateY(-2px);
  box-shadow: 0 16px 32px rgba(18, 16, 14, 0.34);
}

.upload-guest-album {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  padding: 12px 18px;
  border-radius: 999px;
  border: 0;
  background: rgba(255, 255, 255, 0.16);
  color: #fff;
  text-decoration: none;
  font-size: 0.95rem;
  font-weight: 800;
  font-family: inherit;
  transition: background 0.2s ease;
}

.upload-guest-album:hover {
  background: rgba(255, 255, 255, 0.24);
}

.upload-guest-file {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

.upload-guest-state {
  width: 100%;
  min-height: 100%;
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  text-align: center;
  gap: 12px;
  padding: 32px 20px;
  box-sizing: border-box;
}

.upload-guest-brand {
  margin: 0;
  font-family: var(--brand, "Outfit", "Heebo", sans-serif);
  font-weight: 800;
  letter-spacing: 0.04em;
  font-size: 0.95rem;
  opacity: 0.7;
  color: var(--ink, #161310);
}

.upload-guest-brand--on-cover {
  color: #fff;
  opacity: 0.85;
}

.upload-guest-state h1 {
  margin: 0;
  font-family: "Frank Ruhl Libre", Heebo, serif;
  font-size: clamp(1.55rem, 4vw, 2.1rem);
  font-weight: 700;
  line-height: 1.25;
  max-width: 18ch;
  color: var(--ink, #161310);
}

.upload-guest-state-body {
  margin: 0;
  max-width: 32ch;
  font-size: 1rem;
  line-height: 1.55;
  color: var(--muted, #5e564e);
}

@media (min-width: 768px) {
  .upload-guest-cta {
    font-size: 1.25rem;
    padding: 18px 24px;
  }
}
</style>
