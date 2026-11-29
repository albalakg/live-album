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
          v-for="person in people"
          :key="person.id"
          type="button"
          class="person-card"
          :class="{ 'is-selected': selectedId === person.id }"
          @click="selectPerson(person.id)"
        >
          <img v-if="person.avatar" :src="person.avatar" alt="" />
          <span v-else class="avatar-fallback" />
          <strong>{{ person.name }}</strong>
          <div class="meta">
            {{ person.photo_count }} תמונות
            <template v-if="person.is_hidden"> · מוסתר מאורחים</template>
          </div>
          <span v-if="person.is_hidden" class="badge badge-warn">מוסתר</span>
        </button>
      </div>

      <section v-if="selected" class="detail">
        <div class="detail-head">
          <div>
            <h3>{{ selected.name }}</h3>
            <p class="meta">
              {{ selected.photo_count }} תמונות
              <template v-if="selected.is_hidden"> · מוסתר מאורחים</template>
            </p>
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

type Person = {
  id: number;
  name: string;
  display_name?: string | null;
  avatar?: string | null;
  photo_count: number;
  is_hidden?: boolean;
};

export default defineComponent({
  name: "EventPeopleView",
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
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 12px;
}
.person-card {
  text-align: start;
  padding: 14px;
  border-radius: 16px;
  border: 1px solid rgba(26, 22, 18, 0.12);
  background: #fff;
  cursor: pointer;
  font-family: inherit;
}
.person-card.is-selected {
  border-color: #2f6fed;
  box-shadow: 0 0 0 3px rgba(47, 111, 237, 0.15);
}
.person-card img,
.avatar-fallback {
  width: 64px;
  height: 64px;
  border-radius: 50%;
  object-fit: cover;
  margin-bottom: 10px;
  display: block;
  background: #e4e9ef;
}
.person-card strong {
  display: block;
  margin-bottom: 2px;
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
