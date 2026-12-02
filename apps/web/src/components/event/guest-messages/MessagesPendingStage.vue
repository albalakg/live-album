<template>
  <div class="card">
    <div class="row between wrap" style="gap: 8px">
      <div>
        <div class="h2">עוד לא ענו · {{ total }}</div>
        <div class="sub">מסודר לפי מי שהכי כדאי לפנות אליו קודם. הערוץ מופיע ליד כל שם.</div>
      </div>
      <button class="btn btn-wa btn-sm" type="button" :disabled="!rows.length" @click="$emit('resend', filter === 'all' ? [] : rows.map((g) => g.id))"><MessagesIcon name="send" /> {{ filter === "all" ? "תזכורת לכולם עכשיו" : "תזכורת ל-" + rows.length + " עכשיו" }}</button>
    </div>
    <MessagesPendingFilters :model-value="filter" style="margin-top: 12px" @update:model-value="$emit('filter', $event)" />
    <MessagesPendingRows :rows="rows" style="margin-top: 6px" @exceptions="$emit('exceptions')" />
  </div>
  <div class="bbar">
    <div class="grow">
      <small>התזכורת האוטומטית</small><b>{{ nudgeLine }}</b>
    </div>
    <button class="btn btn-pri" type="button" :disabled="!total" @click="$emit('resend', [])"><MessagesIcon name="send" /> לשלוח כבר עכשיו</button>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesPendingRows from "./MessagesPendingRows.vue";
import MessagesPendingFilters from "./MessagesPendingFilters.vue";
import { journeyItems, pendingGuests, PendingFilter, pendingSorted } from "@/helpers/messaging/store";
import { ddmm, hhmm, weekday } from "@/helpers/messaging/journey";
import { AudienceGuest } from "@/helpers/messaging/types";

export default defineComponent({
  name: "MessagesPendingStage",
  components: { MessagesIcon, MessagesPendingRows, MessagesPendingFilters },
  props: { filter: { type: String as PropType<PendingFilter>, default: "all" } },
  emits: ["resend", "filter", "exceptions"],
  computed: {
    total(): number {
      return pendingGuests().length;
    },
    rows(): AudienceGuest[] {
      return pendingSorted(this.filter);
    },
    nudgeLine(): string {
      const n = journeyItems().find((i) => i.def.key === "rsvp_nudge");
      if (!n || n.state === "off") return "כבויה כרגע";
      if (n.state === "sent") return "כבר יצאה";
      if (!n.at) return "מתוזמנת";
      return `יוצאת ${weekday(n.at).replace("יום ", "")} ${ddmm(n.at)} ב-${hhmm(n.at)}`;
    },
  },
});
</script>
