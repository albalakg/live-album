<template>
  <div class="cols">
    <div class="stack">
      <section class="hero">
        <div class="row" style="gap: 16px; align-items: center">
          <div class="ring" :style="{ '--p': answeredPct }" role="img" :aria-label="answeredPct + '% ענו'"><span>{{ answeredPct }}%<small>ענו</small></span></div>
          <div class="grow">
            <div class="sub">אישורי הגעה{{ sinceInvite !== null ? " · " + (sinceInvite === 0 ? "ההזמנה יצאה היום" : sinceInvite + " ימים מאז ההזמנה") : "" }}</div>
            <div class="big">{{ peopleComing }} <small>אורחים מגיעים</small></div>
            <div class="sub" style="margin-top: 4px">{{ st.yes }} הזמנות אישרו · {{ st.no }} לא מגיעים · {{ st.maybe }} אולי</div>
          </div>
        </div>
        <div class="split" aria-hidden="true">
          <i :style="{ flex: st.yes, background: '#2fbe6a' }"></i><i :style="{ flex: st.maybe, background: '#d9a35a' }"></i><i :style="{ flex: st.no, background: '#e0646e' }"></i><i :style="{ flex: st.pending, background: 'rgba(255,255,255,.18)' }"></i>
        </div>
        <div class="legend" style="color: #e9e1d6">
          <span><i style="background: #2fbe6a"></i>מגיעים {{ st.yes }}</span><span><i style="background: #d9a35a"></i>אולי {{ st.maybe }}</span><span><i style="background: #e0646e"></i>לא מגיעים {{ st.no }}</span><span><i style="background: rgba(255, 255, 255, 0.3)"></i>עוד לא ענו {{ st.pending }}</span>
        </div>
      </section>

      <section v-if="missing > 0" class="card warn-card">
        <div class="row" style="align-items: flex-start; gap: 10px">
          <span class="ic-warn"><MessagesIcon name="alert" /></span>
          <div class="grow">
            <b>{{ missingTitle }} במכסה</b>
            <p class="sub">ל-{{ st.pending }} שעוד לא ענו, התזכורת עוברת את {{ perGuestN }} ההודעות שבחבילה. בלי תוספת הם לא יקבלו את {{ lastName ? "הודעת \"" + lastName + "\"" : "ההודעה האחרונה" }}.</p>
            <button class="btn btn-pri btn-sm" type="button" style="margin-top: 10px" @click="$emit('topup')">הוספת {{ topupCount }} הודעות לכל אורח · מחיר לדוגמה</button>
          </div>
        </div>
      </section>

      <section v-if="next" class="card next-card">
        <div class="cal" aria-hidden="true"><b>{{ cal.month }}</b><span>{{ cal.day }}</span></div>
        <div class="grow">
          <div class="sub">{{ nextIn }}</div>
          <b>{{ nextTitle }}</b>
          <div class="sub">{{ nextSub }}</div>
        </div>
        <button class="btn btn-ghost btn-sm" type="button" :aria-label="'עריכת ' + next.def.name" @click="$emit('edit', next.def.key)"><MessagesIcon name="edit" /><span class="hide-m">עריכה</span></button>
      </section>

      <section class="card">
        <div class="row between">
          <div>
            <div class="h2">צריך את תשומת הלב שלכם</div>
            <div class="sub">רק תשובות שה-AI לא היה בטוח בהן.{{ autoTotal ? " " + autoTotal + " עודכנו לבד." : "" }}</div>
          </div>
          <span v-if="attention.length" class="dot-count">{{ attention.length }}</span>
        </div>
        <div v-if="attention.length" style="margin-top: 12px"><MessagesAttentionCard :item="attention[0]" /></div>
        <p v-else class="empty">אין תגובות שמחכות לכם 🎉</p>
        <button v-if="attention.length" class="btn btn-soft btn-block" type="button" style="margin-top: 10px" @click="$emit('go', 'inbox', 'need')">ל-{{ attention.length }} התגובות שמחכות <MessagesIcon name="chev" /></button>
      </section>

      <section class="card">
        <div class="row between wrap" style="gap: 8px">
          <div>
            <div class="h2">{{ autoToday.length ? "עודכן לבד היום" : "עדכונים אוטומטיים" }}</div>
            <div class="sub">כשה-AI בטוח, הרשימה מתעדכנת לבד. אפשר לבטל.</div>
          </div>
        </div>
        <MessagesAutoRow v-if="autoFirst" :item="autoFirst" />
        <p v-else class="empty">עוד אין עדכונים אוטומטיים.</p>
        <button v-if="autoTotal" class="btn btn-soft btn-block" type="button" style="margin-top: 10px" @click="$emit('go', 'inbox', 'auto')">ליומן {{ autoTotal }} העדכונים <MessagesIcon name="chev" /></button>
      </section>

      <section class="card">
        <div class="row between wrap" style="gap: 8px">
          <div><div class="h2">עוד לא ענו · {{ pendingTotal }}</div><div class="sub">לחיצה אחת שולחת תזכורת אישית, באותו ערוץ</div></div>
          <button class="btn btn-wa btn-sm" type="button" :disabled="!pendingTotal" @click="$emit('resend')"><MessagesIcon name="send" /> תזכורת לכולם עכשיו</button>
        </div>
        <MessagesPendingFilters v-model="filter" style="margin-top: 12px" />
        <MessagesPendingRows :rows="rows.slice(0, 6)" style="margin-top: 6px" @exceptions="$emit('exceptions')" />
        <button v-if="rows.length > 6" class="btn btn-soft btn-block" type="button" style="margin-top: 8px" @click="$emit('go', 'pending', filter)">לכל הרשימה <MessagesIcon name="chev" /></button>
      </section>
    </div>

    <div class="stack">
      <section class="card">
        <div class="h2">ההזמנה · הגיעה לכולם?</div>
        <template v-if="funnel.sent">
          <div class="funnel">
            <div v-for="r in funnelRows" :key="r.label" class="f-row">
              <span>{{ r.label }}</span>
              <div class="bar"><i :style="{ width: r.pct + '%' }"></i></div>
              <b>{{ r.value }}<small>{{ r.pct }}%</small></b>
            </div>
          </div>
          <div class="ch-split">
            <span><MessagesIcon name="wa" /> {{ smsEnabled ? funnel.sent - funnel.sms : funnel.sent }} בוואטסאפ</span>
            <span v-if="smsEnabled && funnel.sms"><MessagesIcon name="sms" /> {{ funnel.sms }} מסרונים</span>
          </div>
          <div v-if="smsEnabled && funnel.sms" class="note" style="margin-top: 8px">אישור קריאה רק בוואטסאפ. {{ funnel.sms }} הודעות מסרון נמסרו, בלי אישור קריאה.</div>
          <div v-if="funnel.failed" class="row" style="margin-top: 12px; gap: 8px">
            <span class="chip c-bad"><MessagesIcon name="alert" /> {{ funnel.failed }} מספרים לא קיבלו</span>
            <button class="btn btn-sm btn-ghost" type="button" @click="$emit('go', 'pending', 'failed')">לתיקון</button>
          </div>
        </template>
        <p v-else class="sub" style="margin-top: 8px">ההזמנה עוד לא יצאה. ברגע שתצא, תראו כאן מי קיבל, מי קרא ומי ענה.</p>
        <div v-if="answersLine" class="note" style="margin-top: 10px"><MessagesIcon name="wa" /> {{ answersLine }}</div>
      </section>

      <section class="card">
        <div class="h2">מה המגיעים ענו בשאלון</div>
        <div v-if="meals && meals.meals.length" class="meals">
          <div v-for="m in meals.meals" :key="m.label" class="meal">
            <span>{{ m.label }}</span>
            <div class="bar"><i :style="{ width: (m.count / mealMax) * 100 + '%' }"></i></div>
            <b>{{ m.count }}</b>
          </div>
        </div>
        <p v-else class="sub" style="margin-top: 8px">עוד אין תשובות מהשאלון.</p>
        <div class="row wrap" style="margin-top: 12px; gap: 6px">
          <span v-if="meals && meals.allergies" class="chip c-warn">{{ meals.allergies }} עם אלרגיות</span>
          <span v-if="shuttle" class="chip">{{ shuttle }} צריכים הסעה</span>
        </div>
      </section>

      <section class="card">
        <div class="row">
          <MessagesIcon name="bell" />
          <div class="grow"><b>סיכום בוקר במייל</b><div class="sub">כל יום ב-09:00: מי אישר אתמול ומה מחכה לכם</div></div>
          <MessagesToggleSwitch :model-value="digest" label="סיכום בוקר במייל" @update:model-value="setDigest" />
        </div>
      </section>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesToggleSwitch from "./MessagesToggleSwitch.vue";
