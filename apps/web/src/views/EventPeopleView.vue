<template>
  <div class="event-people">
    <header class="page-head">
      <p class="kicker">ניהול מדיה</p>
      <h1>אנשים באלבום</h1>
      <p class="lede">
        שינוי שם, מיזוג כפילויות והסתרה מאורחים. הסלפי של האורח מזהה אדם ואז טוען
        תמונות מהמסד.
      </p>
    </header>

    <div v-if="!isPremium" class="locked-panel">
      <h3>זמין בפרימיום</h3>
      <p>
        שדרוג מאפשר זיהוי אנשים באלבום, חיפוש סלפי לאורחים, וניהול שמות / מיזוג /
        הסתרה.
      </p>
      <router-link class="btn-primary" to="/event/plan">שדרוג לחבילה</router-link>
    </div>

    <template v-else>
      <div class="status-row">
        <span class="badge" :class="statusBadgeClass">{{ statusLabel }}</span>
        <span class="meta">{{ people.length }} פרופילים</span>
        <button
          v-if="status === 'failed'"
          type="button"
          class="btn-ghost"
          :disabled="busy"
          @click="recluster"
        >
          ניסיון זיהוי מחדש
        </button>
      </div>

      <p v-if="status === 'indexing'" class="hint">
        מזהים פנים בתמונות… אפשר לחזור עוד רגע.
      </p>

      <div v-if="loading" class="hint">טוען…</div>

      <div v-else class="people-grid">
        <button
          v-for="person in sortedPeople"
          :key="person.id"
          type="button"
          class="person-card"
          :class="{
            'is-selected': selectedId === person.id,
            'is-unclear': isUnclear(person),
            'is-hidden': person.is_hidden,
          }"
          @click="selectPerson(person.id)"
        >
          <span class="person-card__avatar">
            <FaceAvatarCrop
              :src="person.avatar || null"
              :box="person.avatar_box || null"
              :alt="person.name"
            />
            <span
              v-if="person.quality_score"
              class="score-dot"
              :class="'score-dot--' + tierOf(person)"
              :title="clarityText(person)"
              >{{ person.quality_score }}</span
            >
          </span>
          <strong>{{ person.name }}</strong>
          <div class="meta">{{ countLabel(person.photo_count) }}</div>
          <div
            v-if="person.quality_score"
            class="clarity"
            :class="'clarity--' + tierOf(person)"
          >
            <span class="clarity__bar" aria-hidden="true">
              <span :style="{ width: person.quality_score * 10 + '%' }" />
            </span>
            <span class="clarity__label">{{ clarityName(person) }}</span>
          </div>
          <span v-if="person.is_hidden" class="badge badge-warn">מוסתר מאורחים</span>
          <span v-else-if="isUnclear(person)" class="badge badge-muted"
            >לא מוצג לאורחים</span
          >
        </button>
      </div>

      <p v-if="!loading && unclearCount" class="hint hint-small">
        פנים עם ציון חדות נמוך (בדרך כלל אנשים מטושטשים ברקע) לא מוצגות לאורחים.
        אפשר למזג אותן לאדם הנכון או להסתיר.
      </p>

      <section v-if="selected" class="detail">
        <div class="detail-head">
          <div class="detail-id">
            <FaceAvatarCrop
              class="detail-avatar"
              :src="selected.avatar || null"
              :box="selected.avatar_box || null"
              :alt="selected.name"
            />
            <div>
              <h3>{{ selected.name }}</h3>
              <p class="meta">
                {{ countLabel(selected.photo_count) }}
                <template v-if="selected.quality_score">
                  · חדות {{ selected.quality_score }}/10</template
                >
                <template v-if="selected.is_hidden"> · מוסתר מאורחים</template>
              </p>
            </div>
          </div>
          <div class="detail-actions">
            <button type="button" class="btn-ghost" :disabled="busy" @click="toggleHide">
              {{ selected.is_hidden ? "הצג לאורחים" : "הסתר מאורחים" }}
            </button>
            <button type="button" class="btn-ghost" @click="mergeOpen = !mergeOpen">
              מיזוג…
            </button>
          </div>
        </div>

        <div class="rename-row">
          <input v-model="renameValue" type="text" aria-label="שם" maxlength="120" />
          <button type="button" class="btn-primary" :disabled="busy" @click="saveName">
            שמירה
          </button>
        </div>

        <div v-if="mergeOpen" class="merge-box">
          <strong>מיזוג «{{ selected.name }}» לתוך</strong>
          <select v-model="mergeTargetId">
            <option
              v-for="p in otherPeople"
              :key="p.id"
              :value="p.id"
            >
              {{ p.name }}
            </option>
          </select>
          <button
            type="button"
            class="btn-danger"
            :disabled="busy || !mergeTargetId"
            @click="doMerge"
          >
            מיזוג ומחיקת הכפילות
          </button>
        </div>

        <div class="detail-photos">
          <img
            v-for="asset in selectedAssets"
            :key="asset.id"
            :src="asset.fullPath"
            :alt="'תמונה ' + asset.id"
          />
          <p v-if="!selectedAssets.length" class="hint">אין תמונות משויכות.</p>
        </div>
      </section>
    </template>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import axios from "axios";
