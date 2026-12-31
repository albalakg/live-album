<template>
  <div class="ov2-page" dir="rtl">
    <template v-if="isSetupEmpty">
      <header class="ov2-setup">
        <p class="ov2-setup__eyebrow">סקירה</p>
        <h1>האירוע עדיין בהקמה</h1>
        <p>הוסיפו שם ותמונת כיסוי כדי להתחיל.</p>
        <router-link class="ov2-setup__cta" to="/event/setup">התחלת הקמת האירוע</router-link>
      </header>
    </template>

    <template v-else>
      <div class="ov2-title">
        <h1>סקירה</h1>
        <span class="ov2-title__sub">כל מה שחשוב לאירוע במבט אחד</span>
      </div>

      <OverviewHeroCard
        :name="displayName"
        :date-label="heroDateLabel"
        :time-label="heroTimeLabel"
        :venue="venueLabel"
        :phase="phase"
        :start-ms="startMs"
        :chips="heroChips"
        :actions="heroActions"
        :live-files="totalAssets"
        :live-uploaders="uploadersCount"
        :pending="pendingDisplay"
        :storage-days="storageDays"
        :downloads="analyticsDownloads"
        :show-album="showAlbum"
      />

      <div
        v-if="hasMainContent || showSide"
        class="ov2-grid"
        :class="{ 'ov2-grid--single': !showSide, 'ov2-grid--side-only': !hasMainContent }"
      >
        <div v-if="hasMainContent" class="ov2-main">
          <OverviewStatusTiles v-if="tiles.length" :tiles="tiles" />

          <div
            v-if="readinessItems.length || showAlbum"
            class="ov2-two"
            :class="{ 'ov2-two--single': !(readinessItems.length && showAlbum) }"
          >
            <OverviewReadinessCard v-if="readinessItems.length" :items="readinessItems" />
            <OverviewAlbumCard
              v-if="showAlbum"
              :stats="albumStats"
              :thumbs="recentUploads"
              :phase="phase"
              :show-qr="toolOn('qr')"
            />
        </div>

          <OverviewGiftsCard
            v-if="showGifts"
            :total-amount="giftsSummary?.total_amount || 0"
            :count="giftsSummary?.count || 0"
            :pending-thanks="giftsSummary?.pending_thank_you || 0"
            :link-enabled="giftsRouteExists"
          />

          <OverviewQuickLinks v-if="visibleQuickItems.length" :items="visibleQuickItems" />

          <OverviewSharePanel v-if="shareLinks.length" :origin="origin" :links="shareLinks" />
        </div>

        <aside v-if="showSide" class="ov2-side" aria-label="משימות ודורש טיפול">
          <OverviewTasksPanel
            v-if="showTasks"
            :tasks="tasks"
            :done="tasksDone"
            :total="tasksTotal"
            :loading="tasksLoading"
            :loaded="tasksLoaded"
            :saving-id="savingTaskId"
            :now-ms="nowMs"
            @complete="completeTask"
          />
          <OverviewAttentionList v-if="attentionItems.length" :items="attentionItems" />
        </aside>
      </div>

      <p v-if="taskError" class="ov2-error" role="alert">{{ taskError }}</p>
    </template>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import axios from "axios";
import OverviewHeroCard, {
  type OverviewHeroAction,
  type OverviewHeroChip,
} from "@/components/event/overview/OverviewHeroCard.vue";
import OverviewTasksPanel from "@/components/event/overview/OverviewTasksPanel.vue";
import OverviewAttentionList, {
  type OverviewAttentionItem,
} from "@/components/event/overview/OverviewAttentionList.vue";
import OverviewStatusTiles, {
  type OverviewTile,
} from "@/components/event/overview/OverviewStatusTiles.vue";
import OverviewReadinessCard, {
  type OverviewReadyItem,
} from "@/components/event/overview/OverviewReadinessCard.vue";
import OverviewAlbumCard from "@/components/event/overview/OverviewAlbumCard.vue";
import OverviewGiftsCard from "@/components/event/overview/OverviewGiftsCard.vue";
import OverviewQuickLinks, {
  type OverviewQuickItem,
} from "@/components/event/overview/OverviewQuickLinks.vue";
import OverviewSharePanel from "@/components/event/overview/OverviewSharePanel.vue";
import { StatusEnum } from "@/helpers/enums";
import Time from "@/helpers/time";
import {
  isSeatingEnabled,
  isWhatsAppEnabled,
  isWhatsAppMessagingEnabled,
} from "@/helpers/features";
import {
  fetchEventAnalyticsOverview,
  type EventAnalyticsOverview,
} from "@/api/eventAnalytics";
import { getAdminHub } from "@/api/eventHub";
import {
  resolveOverviewTiming,
  parseOverviewInstant,
  type OverviewPhase,
} from "@/helpers/overviewTiming";
import {
  pickOverviewRecentUploads,
  type OverviewUploadThumb,
} from "@/helpers/overviewRecentUploads";
import { resolveOverviewVenue } from "@/helpers/overviewVenue";
import { formatEventDateHe, formatIls, formatTimeHe, pct } from "@/helpers/overviewDashboard";
import { tasksApi } from "@/helpers/tasks/api";
import type { EventTask, TaskStats, TaskVendorSummary } from "@/helpers/tasks/types";
import { loadGuestsShared } from "@/helpers/cache/guests";
import { seatingApi } from "@/helpers/seating/api";
import type { GuestStats } from "@/helpers/seating/types";
import { budgetApi } from "@/helpers/budget/api";
import {
  chosenToolsState,
  isToolVisible,
  resolveChosenTools,
  type EventToolId,
} from "@/helpers/eventTools";
import type { BudgetStats } from "@/helpers/budget/types";
import { messagingApi } from "@/helpers/messaging/api";
import type { Automation, MessagingSend, Overview as MessagingOverview } from "@/helpers/messaging/types";

