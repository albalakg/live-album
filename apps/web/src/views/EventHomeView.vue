<template>
  <div class="home-page">
    <div v-if="shotError" class="banner banner--error">לא הצלחנו לטעון את הנתונים</div>
    <div v-else-if="shotLoading" class="skeleton-layout" aria-busy="true">
      <div class="skel skel--status"></div>
      <div class="skel-row">
        <div class="skel" v-for="n in 4" :key="'kpi-' + n"></div>
      </div>
      <div class="skel skel--funnel"></div>
      <div class="skel skel--secondary"></div>
    </div>
    <template v-else-if="shotEmpty || isSetupEmpty">
      <header class="page-head">
        <div>
          <h1>סקירה</h1>
          <p class="lede">מה קורה באירוע עכשיו</p>
        </div>
      </header>
      <div class="card empty">
        <h2>האירוע עדיין בהקמה</h2>
        <p>הוסיפו שם ותמונת כיסוי כדי להתחיל.</p>
        <router-link class="btn btn-dark" to="/event/details">פרטי האירוע</router-link>
      </div>
    </template>
    <template v-else>
      <header class="page-head">
        <div>
          <h1>סקירה</h1>
          <p class="lede">מה קורה באירוע עכשיו</p>
        </div>
        <router-link class="btn btn-dark" to="/event/gallery/full-screen">
          פתיחת המסך החי
        </router-link>
      </header>

      <section class="card status-card">
        <div class="status-main">
          <div>
            <h2>{{ eventName }}</h2>
            <p>{{ dateLabel }}</p>
            <p class="muted">{{ planLabel }} · אחסון עד {{ storageLabel }}</p>
          </div>
          <span class="live-pill" v-if="isLive"><i></i> חי</span>
          <span class="status-pill" v-else>{{ statusLabel }}</span>
        </div>
      </section>

      <section v-if="hasAlerts" class="alerts" aria-label="דורש תשומת לב">
        <router-link
          v-if="pendingDisplay > 0"
          class="alert alert--pending"
          to="/event/assets?filter=pending"
        >
          <strong>{{ pendingDisplay }} ממתינים לבדיקה</strong>
          <span>עברו לאישור או חסימה</span>
        </router-link>
        <div v-if="storageWarn" class="alert alert--warn" role="status">
          <strong>
            <template v-if="daysLeft === 0">האחסון מסתיים היום</template>
            <template v-else>נותרו {{ daysLeft }} ימים לאחסון</template>
          </strong>
          <span>הורידו קבצים לפני שהם יימחקו</span>
        </div>
        <router-link
          v-if="capNearLimit"
          class="alert alert--cap"
          to="/event/assets"
        >
          <strong>האלבום כמעט מלא</strong>
          <span>{{ totalAssets }} מתוך {{ filesCap }} קבצים</span>
        </router-link>
      </section>

      <section class="stats hero-stats">
        <article class="stat" :class="{ 'stat--warn': capNearLimit }">
          <strong>{{ totalAssets }}</strong>
          <span>קבצים באלבום</span>
          <small>מתוך {{ filesCap }}</small>
          <div v-if="capNumeric != null" class="stat-bar" aria-hidden="true">
            <i :style="{ width: capUsagePct + '%' }"></i>
          </div>
        </article>
        <article class="stat">
          <strong v-if="analyticsLoading && !analytics" class="stat-loading">…</strong>
          <strong v-else>{{ uploadersCount }}</strong>
          <span>אורחים שהעלו</span>
        </article>
        <router-link
          v-if="pendingDisplay > 0"
          class="stat stat--action stat--link"
          to="/event/assets?filter=pending"
        >
          <strong>{{ pendingDisplay }}</strong>
          <span>ממתינים לבדיקה</span>
          <small>לחצו לטיפול בתור</small>
        </router-link>
        <article v-else class="stat">
          <strong v-if="analyticsLoading && !analytics" class="stat-loading">…</strong>
          <strong v-else>{{ pendingDisplay }}</strong>
          <span>ממתינים לבדיקה</span>
        </article>
        <article class="stat" :class="{ 'stat--warn': storageWarn }">
          <strong>{{ daysLeft }}</strong>
          <span>ימים לאחסון</span>
          <small v-if="storageWarn">מומלץ להוריד בקרוב</small>
        </article>
      </section>

      <section class="card funnel-card">
        <div class="funnel-card__head">
          <h2>משפך אורחים</h2>
          <span v-if="analyticsLoading" class="muted">טוען…</span>
          <template v-else-if="analyticsError">
            <span class="error-text">לא נטען</span>
            <button type="button" class="retry-btn" @click="retryAnalytics">נסה שוב</button>
          </template>
          <span v-else class="live-mini">
            {{ activeVisitors }} פעילים ב־15 דק׳
          </span>
        </div>
        <ol class="funnel" aria-label="משפך אורחים">
          <li
            v-for="(step, index) in funnelSteps"
            :key="step.key"
            class="funnel-step"
          >
            <div class="funnel-step__meta">
              <span class="funnel-step__label">{{ step.label }}</span>
              <strong class="funnel-step__count">
                <template v-if="analyticsLoading && !analytics">…</template>
                <template v-else>{{ step.count }}</template>
              </strong>
            </div>
            <div class="funnel-step__bar" aria-hidden="true">
              <i :style="{ width: step.barPct + '%' }"></i>
            </div>
            <small
              v-if="index > 0 && step.rate != null"
              class="funnel-step__rate"
            >
              {{ formatRate(step.rate) }} מהשלב הקודם
            </small>
          </li>
        </ol>
      </section>

      <section class="card secondary-card">
        <h2>מדיה ובדיקה</h2>
        <dl class="secondary-grid">
          <div class="secondary-item">
            <dt>העלאות אורחים</dt>
            <dd>
              <template v-if="analyticsLoading && !analytics">…</template>
              <template v-else>{{ totalGuestUploads }}</template>
              <small>ממוצע {{ avgUploads }} לאורח</small>
            </dd>
          </div>
          <div class="secondary-item">
            <dt>תמונות / סרטונים</dt>
            <dd>
              <template v-if="analyticsLoading && !analytics">…</template>
              <template v-else>{{ photosCount }} / {{ videosCount }}</template>
            </dd>
          </div>
          <div class="secondary-item">
            <dt>מאושרים / חסומים</dt>
            <dd>
              <template v-if="analyticsLoading && !analytics">…</template>
              <template v-else>{{ approvedCount }} / {{ blockedCount }}</template>
            </dd>
          </div>
          <div class="secondary-item">
            <dt>שעת שיא · הורדות</dt>
            <dd>
              <template v-if="analyticsLoading && !analytics">…</template>
              <template v-else>
                {{ peakHourLabel }}
                <small>{{ galleryDownloadItems }} קבצים · {{ galleryDownloadEvents }} פעולות</small>
              </template>
            </dd>
          </div>
        </dl>
      </section>

      <section class="quick">
        <router-link class="qcard qcard--muted" to="/event/gallery/full-screen">
          <span class="ico" aria-hidden="true" v-html="actionIcons.live"></span>
          <strong>פתיחת המסך החי</strong>
          <small>על מסך האולם או המחשב</small>
        </router-link>
        <router-link class="qcard" to="/event/upload">
          <span class="ico" aria-hidden="true" v-html="actionIcons.upload"></span>
          <strong>עמוד העלאה</strong>
          <small>איך האורחים רואים את העמוד</small>
        </router-link>
        <router-link class="qcard" to="/event/qr">
          <span class="ico" aria-hidden="true" v-html="actionIcons.qr"></span>
          <strong>כרטיס QR</strong>
          <small>הורדה והדפסה לשולחנות</small>
        </router-link>
        <router-link class="qcard" to="/event/assets?filter=pending">
          <span class="ico" aria-hidden="true" v-html="actionIcons.mod"></span>
          <strong>ממתינים לבדיקה</strong>
          <small>{{ pendingDisplay }} ממתינים</small>
        </router-link>
        <router-link class="qcard" to="/event/people">
          <span class="ico" aria-hidden="true" v-html="actionIcons.people"></span>
          <strong>אנשים באלבום</strong>
          <small>שמות, מיזוג והסתרה · פרימיום</small>
        </router-link>
      </section>

      <section class="card links">
        <h2>קישורי שיתוף</h2>
        <div class="link-row" v-for="link in shareLinks" :key="link.url">
          <div class="link-meta">
            <strong>{{ link.label }}</strong>
            <small dir="ltr">{{ link.url }}</small>
          </div>
          <CopyLinkButton :text="link.url" />
        </div>
      </section>
    </template>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import CopyLinkButton from "@/components/ui/CopyLinkButton.vue";
