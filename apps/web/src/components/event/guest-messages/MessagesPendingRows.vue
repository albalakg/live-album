<template>
  <div class="plist">
    <p v-if="!rows.length" class="empty">אין כאן אף אחד 🎉</p>
    <div v-for="g in rows" :key="g.id" class="prow">
      <span class="ava" :style="{ background: color(g.id) }" aria-hidden="true">{{ ini(g.full_name) }}</span>
      <div class="grow">
        <div class="nm">{{ g.full_name }}</div>
        <div class="ds">
          <template v-if="desc(g)">{{ desc(g) }} · </template>
          <button type="button" class="ch" :class="chan(g) === 'sms' ? 'ch-sms' : 'ch-wa'" :aria-label="'ערוץ: ' + (chan(g) === 'sms' ? 'SMS' : 'וואטסאפ') + ' · שינוי בחריגים'" @click="$emit('exceptions')">{{ chan(g) === "sms" ? "SMS" : "וואטסאפ" }}</button>
          · <span :style="{ color: stateColor(g) }">{{ stateText(g) }}</span>
        </div>
      </div>
      <button class="ibtn" type="button" :aria-label="'תזכורת אישית ל' + g.full_name" :disabled="busy === g.id" @click="remind(g)"><MessagesIcon :name="chan(g) === 'sms' ? 'sms' : 'wa'" /></button>
      <a v-if="g.phone" class="ibtn" :href="'tel:' + g.phone" :aria-label="'התקשרות ל' + g.full_name"><MessagesIcon name="phone" /></a>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import { gm, groupName, guestChannel, pendingState, refresh } from "@/helpers/messaging/store";
import { agoText, avatarColor, initials, SIDE_LABEL } from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AudienceGuest, Channel } from "@/helpers/messaging/types";
import { visibleChannel } from "@/helpers/messaging/channels";

export default defineComponent({
  name: "MessagesPendingRows",
  components: { MessagesIcon },
  props: {
    rows: { type: Array as PropType<AudienceGuest[]>, required: true },
  },
  emits: ["exceptions"],
  data() {
    return { busy: 0 };
  },
  methods: {
    ini(n: string) {
      return initials(n);
    },
    color(id: number) {
      return avatarColor(id);
    },
    chan(g: AudienceGuest): Channel {
      return visibleChannel(guestChannel(g));
    },
    desc(g: AudienceGuest): string {
      return [SIDE_LABEL[g.side || "none"], groupName(g.group_id)].filter(Boolean).join(" · ");
    },
    stateText(g: AudienceGuest): string {
      const s = pendingState(g);
      if (s === "failed") return "ההודעה לא נמסרה";
      if (s === "read") return this.chan(g) === "sms" ? `נשלח במסרון ${agoText(g.last_sent_at)}` : `נקראה ${agoText(g.last_read_at || g.last_sent_at)}`;
      if (s === "unread") return this.chan(g) === "sms" ? `נשלח במסרון ${agoText(g.last_sent_at)}` : "לא נפתח עדיין";
      return "עוד לא נשלחה הודעה";
    },
    stateColor(g: AudienceGuest): string {
      const s = pendingState(g);
      return s === "failed" ? "var(--bad)" : s === "unread" ? "var(--warn)" : "var(--muted)";
    },
    async remind(g: AudienceGuest) {
      if (!window.confirm(`לשלוח תזכורת אישית ל${g.full_name}? זו הודעה אחת מהמכסה שלו.`)) return;
      this.busy = g.id;
      try {
        const tpl = gm.templates.find((t) => t.key === "rsvp_nudge");
        await messagingApi.create(gm.eventId, {
          template_key: "rsvp_nudge",
          title: "תזכורת אישית",
          header: tpl?.header || null,
          body: tpl?.body || "",
          footer: tpl?.footer || null,
          buttons: tpl?.buttons || [],
          segment: { guest_ids: [g.id] },
          send_now: true,
          override_quiet: false,
        });
        await refresh(["audience", "overview", "queue"]);
        notify({ type: "success", text: `נשלחה תזכורת ל${g.full_name}` });
      } catch (e) {
        notify({ type: "error", text: msgError(e, "התזכורת לא נשלחה") });
      } finally {
        this.busy = 0;
      }
    },
  },
});
</script>