interface GiftsSummaryLite {
  total_amount: number;
  count: number;
  pending_thank_you: number;
}

const QA_ICONS = {
  live: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect fill="none" x="3" y="5" width="18" height="12" rx="2"/><path fill="none" d="M8 21h8M12 17v4"/></svg>',
  page: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect fill="none" x="5" y="3.5" width="14" height="17" rx="2"/><path fill="none" d="M8.5 8h7M8.5 12h7M8.5 16h4"/></svg>',
  qr: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect fill="none" x="4" y="4" width="7" height="7" rx="1.2"/><rect fill="none" x="13" y="4" width="7" height="7" rx="1.2"/><rect fill="none" x="4" y="13" width="7" height="7" rx="1.2"/><path d="M14 14h2v2h-2zm3 0h3v3h-2v2h-3v-3h2z" fill="currentColor" stroke="none"/></svg>',
  upload: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect fill="none" x="7" y="2.5" width="10" height="19" rx="2.5"/><path fill="none" d="M11 18.5h2"/></svg>',
  std: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect fill="none" x="3.5" y="5.5" width="17" height="13" rx="2"/><path fill="none" d="M4 7l8 6 8-6"/></svg>',
  msg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path fill="none" d="M4 5.5h16v11H9l-5 4v-15z"/></svg>',
};

