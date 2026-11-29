<template>
  <section class="face-search" aria-label="חיפוש לפי פנים">
    <div class="face-search__actions">
      <button
        type="button"
        class="face-find-btn"
        :disabled="!canSelfie"
        @click="openSheet"
      >
        מצא אותי
      </button>
    </div>

    <div v-if="showLocked" class="face-locked">
      <strong>אנשים באלבום</strong>
      <p>חיפוש לפי סלפי ופרופילים זמינים בפרימיום.</p>
    </div>

    <div v-else-if="status === 'indexing'" class="face-status">
      <span class="face-pill">מזהים פנים…</span>
      <p>עוד רגע — מזהים אנשים באלבום.</p>
    </div>

    <div v-else-if="status === 'failed'" class="face-status">
      <span class="face-pill face-pill--warn">שגיאה</span>
      <p>לא הצלחנו לזהות פנים כרגע.</p>
    </div>

    <div v-else-if="enabled && people.length" class="face-strip-wrap">
      <div class="face-strip-label">
        <span>אנשים</span>
        <span class="face-pill">{{ people.length }}</span>
      </div>
      <div class="face-strip" role="list">
        <button
          v-for="person in people"
          :key="person.id"
          type="button"
          class="face-chip"
          :class="{ 'is-active': modelValue === person.id }"
          role="listitem"
          :aria-pressed="modelValue === person.id"
          @click="togglePerson(person.id)"
        >
          <FaceAvatarCrop
            class="face-chip__avatar"
            :src="person.avatar || null"
            :box="person.avatar_box || null"
          />
          <span class="face-chip__name">{{ person.name }}</span>
        </button>
      </div>
    </div>

    <div v-if="modelValue" class="face-filter-bar">
      <span>תמונות של {{ activePersonName }}</span>
      <button type="button" @click="$emit('update:modelValue', null)">
        הצג הכל
      </button>
    </div>

    <Teleport to="body">
      <div
        v-if="sheetOpen"
        class="face-sheet-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="face-sheet-title"
        @click.self="closeSheet"
      >
        <div class="face-sheet">
          <template v-if="sheetMode === 'capture'">
            <h2 id="face-sheet-title">מצא אותי באלבום</h2>
            <p class="face-sheet__hint">
              מעלים סלפי — נזהה את <strong>הפרופיל</strong> שלכם באלבום, ואז נציג
              את התמונות שלכם.
            </p>
            <input
              ref="fileInput"
              type="file"
              accept="image/*"
              capture="user"
              class="sr-only"
              @change="onFile"
            />
            <div class="face-sheet__actions">
              <button type="button" class="face-btn face-btn--primary" @click="pickFile">
                העלאת סלפי
              </button>
              <button type="button" class="face-btn" @click="closeSheet">ביטול</button>
            </div>
            <p class="face-sheet__privacy">
              הווקטור של הפנים נשמר רק לאירוע זה ונמחק עם האלבום. לא נשמרת תמונת
              הסלפי.
            </p>
          </template>

          <template v-else-if="sheetMode === 'loading'">
            <h2 id="face-sheet-title">מזהים…</h2>
            <p class="face-sheet__hint">
              מחפשים התאמה מול פרופילי האנשים (לא מול כל תמונה).
            </p>
          </template>

          <template v-else-if="sheetMode === 'match' && matchPerson">
            <h2 id="face-sheet-title">מצאנו אותך</h2>
            <div class="face-match-card">
              <FaceAvatarCrop
                class="face-match-card__avatar"
                :src="matchPerson.avatar || null"
                :box="matchPerson.avatar_box || null"
              />
              <div>
                <strong>{{ matchPerson.name }}</strong>
                <span
                  >{{ countLabel(matchPerson.photo_count) }}
                  <template v-if="matchSimilarity"
                    >· דמיון {{ matchSimilarity }}%</template
                  ></span
                >
              </div>
            </div>
            <div class="face-sheet__actions">
              <button type="button" class="face-btn face-btn--primary" @click="applyMatch">
                הצגת התמונות שלי
              </button>
              <button type="button" class="face-btn" @click="closeSheet">סגירה</button>
            </div>
          </template>

          <template v-else>
            <h2 id="face-sheet-title">לא מצאנו התאמה</h2>
            <p class="face-sheet__hint">
              נסו סלפי ברור יותר מלפנים, או בחרו מרשימת האנשים.
            </p>
            <div class="face-sheet__actions">
              <button type="button" class="face-btn face-btn--primary" @click="sheetMode = 'capture'">
                נסו שוב
              </button>
              <button type="button" class="face-btn" @click="closeSheet">סגירה</button>
            </div>
          </template>
        </div>
      </div>
    </Teleport>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import axios from "axios";