import { StatusEnum } from "@/helpers/enums";
import Time from "@/helpers/time";
import {
  fetchEventAnalyticsOverview,
  type EventAnalyticsOverview,
} from "@/api/eventAnalytics";
import { getAdminHub } from "@/api/eventHub";
import { hubFullUrl } from "@/components/landing/builder/hubPublicUrl";

const ACTION_ICONS = {
  live: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect fill="none" x="3" y="5" width="18" height="12" rx="2"/><path fill="none" d="M8 21h8M12 17v4"/></svg>`,
  upload: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect fill="none" x="7" y="2.5" width="10" height="19" rx="2.5"/><path fill="none" d="M11 18.5h2"/></svg>`,
  qr: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect fill="none" x="4" y="4" width="7" height="7" rx="1.2"/><rect fill="none" x="13" y="4" width="7" height="7" rx="1.2"/><rect fill="none" x="4" y="13" width="7" height="7" rx="1.2"/><path d="M14 14h2v2h-2zm3 0h3v3h-2v2h-3v-3h2z" fill="currentColor" stroke="none"/></svg>`,
  mod: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path fill="none" d="M12 3 5 6v5c0 5 3.2 8.6 7 10 3.8-1.4 7-5 7-10V6z"/><path fill="none" d="M9.5 12.2 11.2 14l3.5-4"/></svg>`,
  people: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="9" cy="8" r="3.2" fill="none"/><circle cx="16.5" cy="9.5" r="2.4" fill="none"/><path fill="none" d="M3.5 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5"/><path fill="none" d="M13.2 19c.3-2.2 1.7-3.5 3.5-3.5 1.3 0 2.4.7 3 1.9"/></svg>`,
};

const EMPTY_RATES = {
  landing_to_upload_page: 0,
  upload_page_to_upload: 0,
  upload_to_gallery: 0,
};

type FunnelStep = {
  key: string;
  label: string;
  count: number;
  barPct: number;
  rate: number | null;
};

export default defineComponent({
  name: "EventHomeView",

  components: { CopyLinkButton },

  data(): {
    actionIcons: typeof ACTION_ICONS;
    analytics: EventAnalyticsOverview | null;
    analyticsLoading: boolean;
    analyticsError: boolean;
    hubSlug: string | null;
    hubPublished: boolean;
  } {
    return {
      actionIcons: ACTION_ICONS,
      analytics: null,
      analyticsLoading: false,
      analyticsError: false,
      hubSlug: null,
      hubPublished: false,
    };
  },

  computed: {
    shotEmpty(): boolean {
      return this.$route.query.empty === "1";
    },
    shotLoading(): boolean {
      return this.$route.query.loading === "1";
    },
    shotError(): boolean {
      return this.$route.query.error === "1";
    },
    event(): any {
      return this.$store.getters["event/getEvent"];
    },
    eventId(): number {
      return Number(this.event?.id || 0);
    },
    eventName(): string {
      return this.$store.getters["event/getEventName"] || "";
    },
    eventPath(): string {
      return this.$store.getters["event/getEventPath"] || "";
    },
    isSetupEmpty(): boolean {
      return !String(this.eventName || "").trim();
    },
    isLive(): boolean {
      return this.$store.getters["event/isEventInProgress"];
    },
    statusLabel(): string {
      const s = this.$store.getters["event/getEventStatus"];
      if (s === StatusEnum.PENDING) return "ממתין";
      if (s === StatusEnum.READY) return "מוכן";
      if (s === StatusEnum.ACTIVE) return "פעיל";
      if (s === StatusEnum.INACTIVE) return "לא פעיל";
      return "סטטוס";
    },
    dateLabel(): string {
      return this.$store.getters["event/getEventDate"] || "";
    },
    planLabel(): string {
      const name = this.$store.getters["user/getSubscriptionName"] || "";
      return name || "נסיון";
    },
    storageLabel(): string {
      const finish = this.$store.getters["event/getEventFinishTime"];
      const hours =
        Number(this.$store.getters["user/getSubscriptionFilesStorageTime"]) || 0;
      if (!finish || !hours) return "—";
      return Time.addHours(finish, hours) || "—";
    },
    totalAssets(): number {
      return Number(this.$store.getters["event/getTotalAssets"] || 0);
    },
    filesCap(): string {
      const allowed = this.$store.getters["user/getSubscriptionFilesAllowed"];
      return allowed == null ? "—" : String(allowed);
    },
    capNumeric(): number | null {
      const allowed = this.$store.getters["user/getSubscriptionFilesAllowed"];
      if (allowed == null || allowed === "") return null;
      const n = Number(allowed);
      return Number.isFinite(n) && n > 0 ? n : null;
    },
    capUsagePct(): number {
      if (this.capNumeric == null) return 0;
      return Math.min(100, Math.round((this.totalAssets / this.capNumeric) * 100));
    },
    capNearLimit(): boolean {
      return this.capNumeric != null && this.totalAssets / this.capNumeric >= 0.9;
    },
    pendingFallback(): number {
      return (this.$store.getters["event/getPendingAssets"] || []).length;
    },
    pendingDisplay(): number {
      return this.analytics ? this.analytics.pending : this.pendingFallback;
    },
    uploadersCount(): number {
      return this.analytics?.uploaders ?? 0;
    },
    landingVisitors(): number {
      return this.analytics?.landing_visitors ?? 0;
    },
    uploadPageVisitors(): number {
      return this.analytics?.upload_page_visitors ?? 0;
    },
    galleryVisitors(): number {
      return this.analytics?.gallery_visitors ?? 0;
    },
    rates(): EventAnalyticsOverview["rates"] {
      return this.analytics?.rates ?? EMPTY_RATES;
    },
    totalGuestUploads(): number {
      return this.analytics?.total_guest_uploads ?? 0;
    },
    avgUploads(): string {
      const v = this.analytics?.avg_uploads_per_uploader;
      if (v == null) return "0";
      return Number.isInteger(v) ? String(v) : v.toFixed(1);
    },
    photosCount(): number {
      return this.analytics?.photos ?? 0;
    },
    videosCount(): number {
      return this.analytics?.videos ?? 0;
    },
    approvedCount(): number {
      return this.analytics?.approved ?? 0;
    },
    blockedCount(): number {
      return this.analytics?.blocked ?? 0;
    },
    peakHourLabel(): string {
      const hour = this.analytics?.peak_upload_hour;
      if (hour == null) return "—";
      return `${String(hour).padStart(2, "0")}:00`;
    },
    galleryDownloadItems(): number {
      return this.analytics?.gallery_download_items ?? 0;
    },
    galleryDownloadEvents(): number {
      return this.analytics?.gallery_download_events ?? 0;
    },
    activeVisitors(): number {
      return this.analytics?.active_visitors_15m ?? 0;
    },
    daysLeft(): number {
      const finish = this.$store.getters["event/getEventFinishTime"];
      const hours =
        Number(this.$store.getters["user/getSubscriptionFilesStorageTime"]) || 0;
      if (!finish || !hours) return 0;
      const end = new Date(Time.addHours(finish, hours) || finish).getTime();
      const diff = Math.ceil((end - Date.now()) / 86400000);
      return Math.max(0, diff);
    },
    storageWarn(): boolean {
      const finish = this.$store.getters["event/getEventFinishTime"];
      const hours =
        Number(this.$store.getters["user/getSubscriptionFilesStorageTime"]) || 0;
      if (!finish || !hours) return false;
      return this.daysLeft <= 3;
    },
    hasAlerts(): boolean {
      return this.pendingDisplay > 0 || this.storageWarn || this.capNearLimit;
    },
    funnelSteps(): FunnelStep[] {
      const counts = [
        this.landingVisitors,
        this.uploadPageVisitors,
        this.uploadersCount,
        this.galleryVisitors,
      ];
      const max = Math.max(...counts, 1);
      const rates: Array<number | null> = [
        null,
        this.rates.landing_to_upload_page,
        this.rates.upload_page_to_upload,
        this.rates.upload_to_gallery,
      ];
      const labels = ["דף אירוע", "עמוד העלאה", "העלו", "גלריה"];
      const keys = ["landing", "upload_page", "uploaders", "gallery"];
      return labels.map((label, i) => ({
        key: keys[i],
        label,
        count: counts[i],
        barPct:
          counts[i] <= 0
            ? 0
            : Math.max(8, Math.round((counts[i] / max) * 100)),
        rate: rates[i],
      }));
    },
    origin(): string {
      return typeof window !== "undefined" ? window.location.origin : "";
    },
    shareLinks(): Array<{ label: string; url: string }> {
      const p = String(this.$store.getters["event/getEventPath"] || "");
      const origin = this.origin;
      const links: Array<{ label: string; url: string }> = [];
      if (this.hubPublished && this.hubSlug) {
        links.push({ label: "דף האירוע", url: hubFullUrl(this.hubSlug) });
      }
      links.push(
        { label: "עמוד העלאה לאורחים", url: `${origin}/event/uploads/${p}` },
        { label: "האלבום החי למסך", url: `${origin}/event/open-album/${p}` },
        { label: "הגלריה לאורחים", url: `${origin}/event/open-gallery/${p}` }
      );
      return links;
    },
  },

  watch: {
    eventId: {
      immediate: true,
      handler(id: number) {
        if (id && !this.isSetupEmpty) {
          this.loadAnalytics(id);
          this.loadHub(id);
        }
      },
    },
  },

  methods: {
    formatRate(value: number): string {
      if (!value) return "0% המרה";
      return `${value}% המרה`;
    },
    retryAnalytics() {
      if (this.eventId) {
        this.loadAnalytics(this.eventId);
      }
    },
    async loadAnalytics(eventId: number) {
      this.analyticsLoading = true;
      this.analyticsError = false;
      try {
        this.analytics = await fetchEventAnalyticsOverview(eventId);
      } catch {
        this.analyticsError = true;
        this.analytics = null;
      } finally {
        this.analyticsLoading = false;
      }
    },
    async loadHub(eventId: number) {
      try {
        const hub = await getAdminHub(eventId);
        this.hubSlug = hub.slug || null;
        this.hubPublished = Boolean(hub.is_published && hub.slug);
      } catch {
        this.hubSlug = null;
        this.hubPublished = false;
      }
    },
  },
});
</script>

<style lang="scss" scoped>
.home-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.page-head {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 0;
}

.page-head h1 {
  margin: 0;
  font-size: clamp(1.9rem, 3vw, 2.55rem);
  font-weight: 900;
  letter-spacing: -0.04em;
}

.lede {
  margin: 6px 0 0;
  color: #5e564e;
  font-weight: 600;
  font-size: 0.98rem;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 999px;
  padding: 12px 22px;
  font-weight: 800;
  text-decoration: none;
  border: 0;
  cursor: pointer;
  font-family: inherit;
  transition: background-color 0.2s ease, transform 0.2s ease;
}

.btn-dark {
  background: #12100e;
  color: #fff;
}

.btn-dark:hover {
  background: #2a2520;
}

.card {
  background: #fff;
  border-radius: 26px;
  padding: 28px 32px;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);
}

.status-card {
  animation: rise-in 0.35s ease both;
}

.status-main {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  align-items: flex-start;
}

.status-main h2 {
  margin: 0;
  font-size: 1.4rem;
  font-weight: 900;
}

.status-main p {
  margin: 6px 0 0;
}

.muted {
  color: #5e564e;
}

.error-text {
  color: #9a3036;
  font-weight: 700;
  font-size: 0.85rem;
}

.live-pill,
.status-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 800;
  font-size: 0.78rem;
  padding: 4px 10px;
  border-radius: 999px;
  flex-shrink: 0;
}

.live-pill {
  background: #fff4f4;
  color: #9a3036;
}

.live-pill i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #dc5b66;
  animation: pulse-dot 1.4s ease infinite;
}

.status-pill {
  background: rgba(22, 19, 16, 0.06);
  color: #5e564e;
}

.alerts {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.alert {
  display: flex;
  flex-direction: column;
  gap: 2px;
  border-radius: 18px;
  padding: 14px 18px;
  text-decoration: none;
  color: inherit;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.alert strong {
  font-weight: 800;
}

.alert span {
  color: #5e564e;
  font-size: 0.92rem;
}

.alert--pending {
  background: #fff4f4;
  border: 1px solid rgba(154, 48, 54, 0.18);
  color: #9a3036;
}

.alert--pending span {
  color: #9a3036;
  opacity: 0.85;
}

.alert--pending:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 16px rgba(154, 48, 54, 0.12);
}

.alert--warn {
  background: #fff8e8;
  border: 1px solid rgba(180, 120, 40, 0.22);
}

.alert--warn strong {
  color: #8a5a12;
}

.alert--cap {
  background: rgba(201, 163, 106, 0.18);
  border: 1px solid rgba(201, 163, 106, 0.35);
}

.alert--cap:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 16px rgba(201, 163, 106, 0.2);
}

.hero-stats {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
  margin: 0;
}

.stat {
  background: #fff;
  border-radius: 22px;
  padding: 20px 22px;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);
  text-decoration: none;
  color: inherit;
  display: block;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.stat strong {
  display: block;
  font-size: 2rem;
  font-weight: 900;
  letter-spacing: -0.04em;
  line-height: 1.1;
}

.stat span {
  display: block;
  font-weight: 700;
  margin-top: 4px;
}

.stat small {
  display: block;
  color: #8a8278;
  margin-top: 2px;
}

.stat-loading {
  color: #8a8278;
  font-weight: 700;
}

.stat-bar {
  margin-top: 10px;
  height: 6px;
  border-radius: 999px;
  background: rgba(22, 19, 16, 0.08);
  overflow: hidden;
}

.stat-bar i {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: #c9a36a;
  transition: width 0.35s ease;
}

.stat--warn {
  box-shadow: 0 8px 24px rgba(180, 120, 40, 0.12);
  outline: 1px solid rgba(180, 120, 40, 0.28);
}

.stat--warn .stat-bar i {
  background: #b47828;
}

.stat--action {
  outline: 1px solid rgba(154, 48, 54, 0.22);
  background: linear-gradient(180deg, #fff 0%, #fff8f8 100%);
}

.stat--link:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 28px rgba(18, 16, 14, 0.12);
}

.funnel-card {
  animation: rise-in 0.4s ease 0.05s both;
}

.funnel-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 18px;
}

.funnel-card__head h2,
.secondary-card h2,
.links h2 {
  margin: 0;
  font-size: 1.15rem;
  font-weight: 800;
}

.live-mini {
  font-size: 0.85rem;
  font-weight: 700;
  color: #5e564e;
}

.retry-btn {
  border: 0;
  background: rgba(22, 19, 16, 0.08);
  color: #12100e;
  font: inherit;
  font-weight: 700;
  font-size: 0.82rem;
  padding: 6px 12px;
  border-radius: 999px;
  cursor: pointer;
  transition: background-color 0.2s ease;
}

.retry-btn:hover {
  background: rgba(22, 19, 16, 0.14);
}

.funnel {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.funnel-step__meta {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 12px;
  margin-bottom: 6px;
}

.funnel-step__label {
  font-weight: 700;
}

.funnel-step__count {
  font-size: 1.25rem;
  font-weight: 900;
  letter-spacing: -0.03em;
}

.funnel-step__bar {
  height: 10px;
  border-radius: 999px;
  background: rgba(22, 19, 16, 0.07);
  overflow: hidden;
}

.funnel-step__bar i {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: linear-gradient(90deg, #c9a36a, #dc5b66);
  transition: width 0.4s ease;
}

.funnel-step__rate {
  display: block;
  margin-top: 4px;
  color: #8a8278;
  font-size: 0.82rem;
}

.secondary-card {
  padding-block: 24px;
}

.secondary-card h2 {
  margin-bottom: 16px;
}

.secondary-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 14px 28px;
  margin: 0;
}

.secondary-item {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding-block: 4px;
}

.secondary-item dt {
  margin: 0;
  color: #8a8278;
  font-size: 0.88rem;
  font-weight: 700;
}

.secondary-item dd {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 900;
  letter-spacing: -0.03em;
}

.secondary-item small {
  display: block;
  margin-top: 2px;
  font-size: 0.82rem;
  font-weight: 600;
  color: #8a8278;
  letter-spacing: 0;
}

.quick {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
}

.qcard {
  background: #fff;
  border-radius: 22px;
  padding: 20px 22px;
  text-decoration: none;
  color: inherit;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.qcard:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 28px rgba(18, 16, 14, 0.12);
}

.qcard--muted {
  opacity: 0.78;
  box-shadow: 0 4px 14px rgba(18, 16, 14, 0.05);
}

.qcard--muted:hover {
  opacity: 1;
}

.qcard .ico {
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 14px;
  background: rgba(201, 163, 106, 0.16);
  color: #161310;
  margin-bottom: 4px;
}

.qcard .ico :deep(svg) {
  width: 22px;
  height: 22px;
  display: block;
  fill: none;
  stroke: currentColor;
}

.qcard .ico :deep(svg [fill="currentColor"]) {
  fill: currentColor;
  stroke: none;
}

.qcard strong {
  display: block;
  margin-top: 10px;
  font-weight: 800;
}

.qcard small {
  color: #5e564e;
}

.links h2 {
  margin-bottom: 8px;
}

.link-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 14px;
  padding: 14px 0;
  border-top: 1px solid rgba(22, 19, 16, 0.08);
}

.link-row:first-of-type {
  border-top: 0;
  padding-top: 4px;
}

.link-meta {
  flex: 1;
  min-width: 0;
  text-align: start;
}

.link-row strong {
  display: block;
}

.link-row small {
  display: block;
  color: #8a8278;
  direction: ltr;
  unicode-bidi: isolate;
  text-align: right;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.banner {
  border-radius: 16px;
  padding: 14px 18px;
  font-weight: 800;
}

.banner--error {
  background: #fff4f4;
  color: #9a3036;
}

.skeleton-layout {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.skel-row {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
}

.skel {
  height: 110px;
  border-radius: 22px;
  background: linear-gradient(90deg, #ebe4da, #f7f2ea, #ebe4da);
  background-size: 200% 100%;
  animation: shimmer 1.2s infinite;
}

.skel--status {
  height: 96px;
  border-radius: 26px;
}

.skel--funnel {
  height: 220px;
  border-radius: 26px;
}

.skel--secondary {
  height: 140px;
  border-radius: 26px;
}

@keyframes shimmer {
  0% {
    background-position: 100% 0;
  }
  100% {
    background-position: -100% 0;
  }
}

@keyframes rise-in {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes pulse-dot {
  0%,
  100% {
    opacity: 1;
  }
  50% {
    opacity: 0.35;
  }
}

.empty {
  text-align: center;
}

.empty h2 {
  margin: 0 0 8px;
}

.empty p {
  color: #5e564e;
  margin-bottom: 18px;
}

@media (max-width: 1024px) {
  .hero-stats,
  .quick,
  .skel-row {
    grid-template-columns: 1fr 1fr;
  }
}

@media (max-width: 600px) {
  .hero-stats,
  .quick,
  .skel-row,
  .secondary-grid {
    grid-template-columns: 1fr;
  }

  .page-head {
    flex-direction: column;
    align-items: stretch;
  }

  .card {
    padding: 22px 20px;
  }
}
</style>
