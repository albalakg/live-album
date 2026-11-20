<template>
  <div
    class="upload-guest"
    :class="{ 'upload-guest--cover': !loading && canShow && event }"
    :style="coverStyle"
  >
    <MediaEditorModal
      :open="editorOpen"
      :file="selectedFile"
      @cancel="closeEditor"
      @confirm="onEditorConfirm"
    />

    <div v-if="loading" class="upload-guest-state">
      <p class="upload-guest-brand">SnapShare</p>
      <h1>רק רגע, מסיים לטעון…</h1>
    </div>

    <template v-else-if="canShow && event">
      <div class="upload-guest-scrim">
        <h1 v-if="displayName" class="upload-guest-title">{{ event.name }}</h1>
        <p v-if="displayDate" class="upload-guest-date">{{ eventDate }}</p>

        <button
          class="upload-guest-cta"
          :class="{ 'upload-guest-cta--uploading': isUploading }"
          type="button"
          :disabled="isUploading"
          @click="triggerFileUpload"
        >
          <span
            class="upload-guest-cta-progress"
            :style="{ width: `${uploadProgress}%` }"
            aria-hidden="true"
          ></span>
          <span class="upload-guest-cta-text" v-if="isUploading">
            מעלה... {{ uploadProgress }}%
          </span>
          <span class="upload-guest-cta-text" v-else>{{ welcomeText }}</span>
        </button>

        <router-link
          v-if="showAlbumPageLink"
          class="upload-guest-album"
          :to="albumPagePath"
        >
          צפו באלבום
        </router-link>

        <input
          type="file"
          ref="fileInput"
          :accept="acceptFileTypes"
          @change="handleFileChange"
          style="display: none"
        />
      </div>
    </template>

    <div v-else class="upload-guest-state">
      <p class="upload-guest-brand">SnapShare</p>
      <h1>מצטערים, אך האירוע אינו פעיל כרגע</h1>
      <p class="upload-guest-state-body">בדקו עם המארחים או נסו שוב מאוחר יותר.</p>
    </div>
  </div>
</template>

<script lang="ts">
import { IUserInfo, IEvent } from "@/helpers/interfaces";
import { defineComponent, ref, computed } from "vue";
import { useStore } from "vuex";
import { StatusEnum } from "@/helpers/enums";
import Auth from "@/helpers/Auth";
import MediaEditorModal from "@/components/event/MediaEditorModal.vue";
import { notify } from "@/helpers/notify";
import { validateUploadFile } from "@/helpers/uploadValidation";
import { getOrCreateDeviceId, trackEvent } from "@/helpers/deviceAnalytics";

