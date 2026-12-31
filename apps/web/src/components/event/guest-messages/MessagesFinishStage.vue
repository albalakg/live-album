<template>
  <section class="finish-hero">
    <div class="sub">הרשימה הסופית · נכון ל-{{ today }}</div>
    <div class="big" style="margin-top: 4px">{{ peopleComing }} <small style="color: rgba(255, 255, 255, 0.92)">אורחים מגיעים</small></div>
    <div class="row wrap" style="margin-top: 10px; gap: 6px">
      <span class="chip hero-chip">{{ st.yes }} הזמנות אישרו</span>
      <span class="chip hero-chip">{{ st.no }} לא מגיעים</span>
      <span class="chip hero-chip">{{ st.pending }} לא ענו אף פעם</span>
    </div>
  </section>
  <div class="cols eq" style="margin-top: 14px">
    <div>
      <div class="tl-phase nodot" style="margin: 4px 0 10px">לפני האירוע</div>
      <div class="check-list">
        <div class="cl" :class="{ ok: rsvpDone }">
          <span class="num"><MessagesIcon v-if="rsvpDone" name="check" /><template v-else>1</template></span>
          <div class="grow">
            <b>{{ rsvpDone ? "אישורי ההגעה הסתיימו" : "אישורי הגעה" }}</b>
            <p v-if="rsvpDone">אורח שיענה מעכשיו עדיין יתעדכן ברשימה, ותקבלו על זה התראה.</p>
            <p v-else>עוד {{ st.pending }} הזמנות לא ענו.</p>
            <div v-if="!rsvpDone" class="acts"><button class="btn btn-ghost btn-sm" type="button" @click="$emit('go', 'pending', 'all')"><MessagesIcon name="users" /> למי שלא ענה</button></div>
          </div>
        </div>
        <div class="cl" :class="{ ok: unseated === 0 && st.yes > 0 }">
          <span class="num"><MessagesIcon v-if="unseated === 0 && st.yes > 0" name="check" /><template v-else>2</template></span>
          <div class="grow">
            <b>העברה להושבה</b>
            <p>כל {{ peopleComing }} המגיעים כבר נמצאים בסידור ההושבה.{{ unseated ? " " + unseated + " עוד בלי שולחן." : "" }}</p>
            <div class="acts">
              <router-link class="btn btn-dark btn-sm" to="/event/seating"><MessagesIcon name="table" /> לסידור ההושבה</router-link>
              <router-link v-if="unseated" class="btn btn-ghost btn-sm" to="/event/seating"><MessagesIcon name="spark" /> לשבץ את ה-{{ unseated }} עם AI</router-link>
            </div>
          </div>
        </div>
        <div class="cl">
          <span class="num">3</span>
          <div class="grow">
            <b>דוח מנות לקייטרינג</b>
            <p>{{ mealsLine }}</p>
            <div class="acts">
              <button class="btn btn-ghost btn-sm" type="button" :disabled="downloading" @click="downloadMeals"><MessagesIcon name="download" /> הורדה ל-Excel</button>
              <button class="btn btn-dark btn-sm" type="button" @click="$emit('caterer')"><MessagesIcon name="wa" /> שליחה לקייטרינג</button>
            </div>
          </div>
        </div>
        <div class="cl" :class="{ ok: dayOfReady }">
          <span class="num"><MessagesIcon v-if="dayOfReady" name="check" /><template v-else>4</template></span>
          <div class="grow">
            <b>{{ dayOfReady ? "הודעות יום האירוע מוכנות" : "הודעות יום האירוע" }}</b>
            <p>{{ dayOfLine }}</p>
          </div>
        </div>
      </div>
    </div>
    <div>
      <div class="tl-phase nodot" style="margin: 4px 0 10px">אחרי האירוע</div>
      <div class="check-list">
        <div class="cl">
          <span class="num" aria-hidden="true">💛</span>
          <div class="grow">
            <b>תודה + כל התמונות</b>
            <p>{{ thanksLine }}</p>
            <div class="acts">
              <button class="btn btn-ghost btn-sm" type="button" @click="$emit('edit', 'thank_you_gallery')"><MessagesIcon name="eye" /> צפייה ועריכה</button>
              <button v-if="thanks && thanks.state !== 'sent'" class="btn btn-ghost btn-sm" type="button" :disabled="busy" @click="toggleDeclined"><MessagesIcon name="users" /> {{ thanksIncludesDeclined ? "רק למי שהגיע" : "להוסיף גם את מי שלא הגיע" }}</button>
            </div>
          </div>
        </div>
        <div v-if="giftLinkAvailable" class="cl">
          <span class="num" aria-hidden="true">🎁</span>
          <div class="grow">
            <b>קישור למתנה למי שלא הגיע</b>
            <p>הצעה: הודעה עדינה ל-{{ st.no }} שלא הגיעו, עם קישור Bit או PayBox.</p>
            <div class="acts"><button class="btn btn-ghost btn-sm" type="button" @click="$emit('compose', 'gift_link')"><MessagesIcon name="plus" /> להוסיף למסע</button></div>
          </div>
        </div>
      </div>
      <section class="card" style="margin-top: 12px">
        <div class="h2">הסיכום שלכם</div>
        <div class="stat-grid" style="grid-template-columns: 1fr 1fr; margin-top: 10px">
          <div class="stat"><b>{{ sentTotal.toLocaleString("he-IL") }}</b><span>הודעות יצאו</span></div>
          <div class="stat"><b>{{ avgPerGuest }} מתוך {{ perGuestN }}</b><span>הודעות לאורח בממוצע</span></div>
          <div class="stat"><b>{{ selfServePct === null ? "—" : selfServePct + "%" }}</b><span>ענו בלי שהתקשרתם</span></div>
          <div class="stat"><b>חינם</b><span>כל התשובות לבוט</span></div>
        </div>
        <button class="btn btn-ghost btn-block" type="button" style="margin-top: 12px" :disabled="downloading" @click="downloadGuests"><MessagesIcon name="download" /> הורדת רשימת האורחים המלאה</button>
      </section>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import { allSends, downloadCatererFile, eventIso, gm, guests, journeyItems, perGuestLimit, refresh } from "@/helpers/messaging/store";
