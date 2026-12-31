<template>
  <MessagesSheetFrame title="הוספת הודעה" size="narrow" @close="$emit('close')">
    <p class="sub" style="margin-bottom: 12px">הודעה חד-פעמית, מעבר למסע הקבוע. כל הודעה נספרת במכסה של מי שמקבל אותה.</p>
    <div v-for="l in items" :key="l.key" class="pick-msg" role="button" tabindex="0" @click="$emit('compose', l.key)" @keydown.enter="$emit('compose', l.key)">
      <span class="ico" aria-hidden="true">{{ l.ico }}</span>
      <span class="grow"><b>{{ l.name }}</b><small>{{ l.desc }}</small></span>
      <MessagesIcon name="chev" />
    </div>
  </MessagesSheetFrame>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesSheetFrame from "./MessagesSheetFrame.vue";
import MessagesIcon from "./MessagesIcon.vue";
import { LIBRARY, LibraryItem } from "@/helpers/messaging/journey";
import { gm } from "@/helpers/messaging/store";

export default defineComponent({
  name: "MessagesLibrarySheet",
  components: { MessagesSheetFrame, MessagesIcon },
  emits: ["close", "compose"],
  computed: {
    items(): LibraryItem[] {
      const giftOn = Boolean(gm.overview?.event.vars?.gift_link);
      return LIBRARY.filter((item) => item.key !== "gift_link" || giftOn);
    },
  },
});
</script>
