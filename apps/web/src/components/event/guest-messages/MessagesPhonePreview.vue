<template>
  <div v-if="channel === 'sms'" class="sms-phone" role="img" :aria-label="'תצוגת SMS: ' + plain">
    <div class="sms-in">
      <div class="sms-head"><b>SnapShare</b><small>הודעת SMS</small></div>
      <div class="sms-body">
        <div class="sms-msg">
          <template v-for="(s, i) in segments" :key="i"><span v-if="s.v" class="v">{{ s.t }}</span><template v-else>{{ s.t }}</template></template>
          <template v-if="smsLink">{{ "\n\n" + smsLinkLabel + "\n" }}<span class="link">{{ smsLink }}</span></template>
          <div class="sms-tm">{{ time }}</div>
        </div>
      </div>
    </div>
  </div>
  <div v-else class="phone" role="img" :aria-label="'תצוגת וואטסאפ: ' + plain">
    <div class="phone-in">
      <div class="wa-head">
        <span class="av"></span><span><b>{{ sender }}</b><small>חשבון עסקי מאומת</small></span>
      </div>
      <div class="wa-body">
        <div class="wa-msg">
          <div v-if="header" class="hd">{{ fill(header) }}</div>
          <template v-for="(s, i) in segments" :key="i"><span v-if="s.v" class="v">{{ s.t }}</span><template v-else>{{ s.t }}</template></template>
          <div v-if="footer" class="ft">{{ footer }}</div>
          <div class="tm">{{ time }}</div>
        </div>
        <div v-if="buttons.length" class="wa-btns">
          <span v-for="b in buttons" :key="b">{{ b }}</span>
        </div>
        <template v-if="bot">
          <div class="wa-reply">מגיע/ה ✅</div>
          <div class="wa-msg wa-bot">{{ botQuestion }}<div class="tm">17:42</div></div>
          <div class="wa-btns"><span>1</span><span>2</span><span>3 ומעלה</span></div>
        </template>
        <slot />
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import { fillSegments } from "@/helpers/messaging/journey";

export default defineComponent({
  name: "MessagesPhonePreview",
  props: {
    header: { type: String as PropType<string | null>, default: "" },
    body: { type: String, default: "" },
    footer: { type: String as PropType<string | null>, default: "" },
    buttons: { type: Array as PropType<string[]>, default: () => [] },
    vars: { type: Object as PropType<Record<string, string>>, default: () => ({}) },
    channel: { type: String as PropType<"whatsapp" | "sms">, default: "whatsapp" },
    sender: { type: String, default: "SnapShare" },
    bot: { type: Boolean, default: false },
    botQuestion: { type: String, default: "איזה כיף! 🎉 כמה תהיו?" },
    smsLink: { type: String, default: "" },
    smsLinkLabel: { type: String, default: "לאשר הגעה:" },
    time: { type: String, default: "17:30" },
  },
  computed: {
    segments(): { t: string; v: boolean }[] {
      return fillSegments(this.body, this.vars);
    },
    plain(): string {
      return this.segments.map((s) => s.t).join("");
    },
  },
  methods: {
    fill(t: string | null): string {
      return fillSegments(t || "", this.vars)
        .map((s) => s.t)
        .join("");
    },
  },
});
</script>