import { daysUntil, ddmm, ddmmyyyy, downloadBlob, hhmm, JourneyItem, matchGuests, weekday } from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { guestsApi } from "@/helpers/seating/api";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { CatererReport } from "@/helpers/messaging/types";

export default defineComponent({
  name: "MessagesFinishStage",
  components: { MessagesIcon },
  emits: ["go", "caterer", "edit", "compose"],
  data() {
    return { meals: null as CatererReport | null, downloading: false, busy: false };
  },
  computed: {
    today(): string {
      return ddmmyyyy(new Date());
    },
    st(): { yes: number; no: number; maybe: number; pending: number } {
      const b = gm.overview?.guests.by_status || {};
      return { yes: b["1"] || 0, no: b["2"] || 0, maybe: b["3"] || 0, pending: b["0"] || 0 };
    },
    peopleComing(): number {
      return gm.overview?.guests.people_by_status?.["1"] || 0;
    },
    items(): JourneyItem[] {
      return journeyItems();
    },
    giftLinkAvailable(): boolean {
      return Boolean(gm.overview?.event.vars?.gift_link);
    },
    rsvpDone(): boolean {
      const d = daysUntil(eventIso());
      return this.st.pending + this.st.maybe === 0 || (d !== null && d <= 7);
    },
    unseated(): number {
      return guests().filter((g) => g.status === 1 && !g.table_label).length;
    },
    mealsLine(): string {
      const m = this.meals;
      if (!m || !m.meals.length) return "עוד אין מנות שנבחרו.";
      return m.meals.map((x) => `${x.label} ${x.count}`).join(" · ") + (m.allergies ? ` · ${m.allergies} עם אלרגיות` : "");
    },
    reminder(): JourneyItem | null {
      return this.items.find((i) => i.def.key === "reminder_pre_event") || null;
    },
    table(): JourneyItem | null {
      return this.items.find((i) => i.def.key === "table_assignment") || null;
    },
    thanks(): JourneyItem | null {
      return this.items.find((i) => i.def.key === "thank_you_gallery") || null;
    },
    dayOfReady(): boolean {
      return !!this.reminder && this.reminder.state !== "off" && !!this.table && this.table.state !== "off";
    },
    dayOfLine(): string {
      const parts: string[] = [];
      if (this.reminder) parts.push(this.reminder.state === "off" ? "יום לפני: כבויה" : `יום לפני: ${this.reminder.reach} הזמנות`);
      if (this.table) {
        if (this.table.state === "off") parts.push("השולחן שלך: כבויה");
        else parts.push(`השולחן שלך: ${this.table.reach}` + (this.unseated ? ` (${this.unseated} עוד בלי שולחן, יקבלו כשישובצו)` : ""));
      }
      return parts.join(" · ");
    },
    thanksIncludesDeclined(): boolean {
      return !!this.thanks?.automation.segment?.statuses?.includes(2);
    },
    thanksLine(): string {
      const t = this.thanks;
      if (!t) return "";
      if (t.state === "sent") return `נשלחה ל-${t.send?.counts.sent || 0} אורחים, עם קישור לאלבום.`;
      if (t.state === "off") return "כבויה. אפשר להפעיל אותה מהתכנון.";
      const reach = matchGuests(guests(), t.automation.segment).length;
      const when = t.at ? `${weekday(t.at)} ${ddmm(t.at)} ב-${hhmm(t.at)}` : "";
      return `יוצאת לבד ${when ? "ב" + when + " " : ""}ל-${reach} ${this.thanksIncludesDeclined ? "מוזמנים" : "הזמנות שהגיעו"}, עם קישור לאלבום.`;
    },
    sentTotal(): number {
      return allSends().reduce((n, s) => n + (s.counts?.sent || 0), 0);
    },
    perGuestN(): number {
      return perGuestLimit();
    },
    avgPerGuest(): string {
      const q = gm.overview?.quota;
      if (!q || !q.guests_with_phone) return "0";
      return (Math.round((q.used / q.guests_with_phone) * 10) / 10).toString();
    },
    selfServePct(): number | null {
      const g = gm.overview?.guests;
      if (!g) return null;
      const answered = this.st.yes + this.st.no + this.st.maybe;
      if (!answered) return null;
      return Math.min(100, Math.round(((g.responded_whatsapp + g.responded_web) / answered) * 100));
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
    async downloadMeals() {
      this.downloading = true;
      try {
        await downloadCatererFile(gm.eventId, gm.overview?.event.name || "");
      } catch (e) {
        notify({ type: "error", text: msgError(e, "ההורדה נכשלה") });
      } finally {
        this.downloading = false;
      }
    },
    async downloadGuests() {
      this.downloading = true;
      try {
        const blob = await guestsApi.exportCsv(gm.eventId);
        downloadBlob(blob, `guests-${gm.eventId}.csv`);
      } catch (e) {
        notify({ type: "error", text: msgError(e, "ההורדה נכשלה") });
      } finally {
        this.downloading = false;
      }
    },
    async toggleDeclined() {
      const t = this.thanks;
      if (!t) return;
      this.busy = true;
      try {
        const statuses = this.thanksIncludesDeclined ? [1] : [1, 2];
        await messagingApi.saveAutomation(gm.eventId, t.automation.id, { segment: { ...t.automation.segment, statuses } });
        await refresh(["automations", "queue"]);
        notify({ type: "success", text: this.thanksIncludesDeclined ? "הודעת התודה תצא גם למי שלא הגיע" : "הודעת התודה תצא רק למי שהגיע" });
      } catch (e) {
        notify({ type: "error", text: msgError(e, "העדכון נכשל") });
      } finally {
        this.busy = false;
      }
    },
  },
});
</script>
