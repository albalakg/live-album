<template>
  <MessagesSheetFrame title="חריגים לאורחים" size="medium" @close="$emit('close')">
    <p class="sub" style="margin-bottom: 14px">{{ smsEnabled ? "ברירת המחדל חלה על כולם. כאן משנים ערוץ או כללי שליחה לאורחים ספציפיים." : "ברירת המחדל חלה על כולם. כאן משנים כללי שליחה לאורחים ספציפיים." }}</p>
    <div class="h2" style="margin-bottom: 8px">החריגים שלכם</div>
    <p v-if="!existing.length" class="sub">עוד אין חריגים.</p>
    <div v-for="e in existing" :key="e.id" class="alog">
      <div class="grow">
        <div class="nm">{{ e.name }}</div>
        <div class="ds">{{ e.desc }}</div>
      </div>
      <button class="btn btn-sm btn-ghost" type="button" :disabled="saving" @click="remove(e.id)">הסרה</button>
    </div>
    <div class="divider"></div>
    <div class="h2">הוספת חריג</div>
    <div class="field" style="margin-top: 10px">
      <label class="flabel" for="gm-ex-q">למי</label>
      <input id="gm-ex-q" v-model="q" class="input" placeholder="חיפוש אורח, למשל דוד" autocomplete="off" />
      <div class="vars" style="margin-top: 8px">
        <button v-for="g in matches" :key="g.id" type="button" :class="{ 'is-on': picked.includes(g.id) }" :aria-pressed="picked.includes(g.id)" @click="togglePick(g.id)">{{ g.full_name }}</button>
      </div>
      <div v-if="picked.length" class="sub">נבחרו: {{ pickedNames }}</div>
    </div>
    <div v-if="smsEnabled" class="field">
      <span class="flabel" style="display: block; margin-top: 4px">ערוץ</span>
      <div class="pick">
        <button type="button" :class="{ on: channel === '' }" @click="channel = ''">לפי ברירת המחדל ({{ defaultLabel }})</button>
        <button type="button" :class="{ on: channel === 'sms' }" @click="channel = 'sms'">SMS</button>
        <button type="button" :class="{ on: channel === 'whatsapp' }" @click="channel = 'whatsapp'">וואטסאפ</button>
      </div>
    </div>
    <div class="field">
      <span class="flabel" style="display: block; margin-top: 4px">שמירת שבת ושעות שקט</span>
      <div class="pick">
        <button type="button" :class="{ on: rules === '' }" @click="rules = ''">לפי ברירת המחדל</button>
        <button type="button" :class="{ on: rules === 'always' }" @click="rules = 'always'">תמיד לשלוח (בלי שמירת שבת)</button>
        <button type="button" :class="{ on: rules === 'strict' }" @click="rules = 'strict'">לא לשלוח בשבת ובלילה</button>
      </div>
    </div>
    <template #foot>
      <button class="btn btn-pri" type="button" style="flex: 1" :disabled="saving || !picked.length || (!channel && !rules)" @click="save"><MessagesIcon name="check" /> שמירת חריג</button>
      <button class="btn btn-ghost" type="button" @click="$emit('close')">סגירה</button>
    </template>
  </MessagesSheetFrame>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesSheetFrame from "./MessagesSheetFrame.vue";
import MessagesIcon from "./MessagesIcon.vue";
import { gm, guests, saveSettings } from "@/helpers/messaging/store";
import { channelLabel, overrideLabel } from "@/helpers/messaging/journey";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AudienceGuest, Channel, GuestOverride, GuestRule } from "@/helpers/messaging/types";
import { smsChannelEnabled } from "@/helpers/messaging/channels";

export default defineComponent({
  name: "MessagesExceptionsSheet",
  components: { MessagesSheetFrame, MessagesIcon },
  emits: ["close"],
  data() {
    return { q: "", picked: [] as number[], channel: "" as Channel | "", rules: "" as GuestRule | "", saving: false };
  },
  computed: {
    overrides(): Record<string, GuestOverride> {
      return gm.overview?.settings.guest_overrides || {};
    },
    existing(): { id: string; name: string; desc: string }[] {
      const names = new Map(guests().map((g) => [String(g.id), g.full_name]));
      return Object.entries(this.overrides)
        .filter(([, o]) => o && (o.channel || o.rules))
        .map(([id, o]) => ({ id, name: names.get(id) || "אורח", desc: (o.channel ? "ערוץ: " + channelLabel(o.channel) : "") + (o.channel && o.rules ? " · " : "") + (o.rules ? overrideLabel({ rules: o.rules }) : "") }));
    },
    matches(): AudienceGuest[] {
      const q = this.q.trim();
      const list = guests().filter((g) => g.has_phone);
      const hit = q ? list.filter((g) => g.full_name.includes(q)) : list.filter((g) => !this.overrides[String(g.id)]);
      const picked = list.filter((g) => this.picked.includes(g.id) && !hit.includes(g));
      return [...picked, ...hit.slice(0, 8)];
    },
    pickedNames(): string {
      const names = new Map(guests().map((g) => [g.id, g.full_name]));
      return this.picked.map((id) => names.get(id) || "").join(", ");
    },
    defaultLabel(): string {
      return channelLabel(gm.overview?.settings.default_channel);
    },
    smsEnabled(): boolean {
      return smsChannelEnabled();
    },
  },
  methods: {
    togglePick(id: number) {
      const i = this.picked.indexOf(id);
      if (i >= 0) this.picked.splice(i, 1);
      else this.picked.push(id);
    },
    async persist(next: Record<string, GuestOverride>, ok: string) {
      this.saving = true;
      try {
        await saveSettings({ guest_overrides: next });
        notify({ type: "success", text: ok });
        return true;
      } catch (e) {
        notify({ type: "error", text: msgError(e, "השמירה נכשלה") });
        return false;
      } finally {
        this.saving = false;
      }
    },
    async remove(id: string) {
      const next = { ...this.overrides };
      delete next[id];
      await this.persist(next, "החריג הוסר");
    },
    async save() {
      const next = { ...this.overrides };
      this.picked.forEach((id) => {
        next[String(id)] = { channel: this.channel || null, rules: this.rules || null };
      });
      if (await this.persist(next, "החריג נשמר")) {
        this.picked = [];
        this.q = "";
        this.channel = "";
        this.rules = "";
      }
    },
  },
});
</script>
