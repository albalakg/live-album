<template>
  <section class="card">
    <div class="h2">איך שולחים</div>
    <p class="sub" style="margin-bottom: 10px">{{ smsEnabled ? "ברירת מחדל לכולם, וחריגים לאורחים ספציפיים." : "שולחים בוואטסאפ. אפשר לקבוע כללי שליחה וחריגים לאורחים ספציפיים." }}</p>
    <template v-if="smsEnabled">
      <span class="flabel">ערוץ ברירת מחדל</span>
      <div class="pick" style="margin: 8px 0 14px">
        <button type="button" :class="{ on: channel === 'whatsapp' }" :aria-pressed="channel === 'whatsapp'" @click="setChannel('whatsapp')"><MessagesIcon name="wa" /> וואטסאפ<small>ברירת מחדל לכולם</small></button>
        <button type="button" :class="{ on: channel === 'sms' }" :aria-pressed="channel === 'sms'" @click="setChannel('sms')"><MessagesIcon name="sms" /> SMS<small>ברירת מחדל לכולם</small></button>
      </div>
      <div v-if="channel === 'sms' && !smsAvailable" class="note" style="margin: -6px 0 12px"><MessagesIcon name="alert" /> שליחת SMS עוד לא פעילה בחשבון הזה, אז ההודעות ייצאו בינתיים בוואטסאפ.</div>
    </template>
    <span class="flabel">כללים לכולם</span>
    <div class="q-list" style="margin: 8px 0 14px">
      <div class="q">
        <div class="grow">לא בלילה<small>21:30 עד 08:30 · הודעה שתוזמנה לשם תצא ב-08:30</small></div>
        <MessagesToggleSwitch :model-value="s.quiet_hours_enabled" label="שעות שקט" @update:model-value="setRule('quiet_hours_enabled', $event)" />
      </div>
      <div class="q">
        <div class="grow">שמירת שבת<small>שישי 15:00 עד מוצ״ש 20:30</small></div>
        <MessagesToggleSwitch :model-value="s.shabbat_guard_enabled" label="שמירת שבת" @update:model-value="setRule('shabbat_guard_enabled', $event)" />
      </div>
      <div class="q">
        <div class="grow">חגים<small>לא שולחים בחגי ישראל</small></div>
        <MessagesToggleSwitch :model-value="s.holidays_guard_enabled !== false" label="חגים" @update:model-value="setRule('holidays_guard_enabled', $event)" />
      </div>
    </div>
    <span class="flabel">חריגים</span>
    <MessagesExceptionChips style="margin-top: 8px" @open="$emit('exceptions')" />
    <div v-if="smsEnabled" class="note" style="margin-top: 12px"><MessagesIcon name="phone" /> אם וואטסאפ לא נמסר, נשלח אוטומטית SMS קצר עם קישור. זה גיבוי, מעבר לבחירת הערוץ.</div>
  </section>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesToggleSwitch from "./MessagesToggleSwitch.vue";
import MessagesExceptionChips from "./MessagesExceptionChips.vue";
import { gm, saveSettings } from "@/helpers/messaging/store";
import { Channel, MessagingSettings } from "@/helpers/messaging/types";
import { smsChannelEnabled } from "@/helpers/messaging/channels";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";

export default defineComponent({
  name: "MessagesChannelCard",
  components: { MessagesIcon, MessagesToggleSwitch, MessagesExceptionChips },
  emits: ["exceptions"],
  computed: {
    s(): MessagingSettings {
      return gm.overview?.settings as MessagingSettings;
    },
    channel(): Channel {
      return this.s.default_channel || "whatsapp";
    },
    smsAvailable(): boolean {
      return this.s.sms_available !== false;
    },
    smsEnabled(): boolean {
      return smsChannelEnabled();
    },
  },
  methods: {
    async save(patch: Partial<MessagingSettings>, ok: string) {
      try {
        await saveSettings(patch);
        notify({ type: "success", text: ok });
      } catch (e) {
        notify({ type: "error", text: msgError(e, "השמירה נכשלה") });
      }
    },
    setChannel(c: Channel) {
      if (c === this.channel) return;
      this.save({ default_channel: c }, c === "sms" ? "ברירת המחדל: SMS לכל האורחים" : "ברירת המחדל: וואטסאפ לכל האורחים");
    },
    setRule(k: "quiet_hours_enabled" | "shabbat_guard_enabled" | "holidays_guard_enabled", v: boolean) {
      this.save({ [k]: v } as Partial<MessagingSettings>, v ? "הכלל הופעל" : "הכלל כובה");
    },
  },
});
</script>
