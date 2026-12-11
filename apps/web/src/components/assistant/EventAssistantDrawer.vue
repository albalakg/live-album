<template>
  <div class="assistant-ui ea-root">
    <div class="ea-backdrop" :class="{ show: open }" aria-hidden="true" @click="close"></div>
    <section
      id="event-assistant-drawer"
      ref="drawer"
      class="ea-drawer"
      :class="{ open }"
      role="dialog"
      aria-modal="false"
      aria-labelledby="ea-title"
      :aria-hidden="!open"
      :inert="!open || undefined"
      @keydown.esc="close"
    >
      <header class="ea-head">
        <div class="ea-logo" aria-hidden="true"><EventAssistantIcon name="spark" :size="20" /></div>
        <button class="ea-title" type="button" :aria-expanded="s.view === 'history'" @click="toggleHistory">
          <b id="ea-title">{{ headTitle }}</b>
          <small>{{ headSub }}</small>
        </button>
        <button class="ea-hbtn" type="button" aria-label="שיחה חדשה" title="שיחה חדשה" @click="newChat"><EventAssistantIcon name="plus" :size="20" /></button>
        <button class="ea-hbtn" type="button" :aria-pressed="s.view === 'history'" aria-label="השיחות שלי" title="השיחות שלי" @click="toggleHistory">
          <EventAssistantIcon name="hist" :size="20" />
        </button>
        <button class="ea-hbtn" type="button" aria-label="סגירה" title="סגירה" @click="close"><EventAssistantIcon name="close" :size="20" /></button>
      </header>

      <EventAssistantHistory v-if="s.view === 'history'" :event-id="eventId" :current-id="s.threadId || 0" @open="openThread" @new="newChat" />

      <div ref="body" class="ea-body" aria-live="polite">
        <p v-if="!s.enabled" class="ea-empty">ליאור, מפיקת האירוע, לא זמינה כרגע.</p>
        <template v-else-if="isFresh">
          <div class="ea-greet">
            <h2>היי{{ firstName ? " " + firstName : "" }}, אני ליאור — מפיקת האירוע שלכם!</h2>
            <p>אני מכירה את האורחים, התקציב, המשימות והספקים של האירוע. אפשר לשאול אותי כל דבר, ואני גם מכינה שינויים שתאשרו בלחיצה.</p>
          </div>

          <div v-if="s.recent.length" class="ea-sec">
            <div class="ea-sec-h"><span>המשיכו מאיפה שעצרתם</span><button class="ea-link" type="button" @click="toggleHistory">כל השיחות</button></div>
            <div class="ea-recent">
              <button v-for="t in s.recent.slice(0, 3)" :key="t.id" class="ea-rc" type="button" @click="openThread(t.id)">
                <b>{{ t.title }}</b><small>{{ ago(t.last_message_at) }}</small>
              </button>
            </div>
          </div>

          <div class="ea-sec">
            <div class="ea-sec-h"><span>מה חשוב עכשיו</span><small v-if="s.insights.length">מחושב מהנתונים, בלי עלות</small></div>
            <p v-if="s.booting && !s.booted" class="ea-empty">ליאור בודקת את האירוע…</p>
            <p v-else-if="!s.insights.length" class="ea-empty ea-ok">הכול נראה מסודר. אפשר לשאול כל שאלה.</p>
            <EventAssistantInsightCard v-for="i in s.insights" :key="i.key" :insight="i" @act="onInsight" @dismiss="dismiss" />
          </div>
          <p class="ea-help">צריכים את הצוות שלנו? <a v-if="paid" class="ea-link" :href="waHref" target="_blank" rel="noopener">וואטסאפ</a><router-link v-else class="ea-link" to="/contact-us" @click="closeOnMobile">צור קשר</router-link></p>
        </template>
        <template v-else>
          <p v-if="s.loadingThread" class="ea-empty">טוען את השיחה…</p>
          <div class="ea-msgs">
            <EventAssistantMessage v-for="m in s.messages" :key="m.id" :message="m" :event-id="eventId" @ask="ask" @navigate="closeOnMobile" />
            <div v-if="s.sending" class="ea-typing" role="status"><span class="ea-dots"><i></i><i></i><i></i></span> ליאור חושבת…</div>
          </div>
        </template>
        <p v-if="s.error" class="ea-error" role="alert">{{ s.error }}</p>
      </div>

      <footer v-if="s.enabled" class="ea-foot">
        <div v-if="s.limit" class="ea-q-low" role="status">{{ s.limit.message }}. תשובות מספריות (כמה אישרו, כמה נשאר בתקציב…) ממשיכות לעבוד.<template v-if="resetText"> {{ resetText }}</template></div>
        <div class="ea-chips" role="list" aria-label="הצעות">
          <button v-for="c in s.suggestions" :key="c" class="ea-chip" role="listitem" type="button" :disabled="s.sending" @click="ask(c)">{{ c }}</button>
        </div>
        <EventAssistantComposer ref="composer" :sending="s.sending" @send="ask" />
        <div class="ea-foot-note">
          <span class="ea-qt"><span v-if="quotaText" class="ea-q-badge">{{ quotaText }}</span> שאלות פתוחות היום</span>
          <span class="ea-disc">ליאור עלולה לטעות, כל שינוי באישורכם</span>
        </div>
      </footer>
    </section>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import EventAssistantIcon from "./EventAssistantIcon.vue";
