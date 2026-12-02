<template>
  <svg class="gi" viewBox="0 0 24 24" aria-hidden="true" v-html="path"></svg>
</template>

<script lang="ts">
import { defineComponent } from "vue";

/** Line icons from the approved mock; colour is always currentColor (follows the text contrast of its parent). */
const PATHS: Record<string, string> = {
  check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
  edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
  send: '<path d="M21 3L10 14"/><path d="M21 3l-7 18-4-7-7-4z"/>',
  clock: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
  users: '<circle cx="9" cy="8.5" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 5.2a3.4 3.4 0 010 6.6M18.5 14.8c1.7.7 2.7 2.4 3 5.2"/>',
  phone: '<path d="M5 3.5h3.5l1.8 4.6-2.3 1.4a11 11 0 006.5 6.5l1.4-2.3 4.6 1.8V19a1.5 1.5 0 01-1.5 1.5C10.7 20.5 3.5 13.3 3.5 5A1.5 1.5 0 015 3.5z"/>',
  wa: '<path d="M4 20l1.3-4A8 8 0 1112 20a8 8 0 01-3.9-1z"/><path d="M9 9.5c.3 2.3 2.2 4.3 4.5 4.8l1-1.3"/>',
  spark: '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
  x: '<path d="M6 6l12 12M18 6L6 18"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  chev: '<path d="M15 6l-6 6 6 6"/>',
  shield: '<path d="M12 3l7.5 3v5.5c0 4.6-3.2 8.2-7.5 9.5-4.3-1.3-7.5-4.9-7.5-9.5V6z"/><path d="M8.8 12l2.3 2.3 4.2-4.6"/>',
  download: '<path d="M12 4v11M7 10.5l5 5 5-5M4.5 19.5h15"/>',
  table: '<rect x="3.5" y="5" width="17" height="14" rx="2.5"/><path d="M3.5 10h17M9.5 10v9"/>',
  alert: '<path d="M12 3.5L2.8 19.5h18.4z"/><path d="M12 10v4M12 17h.01"/>',
  bell: '<path d="M6 16.5V11a6 6 0 1112 0v5.5l1.5 2h-15z"/><path d="M10 20.5a2.2 2.2 0 004 0"/>',
  eye: '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
  pause: '<path d="M9 5.5v13M15 5.5v13"/>',
  lock: '<rect x="5" y="10.5" width="14" height="10" rx="2.5"/><path d="M8 10.5V8a4 4 0 018 0v2.5"/>',
  chat: '<path d="M4 5h16v11H8l-4 4z"/>',
  undo: '<path d="M4 10h10.5a5.5 5.5 0 110 11H10"/><path d="M8 6L4 10l4 4"/>',
  sms: '<rect x="3.5" y="5.5" width="17" height="13" rx="2.5"/><path d="M3.5 8.5L12 13.5l8.5-5"/>',
};

export default defineComponent({
  name: "MessagesIcon",
  props: { name: { type: String, required: true } },
  computed: {
    path(): string {
      return PATHS[this.name] || "";
    },
  },
});
</script>
