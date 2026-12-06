<template>
  <div v-if="step === 4" class="wiz" style="text-align: center; padding-top: 30px">
    <div class="done-ill" style="margin-inline: auto"><MessagesIcon name="check" /></div>
    <h2>המסע פעיל!</h2>
    <p class="lead">ההודעות {{ allRecommended ? "המומלצות" : "שבחרתם" }} כבר דולקות.{{ inviteWhen ? " ההזמנה תצא ב" + inviteWhen + "." : "" }} מעכשיו אתם רק עוקבים מי ענה.</p>
    <section v-if="enabledItems.length" class="card" style="margin-top: 18px; text-align: start">
      <div v-for="it in enabledItems" :key="it.def.key" class="pf">
        <span style="font-size: 20px" aria-hidden="true">{{ it.def.ico }}</span><span class="vv">{{ it.def.name }}</span><span class="sub">{{ it.at ? ddmm(it.at) : "" }}</span>
      </div>
    </section>
    <div class="row" style="justify-content: center; gap: 10px; margin-top: 16px">
      <button class="btn btn-pri" type="button" @click="$emit('finish')">למסע ההודעות</button>
    </div>
  </div>

  <template v-else>
    <div class="wiz">
      <nav class="wiz-steps" aria-label="שלבי שליחת ההודעות">
        <button v-for="s in stepList" :key="s.n" type="button" :class="{ on: step === s.n, done: step > s.n }" :aria-current="step === s.n ? 'step' : undefined" @click="$emit('step', s.n)">
          <i>{{ s.n }}</i><span><b>{{ s.label }}</b><small>{{ s.sub }}</small></span>
        </button>
      </nav>
      <div class="sub" style="font-weight: 700; margin-bottom: 4px">שלב {{ step }} מתוך 3</div>

      <div v-show="step === 1">
        <h2>בואו נשלח לאורחים הודעות, בלי כאב ראש</h2>
        <p class="lead">לקחנו את הפרטים מהאירוע שלכם. רק תוודאו שהם נכונים.</p>
        <div class="etype" style="margin-top: 16px" role="radiogroup" aria-label="סוג האירוע">
          <button v-for="t in types" :key="t.key" type="button" role="radio" :aria-checked="etype === t.key" :class="{ on: etype === t.key }" @click="etype = t.key"><span aria-hidden="true">{{ t.ico }}</span>{{ t.label }}</button>
        </div>
        <section class="card" style="margin-top: 14px">
          <div class="pf"><span class="k">תאריך</span><span class="vv">{{ dateText || "עוד לא נקבע" }}</span><router-link class="btn btn-sm btn-soft" to="/event/details">שינוי</router-link></div>
          <div class="pf"><span class="k">שעה</span><span class="vv">{{ timeText || "—" }}</span><router-link class="btn btn-sm btn-soft" to="/event/details">שינוי</router-link></div>
          <div class="pf"><span class="k">מקום</span><span class="vv">{{ venue || "עוד לא הוזן" }}</span><router-link class="btn btn-sm btn-soft" to="/event/details">שינוי</router-link></div>
          <div class="pf"><span class="k">אורחים</span><span class="vv">{{ guestsLine }}</span><router-link class="btn btn-sm btn-soft" to="/event/guests">לרשימה</router-link></div>
        </section>
        <div class="note" style="margin-top: 10px"><MessagesIcon name="spark" /> את ההודעות שולח מספר SnapShare רשמי ומאומת. אין צורך לחבר את הוואטסאפ שלכם.</div>
      </div>

      <div v-show="step === 2">
        <h2>הנה מה שמומלץ {{ typeNoun }}</h2>
        <p class="lead">ההודעות המומלצות כבר מסומנות, ויופעלו ישר אחרי ההגדרה. אפשר להוריד או להוסיף, ולשנות הכל גם אחר כך.</p>
        <div style="margin-top: 14px">
          <div v-for="it in items" :key="it.def.key" class="pick-msg" :class="{ on: picks[it.def.key] }" role="checkbox" tabindex="0" :aria-checked="picks[it.def.key] ? 'true' : 'false'" @click="togglePick(it.def.key)" @keydown.enter.prevent="togglePick(it.def.key)" @keydown.space.prevent="togglePick(it.def.key)">
            <span class="ico" aria-hidden="true">{{ it.def.ico }}</span>
            <span class="grow">
              <b>{{ it.def.name }} <span v-if="it.def.recommended" class="chip c-ok">מומלץ</span></b>
              <small>{{ rel(it.automation.offset_days) }} · {{ audLabel(it) }}{{ !it.def.recommended && it.def.why ? " · " + it.def.why : "" }}</small>
            </span>
            <span class="check" :class="{ on: picks[it.def.key] }"><MessagesIcon v-if="picks[it.def.key]" name="check" /></span>
          </div>
        </div>
        <div v-if="pickMissing > 0" class="card warn-card" style="margin-top: 14px">
          <b>{{ missingTitle(pickMissing) }} במכסה</b>
          <p class="sub">מי שיקבל גם תזכורת יגיע ל-{{ pickCounts.withNudge }} מתוך {{ perGuestN }}, ולא יקבל את {{ lastPicked ? "הודעת \"" + lastPicked + "\"" : "ההודעה האחרונה" }}.</p>
          <button class="btn btn-pri btn-sm" type="button" style="margin-top: 8px" @click="$emit('topup')">הוספת {{ topupCount }} הודעות לכל אורח · מחיר לדוגמה</button>
        </div>
      </div>

      <div v-show="step === 3">
        <h2>ככה תיראה ההזמנה</h2>
        <p class="lead">אחרי "מגיע/ה" הבוט שואל כמה מגיעים, כמה ילדים, כמה צמחוניים וטבעוניים, ואם יש אלרגיות. התשובות נכנסות לרשימה לבד.</p>
        <div class="cols" style="margin-top: 14px">
          <div class="stack">
            <section class="card">
              <div class="row">
                <span class="tl-ico" aria-hidden="true">💌</span>
                <div class="grow"><b>ההזמנה יוצאת ל-{{ inviteReach }} אורחים</b><div class="sub"><b>{{ inviteParts.rel }}</b><template v-if="inviteParts.rest"> · {{ inviteParts.rest }}</template></div></div>
              </div>
              <div class="divider"></div>
              <div v-if="rsvp" class="q-list">
                <div v-for="q in questions" :key="q.k" class="q">
                  <div class="grow">{{ q.t }}<small>{{ q.s }}</small></div>
                  <MessagesToggleSwitch :model-value="!!rsvp[q.k]" :label="q.t" @update:model-value="rsvp[q.k] = $event" />
                </div>
              </div>
            </section>
            <MessagesChannelCard @exceptions="$emit('exceptions')" />
            <div v-if="testOpen" class="row" style="gap: 8px">
              <input v-model="testPhone" class="input grow" type="tel" inputmode="tel" placeholder="05X-XXXXXXX" aria-label="הטלפון שלכם לבדיקה" />
              <button class="btn btn-dark" type="button" :disabled="testing || !testPhone" @click="sendTest">שליחה</button>
            </div>
            <button v-else class="btn btn-ghost btn-block" type="button" @click="testOpen = true"><MessagesIcon name="send" /> שליחת בדיקה לטלפון שלי</button>
          </div>
          <div>
            <div v-if="smsEnabled" class="seg" style="justify-content: center; margin-bottom: 10px">
              <button type="button" :class="{ on: preview === 'wa' }" @click="preview = 'wa'">{{ waName }} · וואטסאפ</button>
              <button type="button" :class="{ on: preview === 'sms' }" @click="preview = 'sms'">{{ smsName }} · SMS</button>
            </div>
            <MessagesPhonePreview
              :header="inviteTpl ? inviteTpl.header : ''"
              :body="inviteTpl ? inviteTpl.body : ''"
              :footer="inviteTpl ? inviteTpl.footer : ''"
              :buttons="inviteTpl ? inviteTpl.buttons.map((b) => b.text) : []"
              :vars="previewVars"
              :channel="smsEnabled && preview === 'sms' ? 'sms' : 'whatsapp'"
              :sender="sender"
              :bot="true"
              sms-link="snapshare-live.com/r/…"
            />
          </div>
        </div>
      </div>
    </div>

    <div class="bbar">
      <div class="grow">
        <template v-if="step === 1">
          <small>הכל נכון?</small><b>נבנה לכם מסע הודעות {{ typeNoun }}</b>
        </template>
        <template v-else-if="step === 2">
          <small>{{ pickedCount }} הודעות במסע · {{ pickMissing > 0 ? pickCounts.withNudge + " מתוך " + perGuestN + " למי שצריך תזכורת" : pickCounts.base + " מתוך " + perGuestN + " הודעות לאורח" }}</small>
          <b>{{ pickMissing > 0 ? "כדאי להוסיף הודעות" : "המומלצות יופעלו אחרי השלב הבא" }}</b>
        </template>
        <template v-else>
          <small>ההודעות {{ allRecommended ? "המומלצות" : "שבחרתם" }} יופעלו עכשיו. אפשר לשנות הכל גם אחר כך.</small>
          <b>{{ picks.rsvp_invite && inviteWhen ? "ההזמנה תצא ב" + inviteWhen : pickedCount + " הודעות במסע" }}</b>
        </template>
      </div>
      <button v-if="step > 1" class="btn btn-ghost" type="button" @click="$emit('step', step - 1)">חזרה</button>
      <button v-if="step < 3" class="btn btn-pri" type="button" @click="$emit('step', step + 1)">המשך <MessagesIcon name="chev" /></button>
      <button v-else class="btn btn-pri" type="button" :disabled="activating" @click="activate"><MessagesIcon name="check" /> הפעלת המסע</button>
    </div>
  </template>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesToggleSwitch from "./MessagesToggleSwitch.vue";
