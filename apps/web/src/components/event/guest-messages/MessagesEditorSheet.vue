<template>
  <MessagesSheetFrame :title="title" :ico="ico" size="wide" @close="$emit('close')">
    <div v-if="sent" class="card" style="background: var(--cream-2); box-shadow: none; margin-bottom: 14px">
      <div class="row">
        <MessagesIcon name="lock" />
        <div class="grow">
          <b>{{ item && item.def.rsvp ? "ההזמנה" : "ההודעה" }} כבר נשלחה ל-{{ send ? send.counts.sent : 0 }} אורחים</b>
          <div class="sub">את הנוסח אי אפשר לשנות.{{ item && item.def.rsvp ? " שינוי בשאלון יחול על כל מי שעוד לא ענה." : "" }}</div>
        </div>
      </div>
    </div>
    <div class="ed-wrap">
      <div class="ed-grid">
        <div class="field">
          <label for="gm-ed-body">מה כתוב בהודעה</label>
          <textarea id="gm-ed-body" ref="body" v-model="text" class="textarea" :disabled="sent"></textarea>
          <div v-if="!sent" class="vars">
            <button v-for="v in chips" :key="v" type="button" @click="insertVar(v)">+ {{ v }}</button>
          </div>
        </div>

        <div v-if="sent" class="field">
          <span class="flabel">מתי ולמי</span>
          <div class="sentence"><MessagesIcon name="check" /> {{ sentSentence }}</div>
        </div>
        <template v-else>
          <div class="field">
            <span class="flabel">מתי לשלוח</span>
            <div v-if="isJourney" class="pick">
              <button v-for="[o, l] in offsets" :key="o" type="button" :class="{ on: o === offset }" :aria-pressed="o === offset" @click="offset = o">{{ l }}</button>
            </div>
            <div v-else class="pick">
              <button type="button" :class="{ on: !scheduleLater }" @click="scheduleLater = false">עכשיו</button>
              <button type="button" :class="{ on: scheduleLater }" @click="scheduleLater = true">בזמן אחר</button>
            </div>
            <div v-if="isJourney" class="sentence row wrap" style="gap: 8px">
              <span class="grow"><MessagesIcon name="clock" /> <b>{{ whenNow.rel }}</b><template v-if="whenNow.rest"> · {{ whenNow.rest }}</template><span v-if="inDays !== null && inDays >= 0" class="muted"> · {{ inDays === 0 ? "היום" : "בעוד " + inDays + " ימים" }}</span></span>
              <label class="sub" for="gm-ed-time">שעה</label>
              <input id="gm-ed-time" v-model="time" class="input" type="time" step="900" style="width: 116px; padding: 6px 8px" />
            </div>
            <input v-else-if="scheduleLater" v-model="scheduleAt" class="input" type="datetime-local" aria-label="מועד שליחה" />
          </div>
          <div class="field">
            <span class="flabel">למי</span>
            <div class="pick">
              <button v-for="a in audienceKeys" :key="a" type="button" :class="{ on: a === aud }" :aria-pressed="a === aud" @click="aud = a">
                {{ audLabel[a] }}<small>{{ reachOf(a) }} אורחים</small>
              </button>
              <button type="button" :class="{ on: aud === 'group' }" :aria-pressed="aud === 'group'" @click="aud = 'group'">לפי קבוצה<small>צד, משפחה, עבודה</small></button>
            </div>
            <div v-if="aud === 'group'" class="card" style="box-shadow: none; padding: 12px">
              <div class="flabel" style="margin-bottom: 6px">צד</div>
              <div class="vars">
                <button v-for="s in sideOptions" :key="s.key" type="button" :class="{ 'is-on': sides.includes(s.key) }" :aria-pressed="sides.includes(s.key)" @click="toggleIn(sides, s.key)">{{ s.label }}</button>
              </div>
              <div v-if="groups.length" class="flabel" style="margin: 10px 0 6px">קבוצות</div>
              <div class="vars">
                <button v-for="g in groups" :key="g.id" type="button" :class="{ 'is-on': groupIds.includes(g.id) }" :aria-pressed="groupIds.includes(g.id)" @click="toggleIn(groupIds, g.id)">{{ g.name }}</button>
              </div>
              <div class="sub" style="margin-top: 8px">{{ reachOf("group") }} אורחים בבחירה</div>
            </div>
            <div v-if="aud === 'picked'" class="note"><MessagesIcon name="users" /> {{ reachOf("picked") }} אורחים שבחרתם מהחיפוש</div>
            <div v-if="aud === 'pending'" class="note"><MessagesIcon name="spark" /> הרשימה מתעדכנת עד רגע השליחה. מי שיענה עד אז ייצא ממנה לבד.</div>
            <MessagesExceptionChips style="margin-top: 10px" @open="$emit('exceptions')" />
            <div v-if="smsEnabled && smsNames" class="note" style="margin-top: 8px"><MessagesIcon name="sms" /> {{ smsNames }} יקבלו את ההודעה במסרון, לפי החריג.</div>
          </div>
        </template>

        <div v-if="item && item.def.rsvp && rsvp" class="field">
          <span class="flabel">מה הבוט שואל אחרי "מגיע/ה"?</span>
          <div class="q-list">
            <div v-for="q in questions" :key="q.k" class="q">
              <div class="grow">{{ q.t }}<small>{{ q.s }}</small></div>
              <MessagesToggleSwitch :model-value="!!rsvp[q.k]" :label="q.t" @update:model-value="rsvp[q.k] = $event" />
            </div>
          </div>
          <details class="q-more">
            <summary>אפשרויות התשובה (גיל ילדים, מנות, כמה מגיעים לכל היותר)</summary>
            <div class="field" style="margin-top: 8px">
              <label class="flabel" for="gm-ed-kidsage">עד איזה גיל נחשב ילד, בניסוח השאלה</label>
              <input id="gm-ed-kidsage" v-model="rsvp.kids_age_text" class="input" maxlength="30" placeholder="עד גיל 12" style="max-width: 220px" />
            </div>
            <div class="field" style="margin-top: 8px">
              <label class="flabel" for="gm-ed-meals">המנות של השאלון הישן, מופרדות בפסיק</label>
              <input id="gm-ed-meals" v-model="mealsText" class="input" />
            </div>
            <div class="field" style="margin-top: 8px">
              <label class="flabel" for="gm-ed-max">כמה אנשים לכל היותר בהזמנה אחת</label>
              <input id="gm-ed-max" v-model.number="rsvp.max_party_size" class="input" type="number" min="1" max="30" style="width: 120px" />
            </div>
          </details>
          <div class="note"><MessagesIcon name="spark" /> התשובות לבוט לא נספרות במכסת ההודעות. אותן שאלות מופיעות גם בקישור האישי ובדף האירוע.</div>
        </div>
        <div v-if="!sent" class="note"><MessagesIcon name="shield" /> שינוי בנוסח עובר בדיקה קצרה של WhatsApp (בדרך כלל דקות). אנחנו מטפלים בזה, וההודעה תחכה עד שתאושר.</div>
      </div>

      <div class="preview-col">
        <div class="flabel" style="text-align: center; margin-bottom: 8px">תצוגה לפי אורח</div>
        <div v-if="smsEnabled" class="seg" style="justify-content: center; margin-bottom: 10px">
          <button type="button" :class="{ on: preview === 'wa' }" @click="preview = 'wa'">{{ waName }} · וואטסאפ</button>
          <button type="button" :class="{ on: preview === 'sms' }" @click="preview = 'sms'">{{ smsName }} · SMS</button>
        </div>
        <MessagesPhonePreview
          :header="header"
          :body="rawBody"
          :footer="footer"
          :buttons="buttonTexts"
          :vars="previewVars"
          :channel="smsEnabled && preview === 'sms' ? 'sms' : 'whatsapp'"
          :sender="sender"
          :bot="!!(item && item.def.rsvp)"
          sms-link="snapshare-live.com/r/…"
          :sms-link-label="item && item.def.rsvp ? 'לאשר הגעה:' : 'לפרטים:'"
        />
        <div v-if="testOpen" class="row" style="margin-top: 12px; gap: 8px">
          <input v-model="testPhone" class="input grow" type="tel" inputmode="tel" placeholder="05X-XXXXXXX" aria-label="הטלפון שלכם לבדיקה" />
          <button class="btn btn-dark" type="button" :disabled="testing || !testPhone" @click="sendTest">שליחה</button>
        </div>
        <button v-else class="btn btn-ghost btn-block" type="button" style="margin-top: 12px" @click="testOpen = true"><MessagesIcon name="send" /> שליחת בדיקה לטלפון שלי</button>
      </div>
    </div>

    <template #foot>
      <template v-if="isJourney">
        <button class="btn btn-pri" type="button" style="flex: 1" :disabled="saving" @click="save(true)"><MessagesIcon name="check" /> שמירה</button>
        <button v-if="sent" class="btn btn-ghost" type="button" @click="$emit('resend')">תזכורת למי שלא ענה</button>
        <button v-else class="btn btn-ghost" type="button" :disabled="saving" @click="sendNow">שליחה עכשיו</button>
      </template>
      <template v-else>
        <button v-if="scheduleLater" class="btn btn-pri" type="button" style="flex: 1" :disabled="saving" @click="save(true)"><MessagesIcon name="check" /> שמירה ותזמון</button>
        <button v-else class="btn btn-pri" type="button" style="flex: 1" :disabled="saving || !reach.length" @click="sendNow"><MessagesIcon name="send" /> שליחה עכשיו ל-{{ reach.length }}</button>
        <button class="btn btn-ghost" type="button" @click="$emit('close')">ביטול</button>
      </template>
    </template>
  </MessagesSheetFrame>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesSheetFrame from "./MessagesSheetFrame.vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesToggleSwitch from "./MessagesToggleSwitch.vue";