export default defineComponent({
  name: "EventUploadsView",

  components: {
    MediaEditorModal,
  },

  setup() {
    const store = useStore();
    const fileInput = ref<HTMLInputElement | null>(null);

    const isUploading = ref(false);
    const uploadProgress = ref(0);

    const videoUploadEnabled = computed(() => {
      const event = store.getters["event/getEvent"] as IEvent | null;
      return event?.config?.video_upload_enabled ?? true;
    });

    const acceptFileTypes = computed(() =>
      videoUploadEnabled.value ? "image/*,video/*" : "image/*",
    );

    const triggerFileUpload = () => {
      if (fileInput.value) {
        fileInput.value.click();
      }
    };

    const editorOpen = ref(false);
    const selectedFile = ref<File | null>(null);

    const handleFileChange = async (event: Event) => {
      const target = event.target as HTMLInputElement;
      const file = target.files?.[0];
      if (!file) return;

      // reset input כדי שאפשר יהיה לבחור שוב אותו קובץ
      target.value = "";

      const validation = validateUploadFile(file, {
        videoUploadEnabled: videoUploadEnabled.value,
      });
      if (!validation.valid) {
        notify({
          text: validation.error,
          type: "error",
          duration: 5000,
        });
        return;
      }

      // אם וידאו - מעלה רגיל (בלי עורך)
      if (file.type.startsWith("video/")) {
        await uploadOriginalOnly(file);
        return;
      }

      // אם תמונה - פותח עורך
      selectedFile.value = file;
      editorOpen.value = true;
    };

    const closeEditor = () => {
      editorOpen.value = false;
      selectedFile.value = null;
    };

    const updateUploadProgress = (event: ProgressEvent) => {
      if (!event.total) return;

      uploadProgress.value = Math.min(
        100,
        Math.round((event.loaded * 100) / event.total),
      );
    };

    const uploadFileWithProgress = async (file: File) => {
      isUploading.value = true;
      uploadProgress.value = 0;

      try {
        await store.dispatch("event/uploadFile", {
          file,
          isAuth: Auth.isLogged(),
          device_id: getOrCreateDeviceId(),
          onUploadProgress: updateUploadProgress,
        });

        uploadProgress.value = 100;
        notify({
          text: "הקובץ עלה בהצלחה",
          type: "success",
          duration: 5000,
        });
      } catch (e) {
        notify({
          text: "נכשל לעלות את הקובץ",
          type: "error",
          duration: 5000,
        });
      } finally {
        isUploading.value = false;
        setTimeout(() => {
          uploadProgress.value = 0;
        }, 300);
      }
    };

    const uploadOriginalOnly = uploadFileWithProgress;

    // תמונה ערוכה: מעלה קובץ אחד (התמונה הסופית מהעורך)
    const onEditorConfirm = async (payload: { file: File }) => {
      closeEditor();
      await uploadFileWithProgress(payload.file);
    };

    return {
      isUploading,
      uploadProgress,
      videoUploadEnabled,
      acceptFileTypes,
      triggerFileUpload,
      handleFileChange,
      fileInput,
      editorOpen,
      selectedFile,
      closeEditor,
      onEditorConfirm,
    };
  },

  data() {
    return {
      loading: true as boolean,
    };
  },

  computed: {
    canShow(): boolean {
      if (this.loading) {
        return false;
      }

      if (this.event?.status === StatusEnum.IN_PROGRESS) {
        return true;
      }

      if (
        this.event?.status !== StatusEnum.IN_PROGRESS &&
        this.event?.user_id === this.user?.id
      ) {
        return true;
      }

      return false;
    },

    eventImage(): string {
      if (this.loading) {
        return "";
      }

      return this.canShow && this.displayImage
        ? this.$store.getters["event/getEventImage"]
        : "/assets/upload-default-image.png";
    },

    coverStyle(): Record<string, string> {
      if (this.loading || !(this.canShow && this.event)) {
        return {};
      }
      return {
        backgroundImage: `url('${this.eventImage}')`,
      };
    },

    event(): IEvent | null {
      return this.$store.getters["event/getEvent"];
    },

    displayName(): boolean {
      return this.event?.config.preview_site_display_name ?? false;
    },

    displayImage(): boolean {
      return this.event?.config.preview_site_display_image ?? false;
    },

    displayDate(): boolean {
      return this.event?.config.preview_site_display_date ?? false;
    },

    showAlbumPageLink(): boolean {
      return this.event?.config?.preview_link_to_album_page_from_upload_page ?? false;
    },

    welcomeText(): string {
      return this.event?.config?.welcome_text || "תעלו ותשתפו";
    },

    albumPagePath(): string {
      const eventPath = this.event?.path ?? this.$route.params.event_path;
      return `/event/open-gallery/${eventPath}`;
    },

    user(): IUserInfo | null {
      return this.$store.getters["user/getUser"];
    },

    eventDate(): string {
      return this.$store.getters["event/getEventDate"].replaceAll("/", ".");
    },
  },

  created() {
    this.getEventDetails();
  },

  methods: {
    async getEventDetails() {
      const eventPath = String(this.$route.params.event_path || "");
      await this.$store.dispatch("event/getEventBaseInfo", eventPath);
      this.loading = false;
      if (eventPath && this.canShow) {
        trackEvent(eventPath, "upload_page_view");
      }
    },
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
}

.upload-guest--cover {
  background-color: var(--espresso, #12100e);
  background-repeat: no-repeat;
  background-position: center center;
  background-size: cover;
  color: #fff;
}

.upload-guest-scrim {
  position: relative;
  z-index: 2;
  width: 100%;
  min-height: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-end;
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

.upload-guest-title {
  margin: 0;
  font-size: clamp(1.75rem, 6vw, 2.4rem);
  font-weight: 900;
  letter-spacing: -0.03em;
  line-height: 1.15;
  text-shadow: 0 4px 16px rgba(18, 16, 14, 0.35);
}

.upload-guest-date {
  margin: 0;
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

.upload-guest-hint {
  margin: 2px 0 0;
  font-size: 0.82rem;
  font-weight: 600;
  opacity: 0.85;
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
  .upload-guest--cover {
    background-size: cover;
  }

  .upload-guest-cta {
    font-size: 1.25rem;
    padding: 18px 24px;
  }
}
</style>
