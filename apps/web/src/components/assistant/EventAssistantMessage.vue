<template>
  <div v-if="message.role === 'user'" class="ea-m-user" :class="{ 'is-pending': message.pending }">{{ message.content }}</div>
  <div v-else class="ea-m-asst">
    <div class="ea-m-av" aria-hidden="true"><EventAssistantIcon name="spark" :size="15" /></div>
    <div class="ea-m-col">
      <div v-if="message.content" class="ea-m-text">{{ message.content }}</div>
      <template v-for="(b, i) in message.blocks" :key="i">
        <div v-if="b.type === 'stats'" class="ea-stats">
          <div v-for="s in b.items" :key="s.label" class="ea-stat" :class="'tone-' + s.tone">
            <b>{{ s.value }}</b><span>{{ s.label }}</span>
          </div>
        </div>
        <div v-else-if="b.type === 'vendors'" class="ea-vlist">
          <EventAssistantVendorCard v-for="v in b.items" :key="v.id" :vendor="v" :event-id="eventId" @navigate="$emit('navigate')" />
        </div>
        <EventAssistantActionCard v-else-if="b.type === 'action'" :action="b" :event-id="eventId" @navigate="$emit('navigate')" />
        <div v-else-if="b.type === 'chips'" class="ea-followups">
          <button v-for="c in b.items" :key="c" class="ea-chip" type="button" @click="$emit('ask', c)">{{ c }}</button>
        </div>
        <router-link v-else-if="b.type === 'link'" class="ea-link ea-m-link" :to="b.to" @click="$emit('navigate')">{{ b.label }}</router-link>
        <div v-else-if="b.type === 'sources'" class="ea-src-row">
          <span>לפי:</span>
          <span v-for="s in b.items" :key="s" class="ea-src">{{ s }}</span>
          <span v-if="message.free" class="ea-src ea-free" title="תשובה מחושבת, בלי מודל">חינם</span>
        </div>
      </template>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import EventAssistantIcon from "./EventAssistantIcon.vue";
import EventAssistantActionCard from "./EventAssistantActionCard.vue";
import EventAssistantVendorCard from "./EventAssistantVendorCard.vue";
import type { AssistantMessage } from "@/helpers/assistant/types";

export default defineComponent({
  name: "EventAssistantMessage",
  components: { EventAssistantIcon, EventAssistantActionCard, EventAssistantVendorCard },
  props: {
    message: { type: Object as PropType<AssistantMessage>, required: true },
    eventId: { type: Number, required: true },
  },
  emits: ["ask", "navigate"],
});
</script>