import MessagesPhonePreview from "./MessagesPhonePreview.vue";
import MessagesExceptionChips from "./MessagesExceptionChips.vue";
import { eventIso, gm, guestChannel, guests, journeyItems, refresh, sampleVars, saveSettings } from "@/helpers/messaging/store";
import { smsChannelEnabled } from "@/helpers/messaging/channels";
import {
  AUDIENCE_LABEL,
  AUDIENCE_SEGMENTS,
  AudienceKey,
  daysUntil,
  EDITOR_CHIPS,
  GIFT_EDITOR_CHIP,
  fromFriendly,
  fromIsraelInput,
  JourneyItem,
  LIBRARY,
  LibraryItem,
  matchGuests,
  OFFSETS,
  runDate,
  SIDE_LABEL,
  toFriendly,
  whenParts,
  weekday,
  ddmm,
  hhmm,
} from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { errData, msgError, toLocalInput, CONFLICT_LABEL } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AudienceGuest, MessagingSend, MessagingTemplate, RsvpConfig, Segment, TemplateButton } from "@/helpers/messaging/types";

type QKey = "ask_party_size" | "ask_kids" | "ask_diet" | "ask_meal" | "ask_allergies" | "ask_shuttle";
const TEST_PHONE_KEY = "snapshare.gm.testPhone";

