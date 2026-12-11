<template>
  <section class="ea-panel" aria-label="השיחות שלי">
    <div class="ea-pn-top">
      <h3>השיחות שלי <small>נשמרות לאירוע הזה</small></h3>
      <button class="ea-pn-new" type="button" @click="$emit('new')"><EventAssistantIcon name="plus" :size="18" /> שיחה חדשה</button>
      <input v-model="q" class="ea-pn-search" type="search" placeholder="חיפוש בשיחות…" aria-label="חיפוש בשיחות" @input="debounced" />
    </div>
    <div class="ea-pn-list">
      <p v-if="loading && !threads.length" class="ea-pn-empty">טוען…</p>
      <p v-else-if="error" class="ea-pn-empty" role="alert">{{ error }}</p>
      <p v-else-if="!threads.length" class="ea-pn-empty">{{ q ? "לא מצאנו שיחה כזו" : "עוד אין שיחות שמורות" }}</p>
      <div v-for="t in threads" :key="t.id" class="ea-th" :aria-current="t.id === currentId ? 'true' : undefined">
        <button class="ea-th-open" type="button" @click="$emit('open', t.id)">
          <span class="ea-th-ico"><EventAssistantIcon name="chat" :size="16" /></span>
          <span class="ea-th-main">
            <b>{{ t.title }}</b>
            <span v-if="t.preview" class="ea-th-prev">{{ t.preview }}</span>
          </span>
          <small>{{ when(t.last_message_at) }}</small>
        </button>
        <button class="ea-th-act" type="button" :aria-label="'שינוי שם: ' + t.title" @click="rename(t)"><EventAssistantIcon name="edit" :size="15" /></button>
        <button class="ea-th-act ea-th-del" type="button" :aria-label="'מחיקת השיחה ' + t.title" @click="remove(t)"><EventAssistantIcon name="trash" :size="15" /></button>
      </div>
    </div>
    <div class="ea-pn-foot">שיחות נמחקות אוטומטית אחרי 90 יום בלי פעילות.</div>
  </section>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import EventAssistantIcon from "./EventAssistantIcon.vue";
import { assistantApi, assistantError } from "@/helpers/assistant/api";
import type { AssistantThread } from "@/helpers/assistant/types";
import { notify } from "@/helpers/notify";

/** Thread switcher: search, open, rename, delete, new chat. */
export default defineComponent({
  name: "EventAssistantHistory",
  components: { EventAssistantIcon },
  props: {
    eventId: { type: Number, required: true },
    currentId: { type: Number, default: 0 },
  },
  emits: ["open", "new"],
  data() {
    return { q: "", threads: [] as AssistantThread[], loading: false, error: "", timer: 0 };
  },
  mounted() {
    this.load();
  },
  beforeUnmount() {
    window.clearTimeout(this.timer);
  },
  methods: {
    async load() {
      this.loading = true;
      this.error = "";
      try {
        this.threads = (await assistantApi.threads(this.eventId, this.q.trim() || undefined)).threads;
      } catch (err) {
        this.error = assistantError(err, "לא הצלחנו לטעון את השיחות").message;
      } finally {
        this.loading = false;
      }
    },
    debounced() {
      window.clearTimeout(this.timer);
      this.timer = window.setTimeout(this.load, 250);
    },
    when(iso: string | null): string {
      if (!iso) return "";
      const d = new Date(iso);
      const today = new Date();
      if (d.toDateString() === today.toDateString()) return d.toLocaleTimeString("he-IL", { hour: "2-digit", minute: "2-digit" });
      return d.toLocaleDateString("he-IL", { day: "numeric", month: "numeric" });
    },
    async rename(t: AssistantThread) {
      const title = window.prompt("שם חדש לשיחה", t.title);
      if (!title || !title.trim() || title.trim() === t.title) return;
      try {
        const updated = await this.$store.dispatch("assistant/rename", { id: t.id, title: title.trim() });
        this.threads = this.threads.map((x) => (x.id === t.id ? updated : x));
      } catch {
        notify({ type: "error", text: "לא הצלחנו לשנות את השם" });
      }
    },
    async remove(t: AssistantThread) {
      if (!window.confirm(`למחוק את השיחה "${t.title}"?`)) return;
      try {
        await this.$store.dispatch("assistant/remove", t.id);
        this.threads = this.threads.filter((x) => x.id !== t.id);
      } catch {
        notify({ type: "error", text: "לא הצלחנו למחוק" });
      }
    },
  },
});
</script>
