<template>
  <div class="att">
    <div class="row">
      <span class="ava" :style="{ background: color }" aria-hidden="true">{{ ini }}</span>
      <div class="grow"><b>{{ item.full_name }}</b><div class="sub">{{ ago }} · בוואטסאפ</div></div>
      <span v-if="item.kind === 'question'" class="chip c-info">שאלה</span>
      <span v-else class="chip c-warn">לא ברור</span>
    </div>
    <div class="bubble"><p>{{ item.body }}</p></div>
    <div class="ai">
      <span class="spark"><MessagesIcon name="spark" /></span>
      <span class="grow">
        <template v-if="item.kind === 'question'">
          זו <b>שאלה</b>.
          <template v-if="item.window_open && closes">אפשר לענות חינם עד {{ closes }}</template>
          <template v-else>חלון התשובה החינמי נסגר, אפשר להתקשר או לשלוח הודעה מהמסע.</template>
        </template>
        <template v-else-if="sugLabel">לא ברור מספיק. נשמע כמו <b>{{ sugLabel }}</b>{{ item.note ? ", " + item.note : "" }}. לא שינינו כלום.</template>
        <template v-else>לא הצלחנו להבין את התשובה{{ item.note ? ": " + item.note : "" }}. לא שינינו כלום.</template>
      </span>
    </div>
    <template v-if="item.kind === 'question' && item.window_open">
      <div class="vars" style="margin-top: 10px">
        <button v-for="qr in quick" :key="qr.label" type="button" :disabled="busy" :title="qr.text" @click="reply(qr.text)">{{ qr.label }}</button>
      </div>
      <div v-if="writing" class="row" style="margin-top: 10px; gap: 8px; align-items: flex-end">
        <textarea v-model="draft" class="textarea grow" style="min-height: 64px" :aria-label="'תשובה ל' + item.full_name"></textarea>
        <button class="btn btn-dark btn-sm" type="button" :disabled="busy || !draft.trim()" @click="reply(draft)"><MessagesIcon name="send" /> שליחה</button>
      </div>
    </template>
    <div class="row wrap" style="margin-top: 10px; gap: 8px">
      <template v-if="item.kind === 'question'">
        <button v-if="item.window_open && !writing" class="btn btn-sm btn-dark" type="button" @click="writing = true"><MessagesIcon name="edit" /> כתיבת תשובה</button>
        <a v-if="phone" class="btn btn-sm btn-ghost" :href="'tel:' + phone"><MessagesIcon name="phone" /> התקשרות</a>
        <button class="btn btn-sm btn-ghost" type="button" :disabled="busy" @click="dismiss">סימון כטופל</button>
      </template>
      <template v-else>
        <button v-if="sugLabel" class="btn btn-sm btn-dark" type="button" :disabled="busy" @click="apply"><MessagesIcon name="check" /> לסמן "{{ sugLabel }}"</button>
        <button class="btn btn-sm btn-ghost" type="button" :disabled="busy" @click="dismiss">להשאיר בלי שינוי</button>
      </template>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import { gm, guests, refresh, sampleVars } from "@/helpers/messaging/store";
import { agoText, avatarColor, initials, suggestionLabel, weekday, hhmm, daysUntil } from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AttentionItem } from "@/helpers/messaging/types";

export default defineComponent({
  name: "MessagesAttentionCard",
  components: { MessagesIcon },
  props: { item: { type: Object as PropType<AttentionItem>, required: true } },
  data() {
    return { busy: false, writing: false, draft: "" };
  },
  computed: {
    ini(): string {
      return initials(this.item.full_name);
    },
    color(): string {
      return avatarColor(this.item.guest_id);
    },
    ago(): string {
      return agoText(this.item.at);
    },
    sugLabel(): string {
      return suggestionLabel(this.item.suggestion);
    },
    closes(): string {
      if (!this.item.window_closes_at) return "";
      const d = new Date(this.item.window_closes_at);
      const days = daysUntil(d);
      return `${days !== null && days <= 1 ? "מחר" : weekday(d)} ב-${hhmm(d)}`;
    },
    phone(): string {
      return guests().find((g) => g.id === this.item.guest_id)?.phone || "";
    },
    quick(): { label: string; text: string }[] {
      const v = sampleVars();
      const out: { label: string; text: string }[] = [];
      if (v.venue_address) out.push({ label: `הכתובת: ${v.venue_address}`, text: `הכתובת: ${v.venue_address}` });
      if (v.waze_link) out.push({ label: "קישור ניווט ב-Waze 🚗", text: `ניווט ב-Waze: ${v.waze_link}` });
      if (v.event_time) out.push({ label: `מתחילים ב-${v.event_time}`, text: `מתחילים ב-${v.event_time}` });
      out.push({ label: "תודה! נבדוק ונחזור אליך 🙏", text: "תודה! נבדוק ונחזור אליך 🙏" });
      return out.slice(0, 3);
    },
  },
  methods: {
    async done(text: string) {
      await refresh(["attention", "overview", "audience"]);
      notify({ type: "success", text });
    },
    async apply() {
      this.busy = true;
      try {
        await messagingApi.suggestion(gm.eventId, this.item.message_id, true);
        await this.done("עודכן ברשימת האורחים");
      } catch (e) {
        notify({ type: "error", text: msgError(e, "העדכון נכשל") });
      } finally {
        this.busy = false;
      }
    },
    async dismiss() {
      this.busy = true;
      try {
        await messagingApi.suggestion(gm.eventId, this.item.message_id, false);
        await this.done("סומן כטופל");
      } catch (e) {
        notify({ type: "error", text: msgError(e, "לא הצלחנו לסמן") });
      } finally {
        this.busy = false;
      }
    },
    async reply(text: string) {
      this.busy = true;
      try {
        await messagingApi.reply(gm.eventId, this.item.guest_id, text);
        await messagingApi.suggestion(gm.eventId, this.item.message_id, false);
        await this.done(`נשלחה תשובה ל${this.item.full_name.split(" ")[0]}`);
      } catch (e) {
        notify({ type: "error", text: msgError(e, "התשובה לא נשלחה") });
      } finally {
        this.busy = false;
      }
    },
  },
});
</script>
