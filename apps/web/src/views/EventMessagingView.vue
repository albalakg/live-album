<template>
  <div class="gm-ui guest-messages-page">
    <header class="topbar">
      <div class="tb-title">
        <h1>הודעות לאורחים</h1>
        <p v-if="ov">
          <span v-if="ov.provider === 'mock'" class="sample" title="הספק מדומה בשרת הזה. לא נשלחות הודעות אמיתיות">מצב בדיקה</span>
          {{ ov.event.name }}<template v-if="eventDate"> · {{ eventDate }}</template><span class="hide-m-inline"> · {{ ov.guests.total }} הזמנות</span>
        </p>
      </div>
      <button v-if="ov && !isSetup" class="inbox-btn" type="button" :aria-label="'תגובות שמחכות לכם: ' + attentionCount" @click="go('inbox')">
        <MessagesIcon name="chat" />
        <span class="inbox-txt">תגובות</span><span v-if="attentionCount" class="dot-count">{{ attentionCount }}</span>
      </button>
    </header>

    <nav v-if="ov && !isSetup" class="stages" aria-label="שלבים">
      <button v-for="(s, i) in stages" :key="s.key" type="button" :class="{ on: activeStage === s.key, done: s.key === 'plan' && activeStage !== 'plan' }" :aria-current="activeStage === s.key ? 'step' : undefined" @click="go(s.key)">
        <i>{{ i + 1 }}</i><span><b>{{ s.label }}</b><small>{{ s.sub }}</small></span>
        <em v-if="nowStage === s.key" class="here">אתם כאן</em>
      </button>
    </nav>

    <div class="view">
      <div v-if="state.locked" class="card">
        <div class="h2">הודעות לאורחים עדיין לא זמינות</div>
        <p class="sub">הפיצ׳ר כבוי בשרת הזה, או שאין לכם גישה לאירוע.</p>
      </div>
      <div v-else-if="state.error" class="err" role="alert">{{ state.error }} <button class="btn btn-sm btn-ghost" type="button" @click="load">נסו שוב</button></div>
      <p v-else-if="!ov || !state.audience" class="empty">טוען…</p>
      <template v-else>
        <MessagesSetupWizard v-if="isSetup" :step="setupStep" @step="setStep" @finish="go('plan')" @topup="openSheet('topup')" @exceptions="openSheet('exceptions')" />
        <template v-else>
          <MessagesPlanStage v-show="tab === 'plan'" @edit="edit" @topup="openSheet('topup')" @exceptions="openSheet('exceptions')" @library="openSheet('library')" @compose="compose" />
          <MessagesTrackStage v-show="tab === 'track'" @edit="edit" @topup="openSheet('topup')" @resend="openSheet('resend')" @exceptions="openSheet('exceptions')" @go="go" />
          <MessagesPendingStage v-show="tab === 'pending'" :filter="pendingFilter" @filter="go('pending', $event)" @resend="resend" @exceptions="openSheet('exceptions')" />
          <MessagesRepliesStage v-show="tab === 'inbox'" :filter="inboxFilter" @filter="go('inbox', $event)" />
          <MessagesFinishStage v-show="tab === 'finish'" @go="go" @caterer="openSheet('caterer')" @edit="edit" @compose="compose" />
          <MessagesStagePager :active="activeStage" @go="go" />
        </template>
      </template>
    </div>

    <template v-if="ov && state.audience">
      <MessagesEditorSheet v-if="sheet === 'edit' && sheetKey" :key="'e-' + sheetKey" :item-key="sheetKey" @close="closeSheet" @resend="openSheet('resend')" @exceptions="openSheet('exceptions')" />
      <MessagesEditorSheet
        v-else-if="sheet === 'compose' && sheetKey"
        :key="'c-' + sheetKey + '-' + draftNonce"
        :item-key="sheetKey"
        is-new
        :guest-ids="handoffIds"
        :initial-text="assistantDraft ? assistantDraft.text : ''"
        :initial-audience="assistantDraft ? assistantDraft.audience : ''"
        @close="closeSheet" @exceptions="openSheet('exceptions')" />
      <MessagesTopupSheet v-else-if="sheet === 'topup'" @close="closeSheet" />
      <MessagesResendSheet v-else-if="sheet === 'resend'" :guest-ids="resendIds" @close="closeSheet" @topup="openSheet('topup')" />
      <MessagesCatererSheet v-else-if="sheet === 'caterer'" @close="closeSheet" />
      <MessagesExceptionsSheet v-else-if="sheet === 'exceptions'" @close="closeSheet" />
      <MessagesLibrarySheet v-else-if="sheet === 'library' || (sheet === 'compose' && !sheetKey)" @close="closeSheet" @compose="compose" />
    </template>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesIcon from "@/components/event/guest-messages/MessagesIcon.vue";