import { SubscriptionTypesEnum } from "@/helpers/enums";
import { notify } from "@/helpers/notify";
import FaceAvatarCrop from "@/components/event/FaceAvatarCrop.vue";
import {
  clarityLabel,
  clarityTier,
  photoCountLabel,
  type FaceBox,
  type FaceClarityTier,
} from "@/helpers/facePeople";

type Person = {
  id: number;
  name: string;
  display_name?: string | null;
  avatar?: string | null;
  avatar_box?: FaceBox | null;
  quality_score?: number | null;
  is_clear?: boolean;
  photo_count: number;
  is_hidden?: boolean;
};

export default defineComponent({
  name: "EventPeopleView",
  components: { FaceAvatarCrop },
  data() {
    return {
      loading: true,
      busy: false,
      people: [] as Person[],
      status: "disabled" as string,
      enabled: false,
      selectedId: null as number | null,
      selectedAssets: [] as Array<{ id: number; fullPath: string }>,
      renameValue: "",
      mergeOpen: false,
      mergeTargetId: null as number | null,
    };
  },
  computed: {
    eventId(): number | null {
      return this.$store.getters["event/getEvent"]?.id ?? null;
    },
    isPremium(): boolean {
      const eventPlan =
        this.$store.getters["event/getEvent"]?.subscription_name;
      if (eventPlan === SubscriptionTypesEnum.PREMIUM) return true;
      if (eventPlan) return false;
      return (
        this.$store.getters["user/getSubscriptionName"] ===
        SubscriptionTypesEnum.PREMIUM
      );
    },
    sortedPeople(): Person[] {
      // Clear faces first, then by photo count, then by clarity.
      return [...this.people].sort((a, b) => {
        const ua = this.isUnclear(a) ? 1 : 0;
        const ub = this.isUnclear(b) ? 1 : 0;
        if (ua !== ub) return ua - ub;
        if (b.photo_count !== a.photo_count) return b.photo_count - a.photo_count;
        return (b.quality_score || 0) - (a.quality_score || 0);
      });
    },
    unclearCount(): number {
      return this.people.filter((p) => this.isUnclear(p)).length;
    },
    selected(): Person | null {
      return this.people.find((p) => p.id === this.selectedId) || null;
    },
    otherPeople(): Person[] {
      return this.people.filter((p) => p.id !== this.selectedId);
    },
    statusLabel(): string {
      if (this.status === "indexing") return "מזהים פנים…";
      if (this.status === "failed") return "נכשל";
      if (this.status === "ready") return "מוכן";
      return this.status;
    },
    statusBadgeClass(): string {
      if (this.status === "ready") return "badge-ok";
      if (this.status === "failed") return "badge-warn";
      return "";
    },
  },
  watch: {
    selectedId(id: number | null) {
      if (id) this.loadPersonAssets(id);
      else this.selectedAssets = [];
    },
  },
  async created() {
    if (!this.isPremium) {
      this.loading = false;
      return;
    }
    await this.loadPeople();
  },
  methods: {
    countLabel(n: number): string {
      return photoCountLabel(n);
    },
    tierOf(person: Person): FaceClarityTier {
      return clarityTier(person.quality_score);
    },
    clarityText(person: Person): string {
      return `${clarityLabel(person.quality_score)} · ${person.quality_score}/10`;
    },
    clarityName(person: Person): string {
      return clarityLabel(person.quality_score);
    },
    isUnclear(person: Person): boolean {
      return person.is_clear === false;
    },
    async loadPeople() {
      if (!this.eventId) {
        this.loading = false;
        return;
      }
      this.loading = true;
      try {
        const res = await axios.get(`events/${this.eventId}/people`);
        const data = res.data?.data ?? {};
        this.people = Array.isArray(data.people) ? data.people : [];
        this.enabled = Boolean(data.face_recognition?.enabled);
        this.status = data.face_recognition?.status || "disabled";
      } catch {
        notify({ type: "error", text: "טעינת אנשים נכשלה" });
      } finally {
        this.loading = false;
      }
    },
    selectPerson(id: number) {
      this.selectedId = id;
      const person = this.people.find((p) => p.id === id);
      this.renameValue = person?.display_name || person?.name || "";
      this.mergeOpen = false;
      this.mergeTargetId = this.otherPeople[0]?.id ?? null;
    },
    async loadPersonAssets(id: number) {
      if (!this.eventId) return;
      try {
        const res = await axios.get(
          `events/${this.eventId}/people/${id}/assets`
        );
        const list = res.data?.data;
        this.selectedAssets = Array.isArray(list) ? list : [];
      } catch {
        this.selectedAssets = [];
      }
    },
    async saveName() {
      if (!this.eventId || !this.selectedId) return;
      this.busy = true;
      try {
        await axios.patch(
          `events/${this.eventId}/people/${this.selectedId}`,
          { display_name: this.renameValue }
        );
        await this.loadPeople();
        notify({ type: "success", text: "השם עודכן" });
      } catch {
        notify({ type: "error", text: "שמירת השם נכשלה" });
      } finally {
        this.busy = false;
      }
    },
    async toggleHide() {
      if (!this.eventId || !this.selected) return;
      this.busy = true;
      try {
        await axios.patch(
          `events/${this.eventId}/people/${this.selected.id}`,
          { is_hidden: !this.selected.is_hidden }
        );
        await this.loadPeople();
      } catch {
        notify({ type: "error", text: "עדכון ההסתרה נכשל" });
      } finally {
        this.busy = false;
      }
    },
    async doMerge() {
      if (!this.eventId || !this.selectedId || !this.mergeTargetId) return;
      this.busy = true;
      try {
        await axios.post(`events/${this.eventId}/people/merge`, {
          source_id: this.selectedId,
          target_id: this.mergeTargetId,
        });
        const target = this.mergeTargetId;
        this.selectedId = target;
        this.mergeOpen = false;
        await this.loadPeople();
        this.selectPerson(target);
        notify({ type: "success", text: "האנשים מוזגו" });
      } catch {
        notify({ type: "error", text: "מיזוג נכשל" });
      } finally {
        this.busy = false;
      }
    },
    async recluster() {
      if (!this.eventId) return;
      this.busy = true;
      try {
        await axios.post(`events/${this.eventId}/people/recluster`);
        this.status = "indexing";
        notify({ type: "success", text: "התחלנו זיהוי מחדש" });
      } catch {
        notify({ type: "error", text: "לא ניתן להפעיל זיהוי מחדש" });
      } finally {
        this.busy = false;
      }
    },
  },
});
</script>

