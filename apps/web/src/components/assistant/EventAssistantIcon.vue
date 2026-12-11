<template>
  <svg class="ea-ico" viewBox="0 0 24 24" :width="size" :height="size" aria-hidden="true" focusable="false" v-html="path"></svg>
</template>

<script lang="ts">
import { defineComponent } from "vue";

/** Line icons from the approved mock. Static strings only; colour is always currentColor (follows its surface). */
const S = 'stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';
const PATHS: Record<string, string> = {
  spark: '<path d="M12 3.5l1.9 5.1 5.1 1.9-5.1 1.9L12 17.5l-1.9-5.1L5 10.5l5.1-1.9L12 3.5z" fill="currentColor"/><path d="M18.5 15.5l.8 2.1 2.1.8-2.1.8-.8 2.1-.8-2.1-2.1-.8 2.1-.8.8-2.1z" fill="currentColor"/>',
  plus: `<path d="M12 5v14M5 12h14" ${S}/>`,
  close: `<path d="M6 6l12 12M18 6 6 18" ${S}/>`,
  hist: `<path d="M4 12a8 8 0 1 0 2.4-5.7M4 4v4.5h4.5M12 8v4.3l2.8 1.7" ${S}/>`,
  arrow: `<path d="M19 12H5m6-6-6 6 6 6" ${S}/>`,
  check: `<path d="m5 12.5 4.5 4.5L19 7.5" ${S} stroke-width="2.4"/>`,
  guests: `<circle cx="9" cy="8" r="3.2" ${S}/><path d="M3.5 19c.4-3.2 2.6-5 5.5-5s5.1 1.8 5.5 5M16 5.2a3.2 3.2 0 0 1 0 5.8M17.5 14.4c1.9.5 3 2.1 3.2 4.6" ${S}/>`,
  message: `<path d="M4 5h16v10H9l-5 4V5z" ${S}/>`,
  seating: `<circle cx="12" cy="12" r="5" ${S}/><path d="M12 3v2.5M12 18.5V21M3 12h2.5M18.5 12H21" ${S}/>`,
  tasks: `<rect x="4" y="4" width="16" height="16" rx="4" ${S}/><path d="m8.5 12.3 2.3 2.3 4.7-5" ${S}/>`,
  budget: `<circle cx="12" cy="12" r="8.5" ${S}/><path d="M9.5 9.6c.4-1 1.3-1.5 2.5-1.5 1.4 0 2.4.7 2.4 1.8 0 2.4-4.9 1.2-4.9 3.8 0 1 1 1.8 2.5 1.8 1.2 0 2.1-.5 2.5-1.5M12 6.5v1.6M12 15.7v1.8" ${S} stroke-width="1.8"/>`,
  vendors: `<path d="M4 9.5 5.5 5h13L20 9.5M4 9.5h16v9.5H4V9.5zM9.5 19v-5h5v5" ${S}/>`,
  send: `<path d="M4 12 20 4l-4 16-4-6-8-2z" ${S}/>`,
  trash: `<path d="M5 7h14M9.5 7V5h5v2M7 7l.8 12h8.4L17 7" ${S}/>`,
  star: '<path d="m12 4 2.4 5 5.4.7-4 3.8 1 5.4L12 16.2 7.2 18.9l1-5.4-4-3.8 5.4-.7L12 4z" fill="currentColor"/>',
  shield: `<path d="M12 3.5 19 6v5.5c0 4.2-2.8 7.2-7 9-4.2-1.8-7-4.8-7-9V6l7-2.5z" ${S}/><path d="m9 12 2.2 2.2L15.2 10" ${S}/>`,
  db: `<ellipse cx="12" cy="6.5" rx="7" ry="3" ${S}/><path d="M5 6.5v11c0 1.7 3.1 3 7 3s7-1.3 7-3v-11M5 12c0 1.7 3.1 3 7 3s7-1.3 7-3" ${S}/>`,
  clock: `<circle cx="12" cy="12" r="8.5" ${S}/><path d="M12 7.5V12l3 2" ${S}/>`,
  pin: `<path d="M12 21s6.5-5.6 6.5-11A6.5 6.5 0 0 0 5.5 10c0 5.4 6.5 11 6.5 11z" ${S}/><circle cx="12" cy="10" r="2.3" ${S}/>`,
  edit: `<path d="M4 20h4L19 9l-4-4L4 16z" ${S}/><path d="M13.5 6.5l4 4" ${S}/>`,
  phone: `<path d="M5 3.5h3.5l1.8 4.6-2.3 1.4a11 11 0 006.5 6.5l1.4-2.3 4.6 1.8V19a1.5 1.5 0 01-1.5 1.5C10.7 20.5 3.5 13.3 3.5 5A1.5 1.5 0 015 3.5z" ${S}/>`,
  search: `<circle cx="11" cy="11" r="6.5" ${S}/><path d="m16 16 4 4" ${S}/>`,
  help: `<circle cx="12" cy="12" r="8.5" ${S}/><path d="M9.8 9.5a2.3 2.3 0 0 1 4.4.9c0 1.6-2.2 2-2.2 3.4M12 17h.01" ${S}/>`,
};
PATHS.rsvp = PATHS.guests;
PATHS.chat = PATHS.message;

export default defineComponent({
  name: "EventAssistantIcon",
  props: {
    name: { type: String, required: true },
    size: { type: Number, default: 18 },
  },
  computed: {
    path(): string {
      return PATHS[this.name] || PATHS.spark;
    },
  },
});
</script>