import EventAssistantHistory from "./EventAssistantHistory.vue";
import EventAssistantInsightCard from "./EventAssistantInsightCard.vue";
import EventAssistantMessage from "./EventAssistantMessage.vue";
import EventAssistantComposer from "./EventAssistantComposer.vue";
import type { AssistantInsight } from "@/helpers/assistant/types";
import { pageFromPath } from "@/helpers/assistant/types";
import type { AssistantState } from "@/store/modules/AssistantModule";
import { isPaidPlan, whatsappHref, WHATSAPP_E164 } from "@snapshare/design/site";

/** Side drawer (bottom sheet on phones) of the event AI assistant. A refresh starts a fresh chat; history is one tap away. */
export default defineComponent({
  name: "EventAssistantDrawer",
  components: { EventAssistantIcon, EventAssistantHistory, EventAssistantInsightCard, EventAssistantMessage, EventAssistantComposer },
  props: {
    eventId: { type: Number, required: true },
  },
  computed: {
    s(): AssistantState {
      return this.$store.state.assistant as AssistantState;
    },
    open(): boolean {
      return this.s.open;
    },
    isFresh(): boolean {
      return this.s.messages.length === 0 && !this.s.loadingThread;
    },
    headTitle(): string {
      return this.s.view === "history" ? "השיחות שלי" : "ליאור";
    },
    headSub(): string {
      if (this.s.view === "history") return "בחרו שיחה או פתחו חדשה";
      // inside an open chat the thread name sits here, so the persona stays visible
      if (this.s.threadId && this.s.threadTitle && this.s.messages.length) return `מפיקת האירוע שלך · ${this.s.threadTitle.replace(/[?!.…]+$/, "")}`;
      return this.eventName ? `מפיקת האירוע שלך · ${this.eventName}` : "מפיקת האירוע שלך";
    },
    eventName(): string {
      return String(this.$store.getters["event/getEvent"]?.name || "").trim();
    },
    firstName(): string {
      const u = this.$store.getters["user/getUser"] as { first_name?: string } | null;
      return (u?.first_name || "").trim();
    },
    page(): string {
      return pageFromPath(this.$route.path);
    },
    quotaText(): string {
      const q = this.s.quota;
      if (!q || q.limit_day === null) return "";
      return `${Math.max(0, q.limit_day - q.used_today)}/${q.limit_day}`;
    },
    resetText(): string {
      const r = this.s.limit?.resets_at;
      if (!r) return "";
      return this.s.limit?.limit === "calls_day" ? "המכסה מתחדשת מחר." : "המכסה מתחדשת בתחילת החודש.";
    },
    paid(): boolean {
      return isPaidPlan(this.$store.getters["user/getSubscriptionName"]) || isPaidPlan(this.$store.getters["event/getEvent"]?.subscription_name);
    },
    waHref(): string {
      return whatsappHref(process.env.VUE_APP_WHATSAPP_NUMBER || WHATSAPP_E164);
    },
  },
  watch: {
    open(v: boolean) {
      if (v) {
        this.boot();
        this.$nextTick(() => (this.$refs.composer as { focus?: () => void } | undefined)?.focus?.());
      }
    },
    page(p: string) {
      this.$store.commit("assistant/SET_PAGE", p);
    },
    eventId() {
      this.boot();
    },
    "s.messages.length"() {
      this.scrollDown();
    },
    "s.sending"() {
      this.scrollDown();
    },
  },
  mounted() {
    // insights badge on the FAB without opening the drawer
    this.boot();
  },
  methods: {
    boot() {
      if (this.eventId) this.$store.dispatch("assistant/boot", { eventId: this.eventId, page: this.page });
    },
    close() {
      this.$store.commit("assistant/SET_OPEN", false);
    },
    closeOnMobile() {
      if (window.matchMedia("(max-width: 900px)").matches) this.close();
    },
    toggleHistory() {
      this.$store.commit("assistant/SET_VIEW", this.s.view === "history" ? "chat" : "history");
    },
    newChat() {
      this.$store.dispatch("assistant/newChat");
    },
    openThread(id: number) {
      this.$store.dispatch("assistant/openThread", id);
    },
    async ask(text: string) {
      this.$store.commit("assistant/SET_VIEW", "chat");
      const ok = await this.$store.dispatch("assistant/send", text);
      if (!ok && !this.s.sending) (this.$refs.composer as { restore?: (t: string) => void } | undefined)?.restore?.(text);
    },
    dismiss(key: string) {
      this.$store.dispatch("assistant/dismissInsight", key);
    },
    onInsight(i: AssistantInsight) {
      if (i.action.type === "ask" && i.action.prompt) this.ask(i.action.prompt);
      else if (i.action.to) {
        this.closeOnMobile();
        this.$router.push(i.action.to);
      }
    },
    scrollDown() {
      this.$nextTick(() => {
        const b = this.$refs.body as HTMLElement | undefined;
        if (b) b.scrollTop = b.scrollHeight;
      });
    },
    ago(iso: string | null): string {
      if (!iso) return "";
      const mins = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
      if (mins < 2) return "עכשיו";
      if (mins < 60) return `לפני ${mins} דק׳`;
      const h = Math.round(mins / 60);
      if (h < 24) return h === 1 ? "לפני שעה" : `לפני ${h} שעות`;
      const d = Math.round(h / 24);
      return d === 1 ? "אתמול" : `לפני ${d} ימים`;
    },
  },
});
</script>

<style lang="scss" src="@/styles/assistant.scss"></style>