import FaceAvatarCrop from "@/components/event/FaceAvatarCrop.vue";
import { photoCountLabel, type FaceBox } from "@/helpers/facePeople";

export type FacePerson = {
  id: number;
  name: string;
  avatar?: string | null;
  avatar_box?: FaceBox | null;
  quality_score?: number | null;
  photo_count?: number;
};

export default defineComponent({
  name: "GuestPeopleFaceSearch",
  components: { FaceAvatarCrop },
  props: {
    eventPath: { type: String, required: true },
    modelValue: { type: Number as PropType<number | null>, default: null },
    faceRecognition: {
      type: Object as PropType<{ enabled?: boolean; status?: string } | null>,
      default: null,
    },
  },
  emits: ["update:modelValue", "person-assets"],
  data() {
    return {
      people: [] as FacePerson[],
      sheetOpen: false,
      sheetMode: "capture" as "capture" | "loading" | "match" | "nomatch",
      matchPerson: null as FacePerson | null,
      matchSimilarity: null as number | null,
      localStatus: null as string | null,
    };
  },
  computed: {
    enabled(): boolean {
      return Boolean(this.faceRecognition?.enabled);
    },
    status(): string {
      return this.localStatus || this.faceRecognition?.status || "disabled";
    },
    showLocked(): boolean {
      return !this.enabled;
    },
    canSelfie(): boolean {
      return this.enabled && this.status === "ready";
    },
    activePersonName(): string {
      return this.people.find((p) => p.id === this.modelValue)?.name || "";
    },
  },
  watch: {
    eventPath: {
      immediate: true,
      handler() {
        this.loadPeople();
      },
    },
    faceRecognition: {
      deep: true,
      handler() {
        this.loadPeople();
      },
    },
    canSelfie(ready: boolean) {
      if (ready && this.$route?.query?.findme === "1") {
        this.$nextTick(() => this.openSheet());
      }
    },
  },
  mounted() {
    if (this.canSelfie && this.$route?.query?.findme === "1") {
      this.openSheet();
    }
  },
  methods: {
    countLabel(n: number | undefined): string {
      return photoCountLabel(n);
    },
    async loadPeople() {
      if (!this.eventPath || this.eventPath === "preview" || !this.enabled) {
        this.people = [];
        return;
      }
      if (this.status !== "ready") {
        this.people = [];
        return;
      }
      try {
        const res = await axios.get(`events/${this.eventPath}/people`);
        const data = res.data?.data ?? {};
        this.people = Array.isArray(data.people) ? data.people : [];
        if (data.face_recognition?.status) {
          this.localStatus = data.face_recognition.status;
        }
      } catch {
        this.people = [];
      }
    },
    togglePerson(id: number) {
      this.$emit("update:modelValue", this.modelValue === id ? null : id);
    },
    openSheet() {
      if (!this.canSelfie) return;
      this.sheetMode = "capture";
      this.matchPerson = null;
      this.matchSimilarity = null;
      this.sheetOpen = true;
    },
    closeSheet() {
      this.sheetOpen = false;
    },
    pickFile() {
      (this.$refs.fileInput as HTMLInputElement | undefined)?.click();
    },
    async onFile(ev: Event) {
      const input = ev.target as HTMLInputElement;
      const file = input.files?.[0];
      input.value = "";
      if (!file) return;

      this.sheetMode = "loading";
      const body = new FormData();
      body.append("selfie", file);

      try {
        const res = await axios.post(
          `events/${this.eventPath}/people/search-selfie`,
          body,
          { headers: { "Content-Type": "multipart/form-data" } }
        );
        const data = res.data?.data ?? {};
        if (!data.person) {
          this.sheetMode = "nomatch";
          return;
        }
        this.matchPerson = data.person;
        this.matchSimilarity =
          typeof data.similarity === "number"
            ? Math.round(data.similarity * 10) / 10
            : null;
        this.$emit("person-assets", {
          personId: data.person.id,
          assets: data.assets || [],
        });
        this.sheetMode = "match";
      } catch {
        this.sheetMode = "nomatch";
      }
    },
    applyMatch() {
      if (this.matchPerson) {
        this.$emit("update:modelValue", this.matchPerson.id);
      }
      this.closeSheet();
    },
  },
});
</script>