export default defineComponent({
  name: "EventHomeView",

  components: {
    OverviewHeroCard,
    OverviewTasksPanel,
    OverviewAttentionList,
    OverviewStatusTiles,
    OverviewReadinessCard,
    OverviewAlbumCard,
    OverviewGiftsCard,
    OverviewQuickLinks,
    OverviewSharePanel,
  },

  data() {
    return {
      nowMs: Date.now(),
      clock: null as ReturnType<typeof setInterval> | null,
      analytics: null as EventAnalyticsOverview | null,
      analyticsUnavailable: false,
      hubPublished: null as boolean | null,
      hubConfig: null as Record<string, unknown> | null,
      tasks: [] as EventTask[],
      taskStats: null as TaskStats | null,
      vendorSummary: null as TaskVendorSummary | null,
      tasksLoading: false,
      tasksLoaded: false,
      savingTaskId: null as number | null,
      taskError: "",
      guestStats: null as GuestStats | null,
      tablesCount: null as number | null,
      budgetStats: null as BudgetStats | null,
      messaging: null as MessagingOverview | null,
      messagingAttention: null as number | null,
      messagingHistory: [] as MessagingSend[],
      automations: [] as Automation[],
      giftsSummary: null as GiftsSummaryLite | null,
      giftsRouteExists: false,
    };
  },

  computed: {
    event(): Record<string, unknown> | null {
      return this.$store.getters["event/getEvent"] || null;
    },
    eventId(): number {
      return Number(this.event?.id || 0);
    },
    displayName(): string {
      return this.$store.getters["event/getEventName"] || "";
    },
    eventPath(): string {
      return this.$store.getters["event/getEventPath"] || "";
    },
    isSetupEmpty(): boolean {
      return !String(this.displayName || "").trim();
    },
    startsAt(): string {
      return this.$store.getters["event/getEventStartTime"] || "";
    },
    startMs(): number | null {
      return parseOverviewInstant(this.startsAt);
    },
    heroDateLabel(): string {
      return formatEventDateHe(this.startsAt) || this.$store.getters["event/getEventDate"] || "";
    },
    heroTimeLabel(): string {
      return formatTimeHe(this.startsAt);
    },
    venueLabel(): string {
      return resolveOverviewVenue({ event: this.event, hubConfig: this.hubConfig });
    },
    phase(): OverviewPhase {
      const t = resolveOverviewTiming({
        hasName: Boolean(this.displayName),
        status: this.$store.getters["event/getEventStatus"],
        startsAt: this.startsAt,
        finishedAt: this.$store.getters["event/getEventFinishTime"],
        nowMs: this.nowMs,
      });
      // Countdown reached zero while the page is open: treat as event day.
      if (t.phase === "upcoming" && this.startMs != null && this.nowMs >= this.startMs) return "live";
      return t.phase === "setup" ? "upcoming" : t.phase;
    },
    statusLabel(): string {
      if (this.phase === "live") return "חי";
      if (this.phase === "past") return "הסתיים";
      const s = this.$store.getters["event/getEventStatus"];
      if (s === StatusEnum.PENDING) return "ממתין";
      if (s === StatusEnum.READY) return "מוכן";
      return "לפני האירוע";
    },
    totalAssets(): number {
      return Number(this.$store.getters["event/getTotalAssets"] || 0);
    },
    pendingDisplay(): number {
      if (this.analytics) return this.analytics.pending;
      return (this.$store.getters["event/getPendingAssets"] || []).length;
    },
    uploadersCount(): number {
      if (this.analytics && !this.analyticsUnavailable) return this.analytics.uploaders ?? 0;
      const guests = this.event?.guests;
      if (Array.isArray(guests)) return guests.length;
      return Number(this.event?.guests_count || 0);
    },
    analyticsDownloads(): number | null {
      if (!this.analytics || this.analyticsUnavailable) return null;
      return this.analytics.gallery_download_items ?? 0;
    },
    storageDays(): number | null {
      const finish = this.$store.getters["event/getEventFinishTime"];
      const hours = Number(this.$store.getters["user/getSubscriptionFilesStorageTime"]) || 0;
      if (!finish || !hours) return null;
      const end = new Date(Time.addHours(finish, hours) || finish).getTime();
      if (Number.isNaN(end)) return null;
      return Math.max(0, Math.ceil((end - this.nowMs) / 86400000));
    },
    storeAssets(): unknown[] {
      const owned = this.$store.getters["event/getOwnerVisibleAssets"];
      if (Array.isArray(owned) && owned.length) return owned;
      const all = this.$store.getters["event/getAssets"];
      return Array.isArray(all) ? all : [];
    },
    recentUploads(): OverviewUploadThumb[] {
      return pickOverviewRecentUploads(this.storeAssets, 8);
    },
    tasksDone(): number {
      if (this.taskStats) return this.taskStats.done;
      return this.tasks.filter((t) => t.status === "done").length;
    },
    tasksTotal(): number {
      if (this.taskStats) return this.taskStats.total;
      return this.tasks.length;
    },
    invitationsSent(): boolean | null {
      if (!isWhatsAppMessagingEnabled()) return null;
      if (!this.messaging && !this.messagingHistory.length && !this.automations.length) return null;
      const sentInvite = this.messagingHistory.some(
        (s) =>
          (s.template_key === "rsvp_invite" || s.automation_id != null && s.template_key === "rsvp_invite") &&
          ["sent", "partial", "sending"].includes(s.status)
      );
      if (sentInvite) return true;
      const anySent = this.messagingHistory.some((s) => ["sent", "partial"].includes(s.status));
      const funnelSent = (this.messaging?.funnel?.sent || 0) > 0;
      const responded =
        (this.messaging?.guests?.responded_whatsapp || 0) + (this.messaging?.guests?.responded_web || 0) > 0;
      return anySent || funnelSent || responded;
    },
    saveTheDateDesigned(): boolean {
      const std = this.hubConfig?.save_the_date as Record<string, unknown> | undefined;
      return Boolean(std && typeof std === "object" && (std.style || std.content));
    },
    qrDesigned(): boolean {
      const cfg = this.event?.config as Record<string, unknown> | undefined;
      return Boolean(cfg && cfg.qr_card_design);
    },
    /**
     * Same source of truth as the sidebar: the shared chosen-tools state that
     * EventIndexView publishes (updated immediately when the edit-tools modal
     * saves). Falls back to resolving from the event when the shell has not
     * published yet. null = legacy event, every tool is shown.
     */
    chosenTools(): EventToolId[] | null {
      if (chosenToolsState.loaded && chosenToolsState.eventId === this.eventId) {
        return chosenToolsState.tools;
      }
      return resolveChosenTools(
        this.$store.getters["event/getEvent"] as {
          id?: number | null;
          config?: { chosen_tools?: unknown } | null;
        } | null
      );
    },
    showAlbum(): boolean {
      return this.toolOn("album");
    },
    showTasks(): boolean {
      return this.toolOn("tasks");
    },
    showSide(): boolean {
      return this.showTasks || this.attentionItems.length > 0;
    },
    visibleQuickItems(): OverviewQuickItem[] {
      return this.quickItems.filter((item) => !item.hidden);
    },
    hasMainContent(): boolean {
      return Boolean(
        this.tiles.length ||
        this.readinessItems.length ||
        this.showAlbum ||
        this.showGifts ||
        this.visibleQuickItems.length ||
        this.shareLinks.length
      );
    },
    heroChips(): OverviewHeroChip[] {
      const chips: OverviewHeroChip[] = [];
      if (this.phase === "live") {
        chips.push({ text: "חי", tone: "live" });
        if (this.showAlbum) chips.push({ text: "העלאות פתוחות", tone: "ok" });
        return chips;
      }
      if (this.phase === "past") {
        chips.push({ text: "הסתיים", tone: "neutral", dot: false });
        if (this.showAlbum) chips.push({ text: "האלבום זמין", tone: "ok" });
        return chips;
      }
      chips.push({ text: this.statusLabel, tone: "ok" });
      if (this.toolOn("page") && this.hubPublished === true) chips.push({ text: "דף האירוע פורסם", tone: "ok", to: "/event/page" });
      if (this.toolOn("page") && this.hubPublished === false) chips.push({ text: "דף האירוע לא פורסם", tone: "warn", to: "/event/page" });
      if (!this.toolOn("msg")) {
        // invitations chip belongs to the messages tool
      } else if (this.invitationsSent === false) {
        chips.push({ text: "ההזמנות עוד לא נשלחו", tone: "warn", to: "/event/messages" });
      } else if (this.invitationsSent === true) {
        chips.push({ text: "ההזמנות נשלחו", tone: "ok", to: "/event/messages" });
      }
      return chips;
    },
    heroActions(): OverviewHeroAction[] {
      if (this.phase === "live") {
        const a: OverviewHeroAction[] = [];
        if (this.toolOn("live")) a.push({ label: "פתיחת המסך החי", to: "/event/gallery/full-screen" });
        if (this.toolOn("album") && this.pendingDisplay > 0) {
          a.push({ label: `בדיקת קבצים (${this.pendingDisplay})`, to: "/event/assets?filter=pending" });
        }
        return a;
      }
      if (this.phase === "past") {
        const a: OverviewHeroAction[] = [];
        if (this.toolOn("album")) {
          a.push({ label: "לכל הקבצים", to: "/event/assets" });
          a.push({ label: "שיתוף הגלריה", to: "/event/gallery" });
        }
        return a;
      }
      const a: OverviewHeroAction[] = [];
      if (this.toolOn("page")) a.push({ label: "צפייה בדף האירוע", to: "/event/page" });
      a.push({ label: "עריכת פרטים", to: "/event/details" });
      return a;
    },
    tiles(): OverviewTile[] {
      const g = this.guestStats;
      const out: OverviewTile[] = [];
      if (this.phase === "past") {
        if (this.toolOn("guests")) out.push(this.rsvpTile(true));
        if (this.toolOn("budget")) out.push(this.budgetTile(true));
        const a = this.analytics;
        if (this.toolOn("album") || this.toolOn("page")) out.push({
          id: "analytics",
          label: "צפיות ומעורבות",
          icon: "analytics",
          to: this.toolOn("album") ? "/event/assets" : "/event/page",
          value: a && !this.analyticsUnavailable ? a.landing_visitors : "—",
          valueLabel: "כניסות לדף האירוע",
          legend:
            a && !this.analyticsUnavailable && this.toolOn("album")
              ? [{ text: `${a.gallery_visitors} לגלריה` }, { text: `${a.gallery_download_items} הורדות` }]
              : undefined,
          empty: !a || this.analyticsUnavailable ? "נתוני הצפיות יופיעו כאן כשיהיו זמינים." : undefined,
        });
        return out;
      }
      if (this.toolOn("guests")) out.push(this.rsvpTile(false));
      if (isSeatingEnabled() && this.toolOn("seat")) out.push(this.seatingTile());
      if (this.toolOn("budget")) out.push(this.budgetTile(false));
      if (this.toolOn("tasks") && this.vendorSummary) {
        const vs = this.vendorSummary;
        const legend: Array<{ text: string; color?: string }> = [];
        if (vs.upcoming_payments_7d > 0) legend.push({ text: vs.upcoming_payments_7d + " תשלומים ב־7 הימים", color: "#2f6b4f" });
        if (vs.next_meeting) legend.push({ text: "פגישה קרובה: " + vs.next_meeting.title, color: "#596b91" });
        if (vs.unlinked_free_tasks > 0) legend.push({ text: vs.unlinked_free_tasks + " לא מקושרות לספק", color: "#9e7c4b" });
        out.push({
          id: "vendor-tasks",
          label: "משימות ספקים",
          icon: "analytics",
          to: "/event/tasks?view=calendar",
          value: vs.open_vendor_tasks,
          valueLabel: "משימות פתוחות לספקים",
          legend: legend.length ? legend : [{ text: "לצפייה ביומן המשימות" }],
        });
      }
      void g;
      return out;
    },
    readinessItems(): OverviewReadyItem[] {
      const items: OverviewReadyItem[] = [];
      const published = this.hubPublished === true;
      if (this.toolOn("page")) items.push({
        id: "page",
        name: "דף האירוע",
        desc: this.hubPublished == null ? "דף האירוע שתשלחו לאורחים" : published ? "פורסם ונראה לאורחים" : "עוד לא פורסם",
        done: published,
        action: published ? "צפייה" : "פרסום",
        to: "/event/page",
      });
      if (this.toolOn("std")) items.push({
        id: "std",
        name: "Save the Date",
        desc: this.saveTheDateDesigned ? "עוצב · מוכן לשליחה" : "עוד לא עוצב",
        done: this.saveTheDateDesigned,
        action: this.saveTheDateDesigned ? "פתיחה" : "עיצוב",
        to: "/event/save-the-date",
      });
      if (isWhatsAppMessagingEnabled() && this.toolOn("msg")) {
        const sent = this.invitationsSent === true;
        items.push({
          id: "invites",
          name: "הזמנות לאורחים",
          desc: this.invitationsSent == null ? "שליחת הזמנות ותזכורות לאורחים" : sent ? "נשלחו לאורחים" : "עוד לא נשלחה הזמנה",
          done: sent,
          action: sent ? "צפייה" : "שליחה",
          to: "/event/messages",
        });
      }
      if (this.toolOn("qr")) items.push({
        id: "qr",
        name: "כרטיסי QR לשולחנות",
        desc: this.qrDesigned ? "עוצבו · מוכנים להדפסה" : "עוד לא עוצבו",
        done: this.qrDesigned,
        action: "עיצוב",
        to: "/event/qr",
      });
      return items;
    },
    albumStats(): Array<{ label: string; value: string | number }> {
      if (this.phase === "past") {
        return [
          { label: "קבצים", value: this.totalAssets },
          { label: "הורדות", value: this.analyticsDownloads ?? "—" },
          { label: "ממתינים לבדיקה", value: this.pendingDisplay },
        ];
      }
      return [
        { label: "קבצים", value: this.totalAssets },
        { label: "אורחים העלו", value: this.phase === "upcoming" && this.totalAssets === 0 ? 0 : this.uploadersCount },
        { label: "ממתינים לבדיקה", value: this.pendingDisplay },
      ];
    },
    showGifts(): boolean {
      // Shown after the event whenever the gifts API answered with a summary.
      return this.phase === "past" && this.giftsSummary != null;
    },
    attentionItems(): OverviewAttentionItem[] {
      const items: OverviewAttentionItem[] = [];
      const unread = this.messaging?.inbox?.attention ?? this.messaging?.inbox?.unread ?? this.messagingAttention ?? 0;
      if (isWhatsAppMessagingEnabled() && this.toolOn("msg") && unread > 0) {
        items.push({
          id: "msg",
          icon: "msg",
          alert: true,
          title: unread === 1 ? "תשובה אחת מאורח מחכה לכם" : `${unread} תשובות מאורחים מחכות לכם`,
          detail: "שאלות בהודעות לאורחים",
          to: "/event/messages",
        });
      }
      if (this.toolOn("album") && this.pendingDisplay > 0) {
        items.push({
          id: "pending",
          icon: "album",
          alert: this.phase === "live",
          title: this.pendingDisplay === 1 ? "קובץ אחד ממתין לבדיקה" : `${this.pendingDisplay} קבצים ממתינים לבדיקה`,
          detail: this.phase === "live" && this.toolOn("live") ? "לפני שהם עולים למסך החי" : "אישור לפני שהם מופיעים באלבום",
          to: "/event/assets?filter=pending",
        });
      }
      const overdue = this.budgetStats?.overdue_payments || 0;
      if (this.toolOn("budget") && overdue > 0 && this.phase !== "past") {
        items.push({
          id: "budget",
          icon: "budget",
          alert: true,
          title: overdue === 1 ? "תשלום אחד לספק באיחור" : `${overdue} תשלומים לספקים באיחור`,
          detail: "בדקו את לוח התשלומים בתקציב",
          to: "/event/budget",
        });
      }
      const noPhone = this.guestStats?.without_phone || 0;
      if (this.toolOn("guests") && noPhone > 0 && this.phase === "upcoming") {
        items.push({
          id: "phone",
          icon: "guests",
          title: noPhone === 1 ? "אורח אחד בלי מספר טלפון" : `${noPhone} אורחים בלי מספר טלפון`,
          detail: "לא יקבלו הזמנה בוואטסאפ",
          to: "/event/guests",
        });
      }
      if (this.phase === "past" && this.showGifts && (this.giftsSummary?.pending_thank_you || 0) > 0) {
        const n = this.giftsSummary?.pending_thank_you || 0;
        items.push({
          id: "gifts",
          icon: "gift",
          title: n === 1 ? "מתנה אחת ממתינה לתודה" : `${n} מתנות ממתינות לתודה`,
          detail: "סמנו תודה ברשימת המתנות",
          to: this.giftsRouteExists ? "/event/gifts" : "",
        });
      }
      if (this.toolOn("album") && this.phase === "past" && this.storageDays != null && this.storageDays <= 30) {
        items.push({
          id: "storage",
          icon: "plan",
          title: `האחסון מסתיים בעוד ${this.storageDays} ימים`,
          detail: "כדאי להוריד את כל הקבצים",
          to: "/event/assets",
        });
      }
      if (this.toolOn("tasks") && this.vendorSummary && this.phase !== "past") {
        const up = this.vendorSummary.upcoming_payments_7d || 0;
        if (up > 0) {
          items.push({
            id: "vendor-pay-7d",
            icon: "budget",
            title: up === 1 ? "תשלום אחד לספק ב־7 הימים הקרובים" : up + " תשלומים לספקים ב־7 הימים הקרובים",
            detail: "מופיע גם ביומן המשימות ובתקציב",
            to: "/event/tasks?view=calendar",
          });
        }
        const unlinked = this.vendorSummary.unlinked_free_tasks || 0;
        if (unlinked > 0) {
          items.push({
            id: "vendor-unlinked",
            icon: "plan",
            title: unlinked === 1 ? "משימה אחת עם שם ספק לא מקושר" : unlinked + " משימות עם שם ספק לא מקושר",
            detail: "קשרו אותן לספקי האירוע כדי לעקוב יחד",
            to: "/event/tasks?vendor=free",
          });
        }
      }
      return items.slice(0, 5);
    },
    quickItems(): OverviewQuickItem[] {
      const all: Array<OverviewQuickItem & { tool: EventToolId }> = [
        { title: "המסך החי", to: "/event/gallery/full-screen", icon: QA_ICONS.live, tool: "live" },
        { title: "דף האירוע", to: "/event/page", icon: QA_ICONS.page, tool: "page" },
        { title: "כרטיס QR", to: "/event/qr", icon: QA_ICONS.qr, tool: "qr" },
        { title: "עמוד העלאה", to: "/event/upload", icon: QA_ICONS.upload, tool: "album" },
        { title: "Save the Date", to: "/event/save-the-date", icon: QA_ICONS.std, tool: "std" },
        {
          title: "הודעות לאורחים",
          to: "/event/messages",
          icon: QA_ICONS.msg,
          tool: "msg",
          hidden: !isWhatsAppMessagingEnabled() && !isWhatsAppEnabled(),
        },
      ];
      return all.filter((item) => this.toolOn(item.tool));
    },
    origin(): string {
      return typeof window !== "undefined" ? window.location.origin : "";
    },
    shareLinks(): Array<{ label: string; path: string }> {
      const p = String(this.eventPath || "");
      const links: Array<{ label: string; path: string }> = [];
      if (this.toolOn("album")) links.push({ label: "עמוד העלאה לאורחים", path: `/event/uploads/${p}` });
      if (this.toolOn("live")) links.push({ label: "האלבום החי למסך", path: `/event/open-album/${p}` });
      if (this.toolOn("album")) links.push({ label: "הגלריה לאורחים", path: `/event/open-gallery/${p}` });
      return links;
    },
  },

  watch: {
    eventId: {
      immediate: true,
      handler(id: number) {
        if (id && !this.isSetupEmpty) this.loadAll(id);
      },
    },
  },

  mounted() {
    this.clock = setInterval(() => {
      this.nowMs = Date.now();
    }, 30000);
    this.giftsRouteExists = this.$router.getRoutes().some((r) => r.path === "/event/gifts" || r.name === "eventGifts");
  },

  beforeUnmount() {
    if (this.clock) clearInterval(this.clock);
  },

  methods: {
    toolOn(id: EventToolId): boolean {
      return isToolVisible(id, this.chosenTools);
    },
    rsvpTile(past: boolean): OverviewTile {
      const g = this.guestStats;
      if (!g) {
        return { id: "rsvp", label: past ? "אישורי הגעה · סופי" : "אישורי הגעה", icon: "guests", to: "/event/guests", empty: "נתוני האורחים יופיעו כאן." };
      }
      const invited = g.people_invited || 0;
      if (!g.invitations) {
        return { id: "rsvp", label: "אישורי הגעה", icon: "guests", to: "/event/guests", empty: "עוד לא נוספו אורחים. הוסיפו או ייבאו רשימת מוזמנים." };
      }
      return {
        id: "rsvp",
        label: past ? "אישורי הגעה · סופי" : "אישורי הגעה",
        icon: "guests",
        to: "/event/guests",
        value: g.confirmed,
        valueLabel: `אישרו מתוך ${invited} מוזמנים`,
        segments: [
          { pct: pct(g.confirmed, invited), color: "#3f8f5f" },
          { pct: pct(g.maybe, invited), color: "#d9b98a" },
          { pct: pct(g.declined, invited), color: "#c9bfb2" },
        ],
        legend: [
          { text: `אישרו ${g.confirmed}`, color: "#3f8f5f" },
          { text: `אולי ${g.maybe}`, color: "#d9b98a" },
          { text: `לא מגיעים ${g.declined}`, color: "#c9bfb2" },
          { text: `טרם ענו ${g.pending}` },
        ],
      };
    },
    seatingTile(): OverviewTile {
      const g = this.guestStats;
      if (!g || !g.invitations) {
        return { id: "seating", label: "הושבה", icon: "seating", to: "/event/seating", empty: "סידור ההושבה יתחיל כשיהיו אורחים שאישרו." };
      }
      const base = g.seated + g.unseated;
      return {
        id: "seating",
        label: "הושבה",
        icon: "seating",
        to: "/event/seating",
        value: g.seated,
        valueLabel: `שובצו מתוך ${base} אורחים`,
        progress: pct(g.seated, base),
        kvs: [
          {
            label: this.tablesCount != null ? `${this.tablesCount} שולחנות` : "טרם שובצו",
            value: this.tablesCount != null ? `${g.unseated} טרם שובצו` : `${g.unseated} אורחים`,
          },
        ],
      };
    },
    budgetTile(past: boolean): OverviewTile {
      const b = this.budgetStats;
      if (!b) {
        return { id: "budget", label: past ? "תקציב · סיכום" : "תקציב", icon: "budget", to: "/event/budget", empty: "נתוני התקציב יופיעו כאן." };
      }
      if (!b.budget_total && !b.paid) {
        return { id: "budget", label: "תקציב", icon: "budget", to: "/event/budget", empty: "עוד לא הוגדר תקציב. הגדירו תקציב כדי לעקוב אחרי ההוצאות." };
      }
      const tile: OverviewTile = {
        id: "budget",
        label: past ? "תקציב · סיכום" : "תקציב",
        icon: "budget",
        to: "/event/budget",
        value: formatIls(b.paid),
        valueLabel: `שולם מתוך ${formatIls(b.budget_total)}`,
        progress: pct(b.paid, b.budget_total),
        kvs: past
          ? [{ label: "יתרה צפויה כולל מתנות", value: formatIls(b.balance_expected) }]
          : [{ label: "נותר לשלם", value: formatIls(b.remaining) }],
      };
      if (!past && b.overdue_payments > 0) {
        tile.pill = b.overdue_payments === 1 ? "תשלום אחד באיחור" : `${b.overdue_payments} תשלומים באיחור`;
        tile.pillTone = "bad";
      }
      return tile;
    },
    async loadAll(eventId: number) {
      this.loadAnalytics(eventId);
      this.loadHubMeta(eventId);
      this.loadTasks(eventId);
      this.loadGuests(eventId);
      this.loadBudget(eventId);
      if (isSeatingEnabled()) this.loadSeating(eventId);
      if (isWhatsAppMessagingEnabled()) this.loadMessaging(eventId);
      this.loadGifts(eventId);
    },
    async loadAnalytics(eventId: number) {
      this.analyticsUnavailable = false;
      try {
        this.analytics = await fetchEventAnalyticsOverview(eventId);
        if (!this.analytics) this.analyticsUnavailable = true;
      } catch {
        this.analyticsUnavailable = true;
        this.analytics = null;
      }
    },
    async loadHubMeta(eventId: number) {
      try {
        const hub = await getAdminHub(eventId);
        this.hubPublished = Boolean(hub?.is_published);
        this.hubConfig = hub?.hub_config && typeof hub.hub_config === "object" ? (hub.hub_config as Record<string, unknown>) : null;
      } catch {
        this.hubPublished = null;
        this.hubConfig = null;
      }
    },
    async loadTasks(eventId: number) {
      this.tasksLoading = true;
      try {
        const [state, vs] = await Promise.all([
          tasksApi.list(eventId),
          tasksApi.vendorSummary(eventId).catch(() => null),
        ]);
        this.tasks = Array.isArray(state?.tasks) ? state.tasks : [];
        this.taskStats = state?.stats || null;
        this.vendorSummary = vs;
        this.tasksLoaded = true;
      } catch {
        this.tasksLoaded = false;
      } finally {
        this.tasksLoading = false;
      }
    },
    async loadGuests(eventId: number) {
      try {
        const data = await loadGuestsShared(eventId);
        this.guestStats = data?.stats || null;
      } catch {
        this.guestStats = null;
      }
    },
    async loadSeating(eventId: number) {
      try {
        const state = await seatingApi.state(eventId);
        this.tablesCount = Array.isArray(state?.tables) ? state.tables.length : null;
        if (!this.guestStats && state?.stats) this.guestStats = state.stats;
      } catch {
        this.tablesCount = null;
      }
    },
    async loadBudget(eventId: number) {
      try {
        const state = await budgetApi.state(eventId);
        this.budgetStats = state?.stats || null;
      } catch {
        this.budgetStats = null;
      }
    },
    async loadMessaging(eventId: number) {
      try {
        this.messaging = await messagingApi.overview(eventId);
      } catch {
        this.messaging = null;
      }
      try {
        this.messagingHistory = await messagingApi.queue(eventId, "history");
      } catch {
        this.messagingHistory = [];
      }
      try {
        const r = await messagingApi.automations(eventId);
        this.automations = r?.automations || [];
      } catch {
        this.automations = [];
      }
    },
    /**
     * Gifts live only on a separate local branch. Detect the endpoint quietly:
     * any error (404 on servers without gifts) simply hides the card, with no toast.
     */
    async loadGifts(eventId: number) {
      this.giftsSummary = null;
      // The gifts screen exists only when the gifts feature is part of this build.
      this.giftsRouteExists = this.$router.getRoutes().some((r) => r.path === "/event/gifts" || r.name === "eventGifts");
      try {
        const res = await axios.get(`events/${eventId}/gifts`);
        const data = (res.data?.data ?? res.data) as { summary?: Partial<GiftsSummaryLite> } | null;
        const s = data?.summary;
        if (s && typeof s === "object") {
          this.giftsSummary = {
            total_amount: Number(s.total_amount) || 0,
            count: Number(s.count) || 0,
            pending_thank_you: Number(s.pending_thank_you) || 0,
          };
        }
      } catch {
        this.giftsSummary = null;
      }
    },
    async completeTask(task: EventTask) {
      if (!this.eventId || this.savingTaskId != null) return;
      this.savingTaskId = task.id;
      this.taskError = "";
      const prevStatus = task.status;
      task.status = "done";
      if (this.taskStats) {
        this.taskStats = { ...this.taskStats, done: this.taskStats.done + 1, open: Math.max(0, this.taskStats.open - 1) };
      }
      try {
        await tasksApi.setStatus(this.eventId, task.id, "done");
        await this.loadTasks(this.eventId);
      } catch {
        task.status = prevStatus;
        this.taskError = "לא הצלחנו לסמן את המשימה כהושלמה. נסו שוב.";
        await this.loadTasks(this.eventId);
      } finally {
        this.savingTaskId = null;
      }
    },
  },
});
</script>