<style scoped lang="scss">
.event-people {
  max-width: 960px;
  padding: 8px 4px 48px;
  direction: rtl;
}
.page-head .kicker {
  margin: 0 0 4px;
  color: #8a8075;
  font-size: 0.8rem;
  font-weight: 700;
}
.page-head h1 {
  margin: 0 0 6px;
  font-size: 1.55rem;
}
.lede,
.hint {
  color: #5c534a;
  line-height: 1.5;
}
.lede {
  margin: 0 0 16px;
  max-width: 52ch;
}
.status-row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin-bottom: 16px;
}
.badge {
  display: inline-flex;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 0.72rem;
  font-weight: 700;
  background: rgba(47, 111, 237, 0.12);
  color: #2f6fed;
}
.badge-ok {
  background: rgba(31, 138, 76, 0.12);
  color: #1f8a4c;
}
.badge-warn {
  background: rgba(196, 60, 60, 0.12);
  color: #c43c3c;
}
.meta {
  font-size: 0.85rem;
  color: #5c534a;
}
.people-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 14px;
}
.person-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  text-align: center;
  padding: 18px 12px 14px;
  border-radius: 18px;
  border: 1px solid rgba(26, 22, 18, 0.1);
  background: #fff;
  color: #1a1612;
  cursor: pointer;
  font-family: inherit;
  transition: transform 0.15s ease, box-shadow 0.15s ease,
    border-color 0.15s ease;
}
.person-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 24px rgba(26, 22, 18, 0.08);
}
.person-card.is-selected {
  border-color: #2f6fed;
  box-shadow: 0 0 0 3px rgba(47, 111, 237, 0.15);
}
.person-card.is-unclear {
  border-style: dashed;
  background: #faf8f5;
}
.person-card.is-unclear .person-card__avatar,
.person-card.is-hidden .person-card__avatar {
  opacity: 0.7;
}
.person-card__avatar {
  position: relative;
  width: 88px;
  margin-bottom: 10px;
}
.person-card__avatar .face-avatar-crop {
  width: 88px;
  box-shadow: 0 0 0 3px #fff, 0 0 0 4px rgba(26, 22, 18, 0.1),
    0 6px 16px rgba(26, 22, 18, 0.12);
}
.score-dot {
  position: absolute;
  bottom: -2px;
  inset-inline-end: -4px;
  min-width: 26px;
  height: 26px;
  padding: 0 6px;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.78rem;
  font-weight: 800;
  border: 2px solid #fff;
}
.score-dot--high {
  background: #1f7a45;
  color: #fff;
}
.score-dot--mid {
  background: #f1e6c8;
  color: #5a4300;
}
.score-dot--low {
  background: #efe3e1;
  color: #8a2f25;
}
.person-card strong {
  display: block;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 0.98rem;
}
.clarity {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 6px;
  font-size: 0.72rem;
  font-weight: 700;
  color: #5c534a;
}
.clarity__bar {
  width: 44px;
  height: 5px;
  border-radius: 999px;
  background: rgba(26, 22, 18, 0.1);
  overflow: hidden;
}
.clarity__bar span {
  display: block;
  height: 100%;
  border-radius: inherit;
}
.clarity--high .clarity__bar span {
  background: #1f7a45;
}
.clarity--mid .clarity__bar span {
  background: #c99a1e;
}
.clarity--low .clarity__bar span {
  background: #c4523c;
}
.person-card .badge {
  margin-top: 8px;
}
.badge-muted {
  background: rgba(26, 22, 18, 0.07);
  color: #4a423a;
}
.hint-small {
  font-size: 0.82rem;
  margin: 10px 0 0;
}
.detail-id {
  display: flex;
  align-items: center;
  gap: 14px;
}
.detail-avatar {
  width: 64px;
  flex: 0 0 auto;
}
.detail {
  margin-top: 22px;
  padding-top: 18px;
  border-top: 1px solid rgba(26, 22, 18, 0.12);
}
.detail-head {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  justify-content: space-between;
  margin-bottom: 12px;
}
.detail-head h3 {
  margin: 0 0 4px;
}
.detail-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.rename-row {
  display: flex;
  gap: 8px;
  margin-bottom: 12px;
}
.rename-row input {
  flex: 1;
  padding: 10px 12px;
  border-radius: 10px;
  border: 1px solid rgba(26, 22, 18, 0.12);
  font: inherit;
}
.merge-box {
  margin-bottom: 14px;
  padding: 12px;
  border-radius: 12px;
  background: rgba(26, 22, 18, 0.04);
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.merge-box select {
  padding: 10px;
  border-radius: 10px;
  border: 1px solid rgba(26, 22, 18, 0.12);
  font: inherit;
}
.detail-photos {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
  gap: 8px;
}
.detail-photos img {
  width: 100%;
  aspect-ratio: 1;
  object-fit: cover;
  border-radius: 10px;
  background: #e4e9ef;
}
.locked-panel {
  padding: 28px 20px;
  border-radius: 16px;
  background: linear-gradient(
    160deg,
    rgba(47, 111, 237, 0.08),
    rgba(18, 22, 28, 0.03)
  );
  text-align: center;
}
.locked-panel h3 {
  margin: 0 0 8px;
}
.locked-panel p {
  margin: 0 auto 16px;
  color: #5c534a;
  max-width: 40ch;
  line-height: 1.5;
}
.btn-primary,
.btn-ghost,
.btn-danger {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 10px 14px;
  border-radius: 12px;
  font-weight: 700;
  font-family: inherit;
  border: 0;
  cursor: pointer;
  text-decoration: none;
  color: inherit;
}
.btn-primary {
  background: #2f6fed;
  color: #fff;
}
.btn-ghost {
  background: rgba(26, 22, 18, 0.06);
}
.btn-danger {
  background: rgba(196, 60, 60, 0.12);
  color: #c43c3c;
}
.btn-primary:disabled,
.btn-ghost:disabled,
.btn-danger:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
</style>
