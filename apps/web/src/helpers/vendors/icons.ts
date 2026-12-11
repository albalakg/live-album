/* Inline SVG icons for the vendors UI. All use currentColor, so CSS decides light-on-dark / dark-on-light. */
const s = (d: string, extra = "") =>
  `<svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"${extra}>${d}</svg>`;

export const CATEGORY_ICONS: Record<string, string> = {
  venue: s('<path d="M3 20h18"/><path d="M5 20V9l7-5 7 5v11"/><path d="M10 20v-5h4v5"/><path d="M8.5 11h1M14.5 11h1"/>'),
  catering: s('<path d="M7 3v8a2 2 0 0 0 2 2h0V21"/><path d="M5 3v6a2 2 0 0 0 2 2M11 3v6a2 2 0 0 1-2 2"/><path d="M17 21V3c-2 1.5-3 4-3 7h3"/>'),
  photo: s('<path d="M4 8h3l1.5-2h7L17 8h3v11H4z"/><circle cx="12" cy="13.2" r="3.4"/>'),
  video: s('<rect x="3" y="6.5" width="12.5" height="11" rx="2"/><path d="M15.5 10.5 21 7.5v9l-5.5-3"/>'),
  dj: s('<path d="M4 15v-3a8 8 0 0 1 16 0v3"/><rect x="3.5" y="14" width="4" height="6" rx="1.5"/><rect x="16.5" y="14" width="4" height="6" rx="1.5"/>'),
  band: s('<path d="M9 18V5l11-2v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/>'),
  flowers: s('<circle cx="12" cy="8" r="2.2"/><path d="M12 5.8c0-2 1.5-3 2.6-2.4 1.2.7.9 2.8-.4 3.6M12 5.8c0-2-1.5-3-2.6-2.4-1.2.7-.9 2.8.4 3.6M9.8 8.6c-1.8.8-3.4.2-3.4-1.1s2-2 3.5-1.4M14.2 8.6c1.8.8 3.4.2 3.4-1.1s-2-2-3.5-1.4"/><path d="M12 10.2V21M12 16c-2.6 0-4-1.6-4-3.4 2.4 0 4 1.4 4 3.4ZM12 18c2.6 0 4-1.6 4-3.4-2.4 0-4 1.4-4 3.4Z"/>'),
  makeup: s('<path d="M14.5 3.5 20.5 9.5 11 19l-6-6z"/><path d="M5 13l-1.5 7.5L11 19"/><path d="M12 6l6 6"/>'),
  attractions: s('<circle cx="12" cy="10" r="6.5"/><path d="M12 3.5v13M5.5 10h13M7.4 5.4l9.2 9.2M16.6 5.4l-9.2 9.2"/><path d="M8 21l4-4.5 4 4.5"/>'),
  cake: s('<path d="M4 21h16"/><path d="M5 21v-7h14v7"/><path d="M5 16.5c1.4 1 2.8 1 4.2 0 1.4 1 2.8 1 4.2 0 1.4 1 2.8 1 4.2 0"/><path d="M12 14v-3M12 8.5c-.8-.9-.8-1.9 0-3 .8 1.1.8 2.1 0 3Z"/><path d="M7 14v-2h10v2"/>'),
  sound: s('<rect x="6" y="3" width="12" height="18" rx="2"/><circle cx="12" cy="14" r="3.2"/><circle cx="12" cy="7.2" r="1.2"/>'),
  print: s('<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>'),
};