import MessagesSetupWizard from "@/components/event/guest-messages/MessagesSetupWizard.vue";
import MessagesPlanStage from "@/components/event/guest-messages/MessagesPlanStage.vue";
import MessagesTrackStage from "@/components/event/guest-messages/MessagesTrackStage.vue";
import MessagesPendingStage from "@/components/event/guest-messages/MessagesPendingStage.vue";
import MessagesRepliesStage from "@/components/event/guest-messages/MessagesRepliesStage.vue";
import MessagesFinishStage from "@/components/event/guest-messages/MessagesFinishStage.vue";
import MessagesEditorSheet from "@/components/event/guest-messages/MessagesEditorSheet.vue";
import MessagesTopupSheet from "@/components/event/guest-messages/MessagesTopupSheet.vue";
import MessagesResendSheet from "@/components/event/guest-messages/MessagesResendSheet.vue";
import MessagesCatererSheet from "@/components/event/guest-messages/MessagesCatererSheet.vue";
import MessagesExceptionsSheet from "@/components/event/guest-messages/MessagesExceptionsSheet.vue";
import MessagesLibrarySheet from "@/components/event/guest-messages/MessagesLibrarySheet.vue";
import MessagesStagePager from "@/components/event/guest-messages/MessagesStagePager.vue";
import { eventIso, gm, journeyItems, loadAll, PendingFilter, refresh } from "@/helpers/messaging/store";
import { daysUntil, ddmmyyyy, JOURNEY } from "@/helpers/messaging/journey";
import { takeComposeHandoff } from "@/helpers/search/handoff";
import { AssistantDraft, takeAssistantDraft } from "@/helpers/assistant/handoff";
import { Overview } from "@/helpers/messaging/types";

const TABS = ["setup", "plan", "track", "pending", "inbox", "finish"] as const;
type Tab = (typeof TABS)[number];
type Stage = "plan" | "track" | "finish";
/** Old tab names from v1 links (search palette, emails, bookmarks). */
const ALIASES: Record<string, Tab> = { dashboard: "track", templates: "plan", compose: "plan", rsvp: "plan", audience: "plan", automations: "plan", queue: "plan", analytics: "track", packages: "plan" };
const SHEETS = ["edit", "compose", "topup", "resend", "caterer", "exceptions", "library"];

