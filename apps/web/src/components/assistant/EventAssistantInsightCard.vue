<template>
  <article class="ea-ins" :class="'sev-' + insight.severity">
    <div class="ea-ins-ico"><EventAssistantIcon :name="insight.icon" :size="18" /></div>
    <div class="ea-ins-main">
      <div class="ea-ins-top">
        <b>{{ insight.title }}</b>
        <span class="ea-sev">{{ sevLabel }}</span>
      </div>
      <p>{{ insight.body }}</p>
      <div class="ea-ins-row">
        <button class="ea-ins-cta" type="button" @click="$emit('act', insight)">
          {{ insight.action.label }} <EventAssistantIcon name="arrow" :size="14" />
        </button>
        <button class="ea-link" type="button" @click="$emit('dismiss', insight.key)">הסתרה</button>
      </div>
    </div>
  </article>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import EventAssistantIcon from "./EventAssistantIcon.vue";
import type { AssistantInsight } from "@/helpers/assistant/types";

const LABELS: Record<string, string> = { urgent: "דחוף", warn: "שימו לב", info: "טיפ", ok: "מעולה" };

export default defineComponent({
  name: "EventAssistantInsightCard",
  components: { EventAssistantIcon },
  props: {
    insight: { type: Object as PropType<AssistantInsight>, required: true },
  },
  emits: ["act", "dismiss"],
  computed: {
    sevLabel(): string {
      return LABELS[this.insight.severity] || "";
    },
  },
});
</script>