import MessagesChannelCard from "./MessagesChannelCard.vue";
import MessagesPhonePreview from "./MessagesPhonePreview.vue";
import { eventIso, gm, guestChannel, guests, journeyItems, perGuestLimit, refresh, sampleVars, saveSettings } from "@/helpers/messaging/store";
import { smsChannelEnabled } from "@/helpers/messaging/channels";
import {
  AUDIENCE_LABEL,
  ddmm,
  ddmmyyyy,
  EVENT_TYPES,
  eventTypeKey,
  hhmm,
  JourneyItem,
  matchGuests,
  missingTitleFor,
  perGuest,
  relText,
  weekday,
  whenParts,
} from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AudienceGuest, MessagingTemplate, RsvpConfig } from "@/helpers/messaging/types";

type QKey = "ask_party_size" | "ask_kids" | "ask_diet" | "ask_meal" | "ask_allergies" | "ask_shuttle";

export default defineComponent({
  name: "MessagesSetupWizard",
  components: { MessagesIcon, MessagesToggleSwitch, MessagesChannelCard, MessagesPhonePreview },
  props: { step: { type: Number, default: 1 } },
  emits: ["step", "finish", "topup", "exceptions"],
  data() {
    return {
      etype: eventTypeKey(gm.overview?.event_type),
      picks: {} as Record<string, boolean>,
      rsvp: null as RsvpConfig | null,
      preview: "wa" as "wa" | "sms",
      testOpen: false,
      testPhone: "",
      testing: false,
      activating: false,
    };
  },
  computed: {
    stepList(): { n: number; label: string; sub: string }[] {
      return [
        { n: 1, label: "פרטי האירוע", sub: "תאריך, מקום ואורחים" },
        { n: 2, label: "ההודעות", sub: "מה יישלח ומתי" },
        { n: 3, label: "איך שולחים", sub: "ערוץ ותצוגה" },
      ];
    },
    types(): { key: string; ico: string; label: string; noun: string }[] {
      return EVENT_TYPES;
    },
    typeNoun(): string {
      return EVENT_TYPES.find((t) => t.key === this.etype)?.noun || "לאירוע";
    },
    at(): Date | null {
      const iso = eventIso();
      return iso ? new Date(iso) : null;
    },
    dateText(): string {
      return this.at ? `${weekday(this.at)}, ${ddmmyyyy(this.at)}` : "";
    },
    timeText(): string {
      return gm.overview?.event.vars?.event_time || (this.at ? hhmm(this.at) : "");
    },
    venue(): string {
      return gm.overview?.event.vars?.venue_name || "";
    },
    guestsLine(): string {
      const g = gm.overview?.guests;
      return g ? `${g.total} הזמנות · ${g.with_phone} עם טלפון` : "";
    },
    items(): JourneyItem[] {
      return journeyItems();
    },
    perGuestN(): number {
      return perGuestLimit();
    },
    topupCount(): number {
      return gm.overview?.quota.pricing.topup.per_guest || 2;
    },
    pickCounts(): { base: number; withNudge: number } {
      return perGuest(this.items.map((i) => ({ audience: i.audience, on: !!this.picks[i.def.key] })));
    },
    pickMissing(): number {
      return Math.max(0, this.pickCounts.withNudge - this.perGuestN);
    },
    pickedCount(): number {
      return this.items.filter((i) => this.picks[i.def.key]).length;
    },
    lastPicked(): string {
      const on = this.items.filter((i) => this.picks[i.def.key]);
      return on.length ? on[on.length - 1].def.name : "";
    },
    allRecommended(): boolean {
      return this.items.every((i) => !!this.picks[i.def.key] === i.def.recommended);
    },
    enabledItems(): JourneyItem[] {
      return this.items.filter((i) => i.state !== "off");
    },
    invite(): JourneyItem | null {
      return this.items.find((i) => i.def.key === "rsvp_invite") || null;
    },
    inviteTpl(): MessagingTemplate | null {
      return gm.templates.find((t) => t.key === "rsvp_invite" && t.is_system) || gm.templates.find((t) => t.key === "rsvp_invite") || null;
    },
    inviteParts(): { rel: string; rest: string } {
      return whenParts(this.invite?.at || null, this.invite ? this.invite.automation.offset_days : null);
    },
    inviteWhen(): string {
      const at = this.invite?.at;
      return at ? `${weekday(at)} ${ddmm(at)} ב-${hhmm(at)}` : "";
    },
    inviteReach(): number {
      return matchGuests(guests(), { statuses: [0, 1, 2, 3] }).length;
    },
    waGuest(): AudienceGuest | null {
      return guests().find((g) => guestChannel(g) === "whatsapp") || null;
    },
    smsGuest(): AudienceGuest | null {
      return guests().find((g) => guestChannel(g) === "sms") || null;
    },
    waName(): string {
      return (this.waGuest?.full_name || "דנה").split(" ")[0];
    },
    smsName(): string {
      return (this.smsGuest?.full_name || "דוד").split(" ")[0];
    },
    smsEnabled(): boolean {
      return smsChannelEnabled();
    },
    previewVars(): Record<string, string> {
      return sampleVars(this.preview === "sms" ? this.smsName : this.waName);
    },
    sender(): string {
      return `${sampleVars().couple_names || gm.overview?.event.name || ""} · SnapShare`;
    },
    questions(): { k: QKey; t: string; s: string }[] {
      const c = this.rsvp;
      return [
        { k: "ask_party_size", t: "כמה מגיעים?", s: `עד ${c?.max_party_size || 6} לאורח` },
        { k: "ask_kids", t: "ילדים", s: `כמה ילדים (${c?.kids_age_text || "עד גיל 12"}) מתוך המגיעים` },
        { k: "ask_diet", t: "צמחוני / טבעוני", s: "כמה צמחוניים וכמה טבעוניים" },
        { k: "ask_meal", t: "בחירת מנה (שאלון ישן)", s: (c?.meals || []).join(" · ") },
        { k: "ask_allergies", t: "אלרגיות ורגישויות", s: "נשאל רק אם יש" },
        { k: "ask_shuttle", t: "הסעה", s: "כן / לא + כמה מקומות" },
      ];
    },
  },
  created() {
    const picks: Record<string, boolean> = {};
    this.items.forEach((i) => (picks[i.def.key] = i.def.recommended));
    this.picks = picks;
    const cfg = gm.overview?.settings.rsvp_config;
    this.rsvp = cfg ? JSON.parse(JSON.stringify(cfg)) : null;
    try {
      this.testPhone = localStorage.getItem("snapshare.gm.testPhone") || "";
    } catch {
      this.testPhone = "";
    }
  },
  methods: {
    ddmm(d: Date) {
      return ddmm(d);
    },
    rel(off: number) {
      return relText(off);
    },
    audLabel(it: JourneyItem) {
      return AUDIENCE_LABEL[it.audience];
    },
    missingTitle(n: number) {
      return missingTitleFor(n);
    },
    togglePick(key: string) {
      this.picks = { ...this.picks, [key]: !this.picks[key] };
    },
    async sendTest() {
      this.testing = true;
      try {
        localStorage.setItem("snapshare.gm.testPhone", this.testPhone);
      } catch {
        /* private mode */
      }
      try {
        await messagingApi.testSend(gm.eventId, { phone: this.testPhone, template_key: "rsvp_invite" });
        notify({ type: "success", text: "נשלחה הודעת בדיקה לטלפון שלכם" });
        this.testOpen = false;
      } catch (e) {
        notify({ type: "error", text: msgError(e, "שליחת הבדיקה נכשלה") });
      } finally {
        this.testing = false;
      }
    },
    async activate() {
      this.activating = true;
      try {
        if (this.rsvp && JSON.stringify(this.rsvp) !== JSON.stringify(gm.overview?.settings.rsvp_config)) await saveSettings({ rsvp_config: this.rsvp });
        const keys = Object.keys(this.picks).filter((k) => this.picks[k]);
        const r = await messagingApi.completeSetup(gm.eventId, keys);
        await refresh(["overview", "automations", "queue"]);
        if (r.failed?.length) notify({ type: "warn", text: `${r.failed.length} הודעות לא הופעלו, כי המועד שלהן כבר עבר`, duration: 6000 });
        this.$emit("step", 4);
      } catch (e) {
        notify({ type: "error", text: msgError(e, "לא הצלחנו להפעיל את המסע") });
      } finally {
        this.activating = false;
      }
    },
  },
});
</script>