export default defineComponent({
  name: "EventMessagingView",
  components: {
    MessagesIcon,
    MessagesSetupWizard,
    MessagesPlanStage,
    MessagesTrackStage,
    MessagesPendingStage,
    MessagesRepliesStage,
    MessagesFinishStage,
    MessagesEditorSheet,
    MessagesTopupSheet,
    MessagesResendSheet,
    MessagesCatererSheet,
    MessagesExceptionsSheet,
    MessagesLibrarySheet,
    MessagesStagePager,
  },
  data() {
    return { handoffIds: [] as number[], resendIds: [] as number[], poll: 0, assistantDraft: null as AssistantDraft | null, draftNonce: 0 };
  },
  computed: {
    state() {
      return gm;
    },
    ov(): Overview | null {
      return gm.overview;
    },
    eventId(): number {
      return Number(this.$store.getters["event/getEvent"]?.id || 0);
    },
    eventDate(): string {
      const iso = eventIso();
      return iso ? ddmmyyyy(new Date(iso)) : "";
    },
    setupDone(): boolean {
      return !!this.ov?.setup_completed;
    },
    /** Where the host is in time: plan until the invitation went out, track until ~3 days before, then finish. */
    nowStage(): Stage {
      const d = daysUntil(eventIso());
      if (d !== null && d <= 3) return "finish";
      const invite = journeyItems().find((i) => i.def.key === "rsvp_invite");
      return invite && invite.state === "sent" ? "track" : "plan";
    },
    tab(): Tab {
      const raw = String(this.$route.params.tab || "");
      const t = (ALIASES[raw] || raw) as Tab;
      if ((TABS as readonly string[]).includes(t)) return t;
      return this.setupDone ? this.nowStage : "setup";
    },
    isSetup(): boolean {
      return this.tab === "setup";
    },
    setupStep(): number {
      const s = Number(this.$route.query.step || 1);
      return s >= 1 && s <= 4 ? s : 1;
    },
    activeStage(): Stage {
      if (this.tab === "inbox" || this.tab === "pending") return "track";
      return this.tab === "plan" || this.tab === "track" || this.tab === "finish" ? this.tab : "plan";
    },
    stages(): { key: Stage; label: string; sub: string }[] {
      return [
        { key: "plan", label: "תכנון", sub: "מה יוצא ומתי" },
        { key: "track", label: "מעקב", sub: "מי ענה ומי לא" },
        { key: "finish", label: "סיום", sub: "סגירה ותודות" },
      ];
    },
    attentionCount(): number {
      return gm.attention.length;
    },
    sheet(): string {
      const s = String(this.$route.query.sheet || "");
      return SHEETS.includes(s) ? s : "";
    },
    sheetKey(): string {
      return String(this.$route.query.key || "");
    },
    pendingFilter(): PendingFilter {
      const f = String(this.$route.query.f || "all");
      return (["all", "read", "unread", "failed"].includes(f) ? f : "all") as PendingFilter;
    },
    inboxFilter(): "need" | "auto" | "all" {
      const f = String(this.$route.query.f || "need");
      return (["need", "auto", "all"].includes(f) ? f : "need") as "need" | "auto" | "all";
    },
  },
  watch: {
    eventId() {
      this.load();
    },
    /** The assistant can hand a draft over while this page is already open. */
    "$route.query.from"(v: unknown) {
      if (v === "assistant") this.takeAssistant();
    },
  },
  async mounted() {
    const raw = String(this.$route.params.tab || "");
    if (raw === "compose" && this.$route.query.from === "search") {
      const ids = takeComposeHandoff(this.eventId);
      this.handoffIds = ids || [];
    }
    if (this.$route.query.from === "assistant") this.takeAssistant();
    await this.load();
    this.applyLegacy(raw);
    // replies and auto-updates arrive from the webhook; keep the inbox count fresh while the page is open
    this.poll = window.setInterval(() => {
      if (document.visibilityState === "visible" && gm.overview) refresh(["attention", "auto", "overview"]).catch(() => undefined);
    }, 60000);
  },
  beforeUnmount() {
    window.clearInterval(this.poll);
  },
  methods: {
    async load() {
      await loadAll(this.eventId);
    },
    applyLegacy(raw: string) {
      if (raw === "compose") {
        this.$router.replace({ path: "/event/messages/plan", query: this.handoffIds.length ? { sheet: "compose", key: "custom_manual" } : { sheet: "library" } });
      } else if (raw === "rsvp") {
        this.$router.replace({ path: "/event/messages/plan", query: { sheet: "edit", key: "rsvp_invite" } });
      } else if (raw === "packages") {
        this.$router.replace({ path: "/event/messages/plan", query: { sheet: "topup" } });
      } else if (raw === "queue" && this.$route.query.send) {
        const id = Number(this.$route.query.send);
        const a = gm.automations.find((x) => x.send_id === id);
        this.$router.replace({ path: "/event/messages/plan", query: a && JOURNEY[a.key] ? { sheet: "edit", key: a.key } : {} });
      } else if (ALIASES[raw]) {
        this.$router.replace({ path: "/event/messages/" + ALIASES[raw] });
      }
    },
    go(tab: string, f?: string) {
      this.$router.push({ path: "/event/messages/" + tab, query: f && f !== "all" && f !== "need" ? { f } : {} });
    },
    setStep(step: number) {
      this.$router.push({ path: "/event/messages/setup", query: { step: String(step) } });
    },
    openSheet(name: string, key?: string) {
      this.$router.push({ path: this.$route.path, query: { ...this.$route.query, sheet: name, ...(key ? { key } : { key: undefined }) } });
    },
    /** Draft from the AI assistant: prefill the composer (the host still reviews and sends), then drop the marker from the URL. */
    takeAssistant() {
      const d = takeAssistantDraft(this.eventId);
      if (d) {
        this.assistantDraft = d;
        this.draftNonce += 1;
      }
      const q = { ...this.$route.query };
      delete q.from;
      this.$router.replace({ path: this.$route.path, query: q });
    },
    closeSheet() {
      const q = { ...this.$route.query };
      delete q.sheet;
      delete q.key;
      delete q.from;
      this.handoffIds = [];
      this.assistantDraft = null;
      this.resendIds = [];
      this.$router.replace({ path: this.$route.path, query: q });
    },
    edit(key: string) {
      this.openSheet("edit", key);
    },
    compose(key: string) {
      this.openSheet("compose", key);
    },
    resend(ids: number[]) {
      this.resendIds = ids || [];
      this.openSheet("resend");
    },
  },
});
</script>

<style lang="scss">
@use "@/styles/guest-messages.scss";

/* The host column clips sideways overflow, which turns it into a scroll box and breaks the sticky stage bar and
   bottom action bar. Clip without creating a scroll box while this page is shown. */
.event-content:has(.gm-ui) {
  overflow-x: clip;
  overflow-y: visible;
}
/* Keep the floating help button clear of this page's bottom action bar (its main button sits on the left). */
body:has(.gm-ui .bbar) .assist,
body:has(.gm-ui .bbar) .assist-fab--wa {
  bottom: calc(112px + env(safe-area-inset-bottom, 0px));
}
/* Phones: the host bottom tabs are fixed at the bottom, so the action bar sits right above them. */
@media (max-width: 900px) {
  .gm-ui .bbar {
    bottom: calc(78px + env(safe-area-inset-bottom, 0px));
    padding-bottom: 10px;
  }
  body:has(.gm-ui .bbar) .assist,
  body:has(.gm-ui .bbar) .assist-fab--wa {
    bottom: calc(176px + env(safe-area-inset-bottom, 0px));
  }
}
</style>
