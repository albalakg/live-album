<template>
  <section class="hero">
    <div class="row between wrap" style="gap: 6px">
      <div>
        <div class="sub">החבילה שלכם · {{ packageLabel }}</div>
        <h2>{{ perGuest }} הודעות לכל אורח</h2>
      </div>
      <span class="chip c-grad"><MessagesIcon name="spark" /> תשובות לבוט חינם</span>
    </div>
    <div class="quota-pips" style="margin-top: 14px" aria-hidden="true">
      <span v-for="i in perGuest" :key="i" :class="{ on: i <= counts.base }"></span>
    </div>
    <div class="kv">
      <div><b>{{ counts.base }} מתוך {{ perGuest }}</b>אורח שעונה מההזמנה</div>
      <div><b>{{ counts.withNudge }} מתוך {{ perGuest }}</b>אורח שצריך גם תזכורת</div>
    </div>
    <div v-if="missing > 0" class="qwarn-box">
      <div class="row" style="align-items: flex-start; gap: 8px">
        <span style="color: #ffd9a8"><MessagesIcon name="alert" /></span>
        <div class="grow">
          <b style="color: #fff; display: block; margin-bottom: 2px">{{ missingTitle }}</b>
          <span style="font-size: 13px; color: #f0e6d8">{{ missingText }}</span>
        </div>
      </div>
      <button class="btn btn-sm" type="button" style="background: #fff; color: var(--ink); margin-top: 12px; width: 100%" @click="$emit('topup')">{{ topupLabel }}</button>
    </div>
    <div v-else class="row" style="margin-top: 14px; font-size: 13px; color: #bfe8cf; gap: 6px"><MessagesIcon name="check" /> כל ההודעות שבחרתם נכנסות בחבילה</div>
  </section>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import { AudienceKey, missingTitleFor, perGuest as calc } from "@/helpers/messaging/journey";

export default defineComponent({
  name: "MessagesQuotaCard",
  components: { MessagesIcon },
  props: {
    items: { type: Array as PropType<{ audience: AudienceKey; on: boolean; name: string }[]>, required: true },
    perGuest: { type: Number, required: true },
    packageLabel: { type: String, default: "" },
    topupCount: { type: Number, default: 2 },
  },
  emits: ["topup"],
  computed: {
    counts(): { base: number; withNudge: number } {
      return calc(this.items);
    },
    missing(): number {
      return Math.max(0, this.counts.withNudge - this.perGuest);
    },
    missingTitle(): string {
      return missingTitleFor(this.missing);
    },
    lastName(): string {
      const on = this.items.filter((i) => i.on);
      return on.length ? on[on.length - 1].name : "";
    },
    missingText(): string {
      return `מי שיקבל תזכורת לא יקבל את ${this.lastName ? "הודעת \"" + this.lastName + "\"" : "ההודעה האחרונה"}, כי נגמרות לו ${this.perGuest} ההודעות בחבילה.`;
    },
    topupLabel(): string {
      return `הוספת ${this.topupCount} הודעות לכל אורח · מחיר לדוגמה`;
    },
  },
});
</script>