<style scoped lang="scss">
.face-search {
  width: min(1100px, 100%);
  margin: 0 auto 12px;
}
.face-search__actions {
  display: flex;
  justify-content: flex-end;
  margin-bottom: 8px;
}
.face-find-btn {
  appearance: none;
  border: 0;
  background: #2f6fed;
  color: #fff;
  font-family: inherit;
  font-weight: 800;
  font-size: 0.9rem;
  border-radius: 999px;
  padding: 8px 16px;
  cursor: pointer;
}
.face-find-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.face-locked,
.face-status {
  padding: 12px 14px;
  border-radius: 14px;
  background: rgba(47, 111, 237, 0.08);
  margin-bottom: 8px;
}
.face-locked p,
.face-status p {
  margin: 6px 0 0;
  color: #5a6572;
  font-size: 0.88rem;
  line-height: 1.4;
}
.face-strip-label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  font-size: 0.8rem;
  font-weight: 700;
  color: #5a6572;
  margin-bottom: 8px;
}
.face-pill {
  display: inline-flex;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 0.72rem;
  font-weight: 700;
  background: rgba(47, 111, 237, 0.12);
  color: #2f6fed;
}
.face-pill--warn {
  background: rgba(196, 60, 60, 0.12);
  color: #c43c3c;
}
.face-strip {
  display: flex;
  gap: 12px;
  overflow-x: auto;
  padding-bottom: 8px;
  scrollbar-width: none;
}
.face-strip::-webkit-scrollbar {
  display: none;
}
.face-chip {
  flex: 0 0 auto;
  width: 72px;
  padding: 0;
  border: 0;
  background: none;
  cursor: pointer;
  font-family: inherit;
  text-align: center;
}
.face-chip__avatar {
  width: 56px;
  height: 56px;
  margin: 0 auto 6px;
  box-shadow: 0 0 0 2px #fff, 0 2px 8px rgba(26, 22, 18, 0.14);
  transition: box-shadow 0.15s ease, transform 0.15s ease;
}
.face-chip:hover .face-chip__avatar {
  transform: scale(1.04);
}
.face-chip.is-active .face-chip__avatar {
  box-shadow: 0 0 0 2px #fff, 0 0 0 4px #2f6fed,
    0 4px 12px rgba(47, 111, 237, 0.25);
}
.face-chip__name {
  display: block;
  font-size: 0.72rem;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.face-filter-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 10px 12px;
  border-radius: 12px;
  background: rgba(47, 111, 237, 0.12);
  font-size: 0.85rem;
  font-weight: 600;
  margin-bottom: 8px;
}
.face-filter-bar button {
  border: 0;
  background: none;
  color: #2f6fed;
  font-weight: 800;
  font-family: inherit;
  cursor: pointer;
}
.face-sheet-backdrop {
  position: fixed;
  inset: 0;
  z-index: 80;
  background: rgba(10, 14, 20, 0.45);
  display: flex;
  align-items: flex-end;
  justify-content: center;
}
.face-sheet {
  width: min(480px, 100%);
  background: #f7fafc;
  border-radius: 20px 20px 0 0;
  padding: 18px 16px 28px;
  direction: rtl;
  color: #12161c;
}
.face-sheet h2 {
  margin: 0 0 6px;
  font-size: 1.15rem;
}
.face-sheet__hint {
  margin: 0 0 14px;
  color: #5a6572;
  font-size: 0.88rem;
  line-height: 1.45;
}
.face-sheet__actions {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.face-sheet__privacy {
  margin: 12px 0 0;
  font-size: 0.75rem;
  color: #8a94a0;
  line-height: 1.4;
}
.face-btn {
  appearance: none;
  border: 0;
  border-radius: 12px;
  padding: 12px 14px;
  font-family: inherit;
  font-weight: 700;
  font-size: 0.95rem;
  background: rgba(18, 22, 28, 0.06);
  cursor: pointer;
}
.face-btn--primary {
  background: #2f6fed;
  color: #fff;
}
.face-match-card {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px;
  border-radius: 14px;
  background: rgba(47, 111, 237, 0.12);
  margin-bottom: 14px;
}
.face-match-card__avatar {
  width: 56px;
  flex: 0 0 auto;
}
.face-match-card strong {
  display: block;
}
.face-match-card div > span {
  font-size: 0.8rem;
  color: #5a6572;
}
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  border: 0;
}
</style>
