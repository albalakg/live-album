/**
 * Save the Date — shared content model (mock).
 * Designs only change placement/styling; content + element toggles stay stable.
 */
(function (global) {
  "use strict";

  const DESIGNS = [
    {
      id: "classic",
      he: "קלאסי",
      desc: "כרטיס ממורכז על רקע רך",
      swatches: ["#f3efe6", "#1c1914", "#9a7b4f"],
    },
    {
      id: "bleed",
      he: "תמונה מלאה",
      desc: "תמונה מקצה לקצה עם טקסט מעליה",
      swatches: ["#1a1510", "#f5efe6", "#c4a574"],
    },
    {
      id: "split",
      he: "מפוצל",
      desc: "תמונה ופרטים זה לצד זה",
      swatches: ["#e8e2d6", "#243028", "#6b8f71"],
    },
    {
      id: "date-hero",
      he: "תאריך גדול",
      desc: "המספרים הם העוגן הוויזואלי",
      swatches: ["#f7f4ef", "#0f1c2e", "#d4784a"],
    },
    {
      id: "frame",
      he: "מסגרת",
      desc: "כרטיס מקושט לחתונה וברית",
      swatches: ["#faf6f0", "#3d2c1e", "#b08d57"],
    },
    {
      id: "night",
      he: "לילה",
      desc: "כהה, רומנטי, ניגודיות גבוהה",
      swatches: ["#0c0e14", "#e8e4dc", "#8fa8c4"],
    },
  ];

  const ELEMENTS = [
    { id: "title", he: "שמות / כותרת", locked: true },
    { id: "date", he: "תאריך", locked: true },
    { id: "countdown", he: "ספירה לאחור" },
    { id: "photo", he: "תמונת כיסוי" },
    { id: "message", he: "משפט אישי" },
    { id: "venue", he: "מקום + ניווט" },
    { id: "calendar", he: "שמירה ליומן" },
    { id: "rsvp", he: "אישור הגעה" },
    { id: "share", he: "שיתוף" },
    { id: "teaser", he: "טיזר הזמנה מלאה" },
  ];

  const DEFAULT_COVER =
    "data:image/svg+xml," +
    encodeURIComponent(
      `<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="1600" viewBox="0 0 1200 1600">
        <defs>
          <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stop-color="#c4b5a0"/>
            <stop offset="45%" stop-color="#8a7355"/>
            <stop offset="100%" stop-color="#3d3228"/>
          </linearGradient>
        </defs>
        <rect width="1200" height="1600" fill="url(#g)"/>
        <circle cx="420" cy="520" r="180" fill="#000" opacity="0.08"/>
        <circle cx="780" cy="980" r="260" fill="#fff" opacity="0.06"/>
        <text x="600" y="820" text-anchor="middle" fill="#f5efe6" font-family="Georgia,serif" font-size="42" opacity="0.55">Save the Date</text>
      </svg>`
    );

  function defaultState() {
    return {
      design: "classic",
      slug: "amit-gal-2027",
      published: false,
      content: {
        kicker: "שמרו את התאריך",
        title: "עמית וגל",
        eventDate: "2027-06-10T19:00",
        endDate: "",
        dateHe: "ה׳ בסיון תשפ״ז",
        venue: "אחוזת הזית",
        city: "כפר הס",
        waze: "https://waze.com/ul?q=%D7%90%D7%97%D7%95%D7%96%D7%AA%20%D7%94%D7%96%D7%99%D7%AA%20%D7%9B%D7%A4%D7%A8%20%D7%94%D7%A1",
        maps: "https://maps.google.com/?q=%D7%90%D7%97%D7%95%D7%96%D7%AA%20%D7%94%D7%96%D7%99%D7%AA%20%D7%9B%D7%A4%D7%A8%20%D7%94%D7%A1",
        message: "נשמח לחגוג איתכם את היום הגדול שלנו",
        cover: DEFAULT_COVER,
        teaserText: "בקרוב תגיע הזמנה מלאה",
        teaserUrl: "",
        rsvpHeading: "מאשרים הגעה?",
        calendarNote: "החתונה של עמית וגל",
      },
      elements: {
        title: true,
        date: true,
        countdown: true,
        photo: true,
        message: true,
        venue: true,
        calendar: true,
        rsvp: true,
        share: true,
        teaser: true,
      },
    };
  }

  function clone(obj) {
    return JSON.parse(JSON.stringify(obj));
  }

  function loadState(key) {
    try {
      const raw = localStorage.getItem(key);
      if (!raw) return defaultState();
      const parsed = JSON.parse(raw);
      const base = defaultState();
      return {
        ...base,
        ...parsed,
        content: { ...base.content, ...(parsed.content || {}) },
        elements: { ...base.elements, ...(parsed.elements || {}) },
      };
    } catch {
      return defaultState();
    }
  }

  function saveState(key, state) {
    try {
      localStorage.setItem(key, JSON.stringify(state));
    } catch {
      /* ignore */
    }
  }

  function formatGregorian(iso) {
    if (!iso) return "";
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return "";
    return new Intl.DateTimeFormat("he-IL", {
      weekday: "long",
      day: "numeric",
      month: "long",
      year: "numeric",
    }).format(d);
  }

  function formatTime(iso) {
    if (!iso) return "";
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return "";
    return new Intl.DateTimeFormat("he-IL", {
      hour: "2-digit",
      minute: "2-digit",
    }).format(d);
  }

  function countdownParts(iso) {
    const target = new Date(iso).getTime();
    const now = Date.now();
    let diff = Math.max(0, target - now);
    const days = Math.floor(diff / 86400000);
    diff -= days * 86400000;
    const hours = Math.floor(diff / 3600000);
    diff -= hours * 3600000;
    const mins = Math.floor(diff / 60000);
    diff -= mins * 60000;
    const secs = Math.floor(diff / 1000);
    return { days, hours, mins, secs, ended: target <= now };
  }

  function pad(n) {
    return String(n).padStart(2, "0");
  }

  function publicUrl(slug) {
    return `https://snapshare.app/h/${encodeURIComponent(slug || "demo")}`;
  }

  function whatsappShareUrl(state) {
    const c = state.content;
    const text = `שמרו את התאריך ✨\n${c.title}\n${formatGregorian(c.eventDate)}\n${publicUrl(state.slug)}`;
    return `https://wa.me/?text=${encodeURIComponent(text)}`;
  }

  function designById(id) {
    return DESIGNS.find((d) => d.id === id) || DESIGNS[0];
  }

  global.StdModel = {
    DESIGNS,
    ELEMENTS,
    DEFAULT_COVER,
    defaultState,
    clone,
    loadState,
    saveState,
    formatGregorian,
    formatTime,
    countdownParts,
    pad,
    publicUrl,
    whatsappShareUrl,
    designById,
    STORAGE_KEY: "snapshare.std.mock.v1",
    RSVP_KEY: "snapshare.std.mock.rsvp.v1",
  };
})(window);