export default defineComponent({
  name: "MessagesEditorSheet",
  components: { MessagesSheetFrame, MessagesIcon, MessagesToggleSwitch, MessagesPhonePreview, MessagesExceptionChips },
  props: {
    /** journey automation key, or a library template key when isNew */
    itemKey: { type: String, required: true },
    isNew: { type: Boolean, default: false },
    guestIds: { type: Array as PropType<number[]>, default: () => [] },
    /** Draft handed off from the AI assistant (server tokens like {{first_name}}). Never sent by itself. */
    initialText: { type: String, default: "" },
    initialAudience: { type: String as PropType<AudienceKey | "">, default: "" },
  },
  emits: ["close", "resend", "exceptions"],
  data() {
    return {
      text: "",
      header: "" as string | null,
      footer: "" as string | null,
      buttons: [] as TemplateButton[],
      offset: 0,
      time: "18:00",
      aud: "all" as AudienceKey,
      sides: [] as string[],
      groupIds: [] as number[],
      rsvp: null as RsvpConfig | null,
      preview: "wa" as "wa" | "sms",
      scheduleLater: false,
      scheduleAt: toLocalInput(null),
      testOpen: false,
      testPhone: "",
      testing: false,
      saving: false,
      initial: "",
    };
  },
  computed: {
    isJourney(): boolean {
      return !this.isNew;
    },
    item(): JourneyItem | null {
      return this.isNew ? null : journeyItems().find((i) => i.def.key === this.itemKey) || null;
    },
    send(): MessagingSend | null {
      return this.item?.send || null;
    },
    sent(): boolean {
      return this.item?.state === "sent";
    },
    template(): MessagingTemplate | null {
      const key = this.item?.automation.template_key || this.itemKey;
      return gm.templates.find((t) => t.key === key && t.is_system) || gm.templates.find((t) => t.key === key) || null;
    },
    lib(): LibraryItem | null {
      return LIBRARY.find((l) => l.key === this.itemKey) || null;
    },
    title(): string {
      return this.item?.def.name || this.lib?.name || this.template?.title || "הודעה חדשה";
    },
    ico(): string {
      return this.item?.def.ico || this.lib?.ico || "✍️";
    },
    chips(): string[] {
      const chips = [...EDITOR_CHIPS];
      if (gm.overview?.event.vars?.gift_link) chips.push(GIFT_EDITOR_CHIP);
      return chips;
    },
    offsets(): [number, string][] {
      const o = [...OFFSETS];
      const cur = this.item?.automation.offset_days;
      if (cur !== undefined && !o.some(([x]) => x === cur)) o.push([cur, `${Math.abs(cur)} ימים ${cur < 0 ? "לפני" : "אחרי"}`]);
      return o.sort((a, b) => a[0] - b[0]);
    },
    at(): Date | null {
      return runDate(eventIso(), this.offset, this.time);
    },
    whenNow(): { rel: string; rest: string } {
      return whenParts(this.at, this.offset);
    },
    inDays(): number | null {
      return this.item?.next ? daysUntil(this.at) : null;
    },
    audLabel(): Record<AudienceKey, string> {
      return AUDIENCE_LABEL;
    },
    audienceKeys(): AudienceKey[] {
      if (this.isNew) return this.guestIds.length ? ["picked", "all", "pending", "coming"] : ["all", "pending", "coming", "declined"];
      return this.itemKey === "table_assignment" ? ["seated", "coming", "all"] : ["all", "pending", "coming"];
    },
    groups(): { id: number; name: string }[] {
      return gm.audience?.groups || [];
    },
    sideOptions(): { key: string; label: string }[] {
      return ["bride", "groom", "shared"].map((k) => ({ key: k, label: SIDE_LABEL[k] }));
    },
    rawBody(): string {
      return fromFriendly(this.text);
    },
    buttonTexts(): string[] {
      return (this.buttons || []).map((b) => b.text);
    },
    sender(): string {
      const v = sampleVars();
      return `${v.couple_names || gm.overview?.event.name || "האירוע"} · SnapShare`;
    },
    reach(): AudienceGuest[] {
      return matchGuests(guests(), this.segmentFor(this.aud));
    },
    waGuest(): AudienceGuest | null {
      return this.reach.find((g) => guestChannel(g) === "whatsapp") || guests().find((g) => guestChannel(g) === "whatsapp") || null;
    },
    smsGuest(): AudienceGuest | null {
      return this.reach.find((g) => guestChannel(g) === "sms") || guests().find((g) => guestChannel(g) === "sms") || null;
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
    smsNames(): string {
      if ((gm.overview?.settings.default_channel || "whatsapp") === "sms") return "";
      const names = this.reach.filter((g) => g.override?.channel === "sms").map((g) => g.full_name.split(" ")[0]);
      if (!names.length) return "";
      if (names.length > 3) return `${names.length} אורחים`;
      return names.length === 1 ? names[0] : names.slice(0, -1).join(", ") + " ו" + names[names.length - 1];
    },
    mealsText: {
      get(): string {
        return (this.rsvp?.meals || []).join(", ");
      },
      set(v: string) {
        if (this.rsvp) this.rsvp.meals = v.split(/[,،]/).map((x) => x.trim()).filter(Boolean).slice(0, 12);
      },
    },
    sentSentence(): string {
      const s = this.send;
      if (!s) return "";
      const d = s.started_at ? new Date(s.started_at) : s.scheduled_at ? new Date(s.scheduled_at) : null;
      const when = d ? `נשלחה ב${weekday(d)} ${ddmm(d)} ב-${hhmm(d)}` : "נשלחה";
      return `${when} ל${AUDIENCE_LABEL[this.aud]} · ${s.counts.delivered || s.counts.sent} קיבלו · ${s.counts.replied} ענו`;
    },
    questions(): { k: QKey; t: string; s: string }[] {
      const c = this.rsvp;
      return [
        { k: "ask_party_size", t: "כמה מגיעים?", s: `עד ${c?.max_party_size || 6} לאורח` },
        { k: "ask_kids", t: "ילדים", s: `כמה ילדים (${c?.kids_age_text || "עד גיל 12"}) מתוך המגיעים` },
        { k: "ask_diet", t: "צמחוני / טבעוני", s: "כמה צמחוניים וכמה טבעוניים" },
        { k: "ask_meal", t: "בחירת מנה (שאלון ישן)", s: (c?.meals || []).join(" · ") || "לפי רשימת המנות" },
        { k: "ask_allergies", t: "אלרגיות ורגישויות", s: "נשאל רק אם יש" },
        { k: "ask_shuttle", t: "הסעה", s: "כן / לא + כמה מקומות" },
      ];
    },
  },
  watch: {
    /** Templates load alongside the rest of the page; fill a still-untouched editor once they arrive (direct links). */
    template(t: MessagingTemplate | null) {
      if (!t || this.send || this.text !== this.initial || this.text) return;
      this.text = toFriendly(t.body || "");
      this.initial = this.text;
      this.header = t.header || "";
      this.footer = t.footer || "";
      this.buttons = t.buttons || [];
    },
  },
  created() {
    const content = this.send || this.template;
    this.text = toFriendly(content?.body || "");
    this.initial = this.text;
    this.header = content?.header || "";
    this.footer = content?.footer || "";
    this.buttons = content?.buttons || [];
    if (this.item) {
      this.offset = this.item.automation.offset_days;
      this.time = this.item.automation.send_time;
      const seg = this.item.automation.segment || {};
      this.aud = this.item.audience;
      this.sides = [...(seg.sides || [])];
      this.groupIds = [...(seg.group_ids || [])];
    } else {
      this.aud = this.guestIds.length ? "picked" : this.lib?.audience || "all";
    }
    if (this.isNew && this.initialText.trim()) {
      // Assistant draft: prefilled but still "unsaved" (initial stays the template body), so the host reviews and sends.
      this.text = toFriendly(this.initialText);
      if (this.initialAudience) this.aud = this.initialAudience as AudienceKey;
    }
    const cfg = gm.overview?.settings.rsvp_config;
    this.rsvp = cfg ? JSON.parse(JSON.stringify(cfg)) : null;
    try {
      this.testPhone = localStorage.getItem(TEST_PHONE_KEY) || "";
    } catch {
      this.testPhone = "";
    }
  },
  methods: {
    segmentFor(a: AudienceKey): Segment {
      if (a === "picked") return { guest_ids: [...this.guestIds] };
      if (a === "seated") return { statuses: [1], has_table: true };
      if (a === "group") {
        const base = this.item ? this.item.automation.segment?.statuses || [0, 1, 3] : [0, 1, 3];
        return { statuses: base, ...(this.sides.length ? { sides: [...this.sides] } : {}), ...(this.groupIds.length ? { group_ids: [...this.groupIds] } : {}) };
      }
      if (a === "all" && this.itemKey === "rsvp_invite") return { statuses: [0] };
      if (a === "all" || a === "pending" || a === "coming" || a === "declined") return { ...AUDIENCE_SEGMENTS[a] };
      return {};
    },
    reachOf(a: AudienceKey): number {
      if (a === "all" && this.itemKey === "rsvp_invite") return matchGuests(guests(), { statuses: [0, 1, 2, 3] }).length;
      return matchGuests(guests(), this.segmentFor(a)).length;
    },
    toggleIn<T>(arr: T[], v: T) {
      const i = arr.indexOf(v);
      if (i >= 0) arr.splice(i, 1);
      else arr.push(v);
    },
    insertVar(label: string) {
      const el = this.$refs.body as HTMLTextAreaElement | undefined;
      const token = `{${label}}`;
      if (!el) {
        this.text += token;
        return;
      }
      const s = el.selectionStart ?? this.text.length;
      const e = el.selectionEnd ?? s;
      this.text = this.text.slice(0, s) + token + this.text.slice(e);
      this.$nextTick(() => {
        el.focus();
        el.setSelectionRange(s + token.length, s + token.length);
      });
    },
    segChanged(): boolean {
      if (!this.item) return false;
      if (this.aud !== this.item.audience) return true;
      return this.aud === "group" && JSON.stringify(this.segmentFor("group")) !== JSON.stringify(this.item.automation.segment || {});
    },
    rsvpChanged(): boolean {
      return !!this.rsvp && JSON.stringify(this.rsvp) !== JSON.stringify(gm.overview?.settings.rsvp_config);
    },
    /** Persist everything; returns the up-to-date send (if any). */
    async persistJourney(): Promise<MessagingSend | null> {
      const it = this.item;
      if (!it) return null;
      const id = gm.eventId;
      const textChanged = this.text !== this.initial;
      if (this.rsvp && this.rsvpChanged()) await saveSettings({ rsvp_config: this.rsvp });
      if (this.sent) return this.send;
      const patch: Record<string, unknown> = {};
      if (this.offset !== it.automation.offset_days) patch.offset_days = this.offset;
      if (this.time !== it.automation.send_time) patch.send_time = this.time;
      if (this.segChanged()) patch.segment = this.segmentFor(this.aud);
      if (it.state === "off" && textChanged) patch.enabled = true;
      let sendId = it.automation.send_id;
      if (Object.keys(patch).length) {
        const a = await messagingApi.saveAutomation(id, it.automation.id, patch);
        sendId = a.send_id;
      }
      if (!sendId) return null;
      let send = await messagingApi.show(id, sendId);
      if (textChanged && send.editable) {
        send = await messagingApi.patch(id, sendId, { expected_version: send.version, body: this.rawBody });
      }
      return send;
    },
    async save(close: boolean) {
      this.saving = true;
      try {
        if (this.isJourney) {
          await this.persistJourney();
          await refresh(["automations", "queue", "overview"]);
          notify({ type: "success", text: this.item?.state === "off" && this.text === this.initial ? "נשמר. ההודעה כבויה עד שתפעילו אותה" : "נשמר. ההודעה תצא בזמן שבחרתם" });
        } else {
          await this.createManual();
        }
        if (close) this.$emit("close");
      } catch (e) {
        notify({ type: "error", text: msgError(e, "השמירה נכשלה") });
      } finally {
        this.saving = false;
      }
    },
    async createManual(sendNow = false, override = false) {
      const draft = {
        template_key: this.template?.key || this.itemKey,
        title: this.title,
        header: this.header,
        body: this.rawBody,
        footer: this.footer,
        buttons: this.buttons,
        segment: this.segmentFor(this.aud),
        ...(sendNow ? { send_now: true } : { scheduled_at: fromIsraelInput(this.scheduleAt).toISOString() }),
        ...(override ? { override_quiet: true } : {}),
      };
      await messagingApi.create(gm.eventId, draft);
      await refresh(["queue", "overview", "audience"]);
      notify({ type: "success", text: sendNow ? `נשלח עכשיו ל-${this.reach.length} אורחים` : "נשמר. ההודעה תצא בזמן שבחרתם" });
    },
    async sendNow() {
      const n = this.reach.length;
      if (!n) {
        notify({ type: "error", text: "אין אורחים עם טלפון שמתאימים לקהל הזה." });
        return;
      }
      if (!window.confirm(`לשלוח עכשיו ל-${n} אורחים? כל אחד מהם ישתמש בהודעה אחת מהמכסה.`)) return;
      this.saving = true;
      try {
        await this.doSendNow(false);
        this.$emit("close");
      } catch (e) {
        const d = errData<{ conflicts?: string[] }>(e);
        if (d?.conflicts?.length) {
          const what = d.conflicts.map((c) => CONFLICT_LABEL[c] || c).join(", ");
          if (window.confirm(`עכשיו ${what}. לשלוח בכל זאת?`)) {
            try {
              await this.doSendNow(true);
              this.$emit("close");
            } catch (e2) {
              notify({ type: "error", text: msgError(e2, "השליחה נכשלה") });
            }
          }
        } else {
          notify({ type: "error", text: msgError(e, "השליחה נכשלה") });
        }
      } finally {
        this.saving = false;
      }
    },
    async doSendNow(override: boolean) {
      if (!this.isJourney) {
        await this.createManual(true, override);
        return;
      }
      let send = await this.persistJourney();
      if (!send) {
        if (!this.item) throw new Error("no item");
        const a = await messagingApi.saveAutomation(gm.eventId, this.item.automation.id, { enabled: true });
        if (!a.send_id) throw new Error("no send");
        send = await messagingApi.show(gm.eventId, a.send_id);
      }
      await messagingApi.patch(gm.eventId, send.id, { expected_version: send.version, action: "send_now", ...(override ? { override_quiet: true } : {}) });
      await refresh(["automations", "queue", "overview", "audience"]);
      notify({ type: "success", text: `נשלח עכשיו ל-${this.reach.length} אורחים` });
    },
    async sendTest() {
      this.testing = true;
      try {
        localStorage.setItem(TEST_PHONE_KEY, this.testPhone);
      } catch {
        /* private mode */
      }
      try {
        await messagingApi.testSend(gm.eventId, {
          phone: this.testPhone,
          template_key: this.template?.key || this.itemKey,
          header: this.header,
          body: this.rawBody,
          footer: this.footer,
          buttons: this.buttons,
        });
        notify({ type: "success", text: "נשלחה הודעת בדיקה לטלפון שלכם" });
        this.testOpen = false;
      } catch (e) {
        notify({ type: "error", text: msgError(e, "שליחת הבדיקה נכשלה") });
      } finally {
        this.testing = false;
      }
    },
  },
});

</script>