<style lang="scss" scoped>
.ov2-page {
  display: flex;
  flex-direction: column;
  min-width: 0;
  width: 100%;
  padding-bottom: 28px;
  overflow-x: hidden;
}

.ov2-title {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  margin: 0 2px 14px;
}

.ov2-title h1 {
  margin: 0;
  font-size: 1.6rem;
  font-weight: 900;
  letter-spacing: -0.02em;
  color: #161310;
}

.ov2-title__sub {
  color: #5e564e;
  font-size: 0.9rem;
}

.ov2-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 360px;
  gap: 16px;
  margin-top: 16px;
  align-items: start;
}

.ov2-main {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}

.ov2-side {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
  position: sticky;
  top: 80px;
}

.ov2-two {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}

.ov2-two--single {
  grid-template-columns: minmax(0, 1fr);
}

.ov2-grid--single,
.ov2-grid--side-only {
  grid-template-columns: minmax(0, 1fr);
}

.ov2-grid--side-only .ov2-side {
  position: static;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  align-items: start;
}

.ov2-error {
  margin: 12px 2px 0;
  color: #8e2430;
  font-weight: 700;
}

.ov2-setup {
  background: #fff;
  border-radius: 22px;
  padding: 36px 24px;
  text-align: center;
  box-shadow: 0 6px 20px rgba(18, 16, 14, 0.06);
  border: 1px solid rgba(22, 19, 16, 0.05);
}

.ov2-setup__eyebrow {
  margin: 0 0 6px;
  color: #6f675e;
  font-weight: 700;
}

.ov2-setup h1 {
  margin: 0 0 8px;
  font-size: clamp(1.4rem, 3vw, 1.8rem);
  font-weight: 900;
}

.ov2-setup p {
  margin: 0 0 18px;
  color: #5e564e;
}

.ov2-setup__cta {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 46px;
  padding: 12px 22px;
  border-radius: 999px;
  background: #12100e;
  color: #fff;
  text-decoration: none;
  font-weight: 800;
}

@media (max-width: 1180px) {
  .ov2-grid {
    grid-template-columns: minmax(0, 1fr) 320px;
  }
}

@media (max-width: 980px) {
  .ov2-grid {
    display: flex;
    flex-direction: column;
  }
  .ov2-grid > * {
    width: 100%;
  }
  .ov2-side {
    position: static;
    order: -1;
  }
  .ov2-two {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 600px) {
  .ov2-title h1 {
    font-size: 1.35rem;
  }
  .ov2-title__sub {
    display: none;
  }
}
</style>