import MessagesAttentionCard from "./MessagesAttentionCard.vue";
import MessagesAutoRow from "./MessagesAutoRow.vue";
import MessagesPendingRows from "./MessagesPendingRows.vue";
import MessagesPendingFilters from "./MessagesPendingFilters.vue";
import { gm, guestChannel, journeyItems, pendingGuests, PendingFilter, pendingSorted, perGuestLimit, quotaItems, quotaMissing, saveSettings } from "@/helpers/messaging/store";
import { smsChannelEnabled } from "@/helpers/messaging/channels";
import { calParts, daysUntil, ddmm, hhmm, JourneyItem, matchGuests, missingTitleFor, weekday } from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AttentionItem, AudienceGuest, AutoUpdate, CatererReport } from "@/helpers/messaging/types";

export default defineComponent({
  name: "MessagesTrackStage",
  components: { MessagesIcon, MessagesToggleSwitch, MessagesAttentionCard, MessagesAutoRow, MessagesPendingRows, MessagesPendingFilters },
  emits: ["edit", "topup", "resend", "go", "exceptions"],
  data() {
    return { filter: "all" as PendingFilter, meals: null as CatererReport | null };
  },
  computed: {
    st(): { yes: number; no: number; maybe: number; pending: number } {
      const b = gm.overview?.guests.by_status || {};
      return { yes: b["1"] || 0, no: b["2"] || 0, maybe: b["3"] || 0, pending: b["0"] || 0 };
    },
    answeredPct(): number {
      const s = this.st;
      const total = s.yes + s.no + s.maybe + s.pending;
      return total ? Math.round(((s.yes + s.no + s.maybe) / total) * 100) : 0;
    },
    peopleComing(): number {
      return gm.overview?.guests.people_by_status?.["1"] || 0;
    },
    items(): JourneyItem[] {
      return journeyItems();
    },
    invite(): JourneyItem | null {
      return this.items.find((i) => i.def.key === "rsvp_invite") || null;
    },
    sinceInvite(): number | null {
      const at = this.invite?.send?.started_at;
      if (!at) return null;
      return Math.max(0, Math.floor((Date.now() - Date.parse(at)) / 86400000));
    },
    missing(): number {
      return quotaMissing(this.items);
    },
    missingTitle(): string {
      return missingTitleFor(this.missing);
    },
    perGuestN(): number {
      return perGuestLimit();
    },
    lastName(): string {
      const on = quotaItems(this.items).filter((i) => i.on);
      return on.length ? on[on.length - 1].name : "";
    },
    topupCount(): number {
      return gm.overview?.quota.pricing.topup.per_guest || 2;
    },
    next(): JourneyItem | null {
      return this.items.find((i) => i.next) || null;
    },
    cal(): { month: string; day: string } {
      return this.next?.at ? calParts(this.next.at) : { month: "", day: "" };
    },
    nextIn(): string {
      const d = daysUntil(this.next?.at || null);
      if (d === null) return "";
      return d <= 0 ? "יוצא לבד היום" : d === 1 ? "יוצא לבד מחר" : `יוצא לבד בעוד ${d} ימים`;
    },
    nextReach(): AudienceGuest[] {
      const n = this.next;
      if (!n) return [];
      return matchGuests(gm.audience?.guests || [], n.automation.segment);
    },
    nextTitle(): string {
      const n = this.next;
      if (!n) return "";
      return n.def.key === "rsvp_nudge" ? `תזכורת ל-${this.nextReach.length} שעוד לא ענו` : `${n.def.name} · ${this.nextReach.length} אורחים`;
    },
    nextSub(): string {
      const n = this.next;
      if (!n || !n.at) return "";
      const parts = [`${weekday(n.at).replace("יום ", "")} ${ddmm(n.at)} ב-${hhmm(n.at)}.`];
      if (n.def.hint) parts.push(n.def.hint + ".");
      if (smsChannelEnabled()) {
        const sms = this.nextReach.filter((g) => guestChannel(g) === "sms").length;
        if (sms && (gm.overview?.settings.default_channel || "whatsapp") !== "sms") parts.push(sms === 1 ? "אורח אחד יקבל במסרון." : `${sms} אורחים יקבלו במסרון.`);
      }
      return parts.join(" ");
    },
    attention(): AttentionItem[] {
      return gm.attention;
    },
    autoTotal(): number {
      return gm.autoLog?.total || 0;
    },
    autoToday(): AutoUpdate[] {
      const today = new Date().toDateString();
      return (gm.autoLog?.items || []).filter((i) => i.at && new Date(i.at).toDateString() === today);
    },
    autoFirst(): AutoUpdate | null {
      return this.autoToday[0] || gm.autoLog?.items[0] || null;
    },
    pendingTotal(): number {
      return pendingGuests().length;
    },
    rows(): AudienceGuest[] {
      return pendingSorted(this.filter);
    },
    smsEnabled(): boolean {
      return smsChannelEnabled();
    },
    funnel(): { sent: number; delivered: number; read: number; replied: number; failed: number; sms: number } {
      const c = this.invite?.send?.counts;
      if (c && c.sent) return { sent: c.sent, delivered: c.delivered, read: c.read, replied: c.replied, failed: c.failed, sms: c.sms };
      const f = gm.overview?.funnel;
      return f ? { ...f } : { sent: 0, delivered: 0, read: 0, replied: 0, failed: 0, sms: 0 };
    },
    funnelRows(): { label: string; value: number; pct: number }[] {
      const f = this.funnel;
      const pct = (v: number) => (f.sent ? Math.round((v / f.sent) * 100) : 0);
      return [
        { label: "נשלחה", value: f.sent, pct: 100 },
        { label: "נמסרה", value: f.delivered, pct: pct(f.delivered) },
        { label: "נקראה", value: f.read, pct: pct(f.read) },
        { label: "ענו", value: f.replied, pct: pct(f.replied) },
      ];
    },
    answersLine(): string {
      const a = gm.overview?.channels?.answers || {};
      const parts: string[] = [];
      if (a.whatsapp) parts.push(`${a.whatsapp} ענו בוואטסאפ`);
      if (a.web) parts.push(`${a.web} בקישור`);
      if (smsChannelEnabled() && a.sms) parts.push(`${a.sms} במסרון`);
      return parts.join(" · ");
    },
    mealMax(): number {
      return Math.max(1, ...(this.meals?.meals || []).map((m) => m.count));
    },
    shuttle(): number {
      return (gm.audience?.guests || []).filter((g) => g.status === 1 && g.answers?.shuttle).reduce((n, g) => n + Math.max(1, g.party_size || 1), 0);
    },
    digest(): boolean {
      return gm.overview?.settings.daily_digest_enabled !== false;
    },
  },
  async created() {
    try {
      this.meals = await messagingApi.caterer(gm.eventId);
    } catch {
      this.meals = null;
    }
  },
  methods: {
    async setDigest(v: boolean) {
      try {
        await saveSettings({ daily_digest_enabled: v });
        notify({ type: "success", text: v ? "סיכום הבוקר הופעל" : "סיכום הבוקר כובה" });
      } catch (e) {
        notify({ type: "error", text: msgError(e, "השמירה נכשלה") });
      }
    },
  },
});
</script>