export const ICONS = {
  heart: s('<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z"/>'),
  heartFill: s('<path fill="currentColor" d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z"/>'),
  star: s('<path fill="currentColor" stroke="none" d="m12 3.5 2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.9z"/>'),
  pin: s('<path d="M12 21s-6.5-6-6.5-11a6.5 6.5 0 0 1 13 0c0 5-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.3"/>'),
  verified: s('<path d="m12 3 2.3 1.7 2.8-.1.9 2.7 2.3 1.6-.9 2.7.9 2.7-2.3 1.6-.9 2.7-2.8-.1L12 21l-2.3-1.7-2.8.1-.9-2.7L3.7 15l.9-2.7-.9-2.7L6 8l.9-2.7 2.8.1z"/><path d="m8.8 12.2 2.2 2.2 4.2-4.4"/>'),
  check: s('<circle cx="12" cy="12" r="9"/><path d="m8 12.3 2.7 2.7L16.2 9.5"/>'),
  calendar: s('<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 9.5h17M8 3v4M16 3v4"/>'),
  calendarOk: s('<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 9.5h17M8 3v4M16 3v4"/><path d="m9 14.5 2 2 4-4"/>'),
  calendarBusy: s('<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 9.5h17M8 3v4M16 3v4"/><path d="m9.5 12.5 5 5M14.5 12.5l-5 5"/>'),
  search: s('<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>'),
  sparkle: s('<path fill="currentColor" stroke="none" d="M12 2.5 13.8 8 19.5 10 13.8 12 12 17.5 10.2 12 4.5 10 10.2 8z"/><path fill="currentColor" stroke="none" d="M18.5 15.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8z"/>'),
  edit: s('<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>'),
  send: s('<path d="M21 3 3 10.5l7 2.5 2.5 7z"/><path d="m21 3-11 10"/>'),
  chat: s('<path d="M4 19.5 5.3 16A8 8 0 1 1 8 18.7z"/><path d="M9 10.5h6M9 13.5h4"/>'),
  phone: s('<path d="M5 4h3.5l1.7 4.3-2.2 1.4a11 11 0 0 0 6.3 6.3l1.4-2.2L20 15.5V19a1.5 1.5 0 0 1-1.6 1.5A16.5 16.5 0 0 1 3.5 5.6 1.5 1.5 0 0 1 5 4Z"/>'),
  trash: s('<path d="M4 7h16M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/><path d="M10 11v5M14 11v5"/>'),
  close: s('<path d="M6 6l12 12M18 6 6 18"/>'),
  filter: s('<path d="M4 5h16l-6 7.5V19l-4 1.5v-8z"/>'),
  users: s('<circle cx="9" cy="8" r="3.2"/><path d="M3.5 19.5a5.5 5.5 0 0 1 11 0"/><circle cx="17" cy="9" r="2.5"/><path d="M15.5 14.2a4.5 4.5 0 0 1 5 4.3"/>'),
  wallet: s('<path d="M3.5 8.5h17v10a1.5 1.5 0 0 1-1.5 1.5h-14A1.5 1.5 0 0 1 3.5 18.5z"/><path d="M3.5 8.5l1.8-3.2A1.5 1.5 0 0 1 6.6 4.5h10.8a1.5 1.5 0 0 1 1.3.8L20.5 8.5"/><circle cx="16.5" cy="13.5" r="1.4"/>'),
  palette: s('<path d="M12 3.5a8.5 8.5 0 1 0 0 17c1.3 0 1.8-1 1.3-2-.6-1.2.1-2.5 1.5-2.5h2.2a3.5 3.5 0 0 0 3.5-3.5c0-5-3.8-9-8.5-9Z"/><circle cx="7.8" cy="11" r="1"/><circle cx="10.5" cy="7.5" r="1"/><circle cx="15" cy="7.8" r="1"/>'),
  party: s('<path d="M4 20 8.5 8.5l7 7z"/><path d="M13.5 4.5c.5 1.5.2 2.6-.8 3.4M17 9.5c1.3-.6 2.5-.4 3.5.5M15.5 3.5l.5 1M20 6l-1 .5M19.5 13l-1-.3"/>'),
  plus: s('<path d="M12 5v14M5 12h14"/>'),
  link: s('<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7L11.5 6.8"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1.5-1.5"/>'),
  arrowLeft: s('<path d="M19 12H5M11 6l-6 6 6 6"/>'),
  arrowRight: s('<path d="M5 12h14M13 6l6 6-6 6"/>'),
  clock: s('<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>'),
  shield: s('<path d="M12 3 5 6v5.5c0 4.4 3 7.9 7 9.5 4-1.6 7-5.1 7-9.5V6z"/><path d="m9 12 2 2 4-4"/>'),
  megaphone: s('<path d="M4 10v4h3l7 4V6L7 10z"/><path d="M17.5 9.5a3.5 3.5 0 0 1 0 5"/>'),
  externalLink: s('<path d="M14 4h6v6"/><path d="M20 4 11 13"/><path d="M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>'),
  info: s('<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'),
  reset: s('<path d="M4.5 12a7.5 7.5 0 1 0 2.2-5.3L4.5 9"/><path d="M4.5 4.5V9H9"/>'),
  budget: s('<circle cx="12" cy="12" r="8.5"/><path d="M14.8 9.2c-.5-.9-1.6-1.4-2.8-1.4-1.6 0-2.8.9-2.8 2.1 0 2.9 5.8 1.5 5.8 4.3 0 1.2-1.3 2.1-3 2.1-1.3 0-2.5-.6-3-1.6M12 6.5v1.3M12 16.2v1.3"/>'),
};

export function categoryIcon(key: string | null | undefined): string {
  return (key && CATEGORY_ICONS[key]) || CATEGORY_ICONS.venue;
}
