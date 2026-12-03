<template>
  <section class="people-filter-bar" aria-label="סינון לפי אנשים">
    <div class="pf-head">
      <div class="pf-title">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <circle cx="9" cy="8" r="3.2" />
          <circle cx="16.5" cy="9.5" r="2.4" />
          <path d="M3.5 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5" />
          <path d="M13.2 19c.3-2.2 1.7-3.5 3.5-3.5 1.3 0 2.4.7 3 1.9" />
        </svg>
        <span>סינון לפי אנשים</span>
        <span class="pf-tag">פרימיום</span>
      </div>
      <template v-if="mode === 'ready' || mode === 'indexing'">
        <span class="pf-spacer" />
        <span class="pf-meta">{{ metaText }}</span>
        <button
          type="button"
          class="pf-all-btn"
          :aria-expanded="panelOpen"
          aria-controls="people-filter-panel"
          @click="$emit('toggle-panel', !panelOpen)"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="11" cy="11" r="6.5" />
            <path d="M16 16l4.5 4.5" />
          </svg>
          <span>כל האנשים ({{ people.length }})</span>
        </button>
      </template>
    </div>

    <!-- Not Premium: blurred teaser + upgrade, never an empty area. -->
    <div v-if="mode === 'locked'" class="pf-locked">
      <div class="pf-ghosts" aria-hidden="true">
        <span v-for="n in 7" :key="n" class="pf-ghost" :style="ghostStyle(n)" />
      </div>
      <div class="pf-locked__txt">
        <strong>למצוא את כל התמונות של כל אחד, בלי לדפדף</strong>
        <span>זיהוי פנים וסינון לפי אנשים זמינים בחבילת פרימיום. כל שאר הניהול נשאר כמו שהוא.</span>
      </div>
      <router-link class="pf-btn pf-btn--dark" to="/event/plan">שדרוג לפרימיום</router-link>
    </div>

    <p v-else-if="mode === 'empty'" class="pf-empty">
      עוד לא זוהו אנשים באלבום. כשיעלו תמונות עם פנים, הם יופיעו כאן אוטומטית.
    </p>

    <div v-else-if="mode === 'failed'" class="pf-error" role="status">
      <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M12 4l9 16H3z" />
        <path d="M12 10v4M12 17v.5" />
      </svg>
      <span>זיהוי הפנים נכשל. הקבצים עצמם לא נפגעו.</span>
      <span class="pf-spacer" />
      <button type="button" class="pf-btn pf-btn--dark pf-btn--sm" :disabled="busy" @click="$emit('retry')">
        ניסיון זיהוי מחדש
      </button>
    </div>

    <p v-else-if="mode === 'loading'" class="pf-empty">טוענים אנשים…</p>

    <template v-else>
      <div v-if="mode === 'indexing'" class="pf-progress" role="status">
        <span class="pf-progress__bar" aria-hidden="true"><i /></span>
        <span>מזהים פנים… אפשר לסנן כבר עכשיו. אנשים נוספים ייכנסו לשורה לבד.</span>
      </div>

      <div class="pf-strip" role="group" aria-label="אנשים באלבום">
        <div v-for="p in strip" :key="p.id" class="pf-chip-wrap">
          <button
            type="button"
            class="pf-chip"
            :class="{ 'is-unnamed': unnamed(p) }"
            :aria-pressed="isSel(p.id)"
            :title="chipTitle(p)"
            @click="$emit('toggle', p.id)"
          >
            <span class="pf-av-wrap">
              <PersonFaceAvatar :person="p" size="lg" />
              <span v-if="isSel(p.id)" class="pf-tick" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
              </span>
              <span v-if="p.is_hidden" class="pf-eye" title="מוסתר מאורחים" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                  <path d="M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6z" />
                  <path d="M4 4l16 16" />
                </svg>
              </span>
            </span>
            <span class="pf-nm">{{ p.name }}</span>
            <span class="pf-ct">{{ counts[p.id] || 0 }}</span>
          </button>
          <button
            v-if="isSel(p.id)"
            type="button"
            class="pf-kebab"
            :aria-label="`ניהול ${p.name}: שינוי שם, מיזוג, הסתרה`"
            @click="$emit('manage', p.id)"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <circle cx="5" cy="12" r="2" />
              <circle cx="12" cy="12" r="2" />
              <circle cx="19" cy="12" r="2" />
            </svg>
          </button>
        </div>
        <template v-if="mode === 'indexing'">
          <span v-for="n in 4" :key="'sk' + n" class="pf-skeleton" aria-hidden="true"><i /><u /></span>
        </template>
      </div>

      <div v-if="selected.length || special" class="pf-active">
        <span class="pf-active__lab">מסננים לפי:</span>
        <span v-if="special === 'none'" class="pf-fchip">
          ללא אנשים מזוהים
          <button type="button" aria-label="הסרת הסינון" @click="$emit('clear')">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
          </button>
        </span>
        <span v-for="id in selected" :key="'f' + id" class="pf-fchip">
          {{ nameOf(id) }}
          <button type="button" :aria-label="`הסרת ${nameOf(id)} מהסינון`" @click="$emit('toggle', id)">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
          </button>
        </span>
        <template v-if="selected.length > 1">
          <div class="pf-seg" role="group" aria-label="אופן ההתאמה">
            <button
              type="button"
              :class="{ on: matchMode === 'any' }"
              :aria-pressed="matchMode === 'any'"
              @click="$emit('set-mode', 'any')"
            >
              אחד מהם
            </button>
            <button
              type="button"
              :class="{ on: matchMode === 'all' }"
              :aria-pressed="matchMode === 'all'"
              @click="$emit('set-mode', 'all')"
            >
              כולם יחד
            </button>
          </div>
          <button type="button" class="pf-btn pf-btn--ghost pf-btn--sm" @click="$emit('merge-selected')">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M6 4v5a4 4 0 004 4h4a4 4 0 014 4v3M18 4v5a4 4 0 01-4 4" />
              <path d="M15 17l3 3 3-3" />
            </svg>
            <span>זה אותו אדם? מיזוג</span>
          </button>
        </template>
        <span class="pf-spacer" />
        <button type="button" class="pf-link" @click="$emit('clear')">נקה סינון</button>
      </div>

      <!-- On phones the full list is a bottom sheet, moved to <body> so it sits above the app bar and floating buttons. -->
      <Teleport to="body" :disabled="!isPhone">
      <div v-if="panelOpen" class="pf-scrim" aria-hidden="true" @click="$emit('toggle-panel', false)" />
      <div
        v-if="panelOpen"
        id="people-filter-panel"
        class="pf-panel"
        role="region"
        aria-label="כל האנשים באלבום"
        @keydown.esc="$emit('toggle-panel', false)"
      >
        <div class="pf-panel__top">
          <label class="pf-search">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <circle cx="11" cy="11" r="6.5" />
              <path d="M16 16l4.5 4.5" />
            </svg>
            <input
              ref="search"
              v-model="query"
              type="search"
              placeholder="חיפוש אדם לפי שם"
              aria-label="חיפוש אדם לפי שם"
            />
          </label>
          <button type="button" class="pf-btn pf-btn--ghost pf-btn--sm" @click="$emit('toggle-panel', false)">
            סגירה
          </button>
        </div>

        <div v-if="unnamedCount && !query" class="pf-banner">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 11v5M12 8v.5" />
          </svg>
          <span
            >{{ unnamedCount }} אנשים בלי שם. לחצו על העיפרון ותנו להם שם, ואז קל יותר למצוא אותם
            (והאורחים רואים את השם).</span
          >
        </div>

        <div v-for="sec in sections" :key="sec.key" class="pf-sec">
          <h4>
            {{ sec.title }} ({{ sec.people.length }})
            <span v-if="sec.note" class="pf-sec__note">{{ sec.note }}</span>
          </h4>
          <div class="pf-grid">
            <div v-for="p in sec.people" :key="p.id" class="pf-row" :class="{ on: isSel(p.id) }">
              <button
                type="button"
                class="pf-row__pick"
                :aria-pressed="isSel(p.id)"
                @click="$emit('toggle', p.id)"
              >
                <PersonFaceAvatar :person="p" size="md" />
                <span class="pf-row__meta">
                  <span class="pf-row__nm" :class="{ unn: unnamed(p) }">{{ p.name }}</span>
                  <span class="pf-row__ct"
                    >{{ filesText(counts[p.id] || 0) }}<template v-if="unnamed(p)"> · תנו שם</template>
                    <span v-if="p.is_hidden" class="pf-hid">מוסתר מאורחים</span></span
                  >
                </span>
              </button>
              <button
                type="button"
                class="pf-row__act"
                :aria-label="`ניהול ${p.name}`"
                @click="$emit('manage', p.id)"
              >
                <svg v-if="unnamed(p)" viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M4 20l4-1 11-11-3-3L5 16z" />
                </svg>
                <svg v-else viewBox="0 0 24 24" aria-hidden="true" class="is-dots">
                  <circle cx="5" cy="12" r="2" />
                  <circle cx="12" cy="12" r="2" />
                  <circle cx="19" cy="12" r="2" />
                </svg>
              </button>
            </div>
          </div>
        </div>

        <div v-if="!query" class="pf-sec">
          <h4>מיוחד</h4>
          <button
            type="button"
            class="pf-special"
            :aria-pressed="special === 'none'"
            @click="$emit('set-special', special === 'none' ? null : 'none')"
          >
            ללא אנשים מזוהים ({{ noneCount }})
          </button>
        </div>
        <p v-if="query && !sections.length" class="pf-empty">לא נמצא אדם בשם «{{ query }}».</p>
      </div>
      </Teleport>
    </template>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import PersonFaceAvatar from "@/components/event/people/PersonFaceAvatar.vue";
import {
  filesLabel,
  isUnclear,
  isUnnamed,
  pastelFor,
  stripOrder,
  type FilterPerson,
  type PeopleMatchMode,
  type PeopleSpecial,
} from "@/helpers/peopleFilter";

type Section = { key: string; title: string; note?: string; people: FilterPerson[] };
export type PeopleBarMode = "locked" | "loading" | "empty" | "failed" | "indexing" | "ready";

export default defineComponent({
  name: "PeopleFilterBar",
  components: { PersonFaceAvatar },
  props: {
    mode: { type: String as PropType<PeopleBarMode>, required: true },
    people: { type: Array as PropType<FilterPerson[]>, default: () => [] },
    counts: { type: Object as PropType<Record<number, number>>, default: () => ({}) },
    selected: { type: Array as PropType<number[]>, default: () => [] },
    matchMode: { type: String as PropType<PeopleMatchMode>, default: "any" },
    special: { type: String as PropType<PeopleSpecial>, default: null },
    panelOpen: { type: Boolean, default: false },
    noneCount: { type: Number, default: 0 },
    busy: { type: Boolean, default: false },
  },
  emits: ["toggle", "set-mode", "set-special", "clear", "toggle-panel", "manage", "merge-selected", "retry"],
  data() {
    return {
      query: "",
      isPhone: false as boolean,
      phoneMq: null as MediaQueryList | null,
    };
  },
  mounted() {
    if (typeof window === "undefined" || !window.matchMedia) return;
    this.phoneMq = window.matchMedia("(max-width: 900px)");
    this.isPhone = this.phoneMq.matches;
    this.phoneMq.addEventListener("change", this.onPhoneChange);
  },
  beforeUnmount() {
    this.phoneMq?.removeEventListener("change", this.onPhoneChange);
  },
  computed: {
    strip(): FilterPerson[] {
      return stripOrder(this.people, this.counts);
    },
    namedCount(): number {
      return this.people.filter((p) => !isUnnamed(p) && !isUnclear(p)).length;
    },
    unnamedCount(): number {
      return this.people.filter((p) => isUnnamed(p) && !isUnclear(p)).length;
    },
    metaText(): string {
      if (this.mode === "indexing") return "מזהים פנים…";
      return `${this.namedCount} בשם · ${this.unnamedCount} ללא שם`;
    },
    sections(): Section[] {
      const q = this.query.trim();
      const match = (p: FilterPerson) => !q || String(p.name || "").includes(q);
      const ordered = this.strip.filter(match);
      const unclear = this.people
        .filter((p) => isUnclear(p) && match(p))
        .sort((a, b) => (this.counts[b.id] || 0) - (this.counts[a.id] || 0));
      const out: Section[] = [
        { key: "named", title: "עם שם", people: ordered.filter((p) => !isUnnamed(p)) },
        { key: "unnamed", title: "בלי שם", people: ordered.filter((p) => isUnnamed(p)) },
        {
          key: "unclear",
          title: "פנים לא ברורות",
          note: "בדרך כלל אנשים מטושטשים ברקע · לא מוצגים לאורחים · אפשר למזג לאדם הנכון",
          people: unclear,
        },
      ];
      return out.filter((s) => s.people.length > 0);
    },
  },
  watch: {
    panelOpen(open: boolean) {
      if (!open) {
        this.query = "";
        return;
      }
      this.$nextTick(() => {
        const el = this.$refs.search as HTMLInputElement | undefined;
        el?.focus({ preventScroll: true });
      });
    },
  },
  methods: {
    onPhoneChange(e: MediaQueryListEvent) {
      this.isPhone = e.matches;
    },
    isSel(id: number): boolean {
      return this.selected.includes(id);
    },
    unnamed(p: FilterPerson): boolean {
      return isUnnamed(p);
    },
    nameOf(id: number): string {
      return this.people.find((p) => p.id === id)?.name || "";
    },
    filesText(n: number): string {
      return filesLabel(n);
    },
    chipTitle(p: FilterPerson): string {
      const parts = [p.name, filesLabel(this.counts[p.id] || 0)];
      if (p.is_hidden) parts.push("מוסתר מאורחים");
      return parts.join(" · ");
    },
    ghostStyle(n: number): Record<string, string> {
      const [bg] = pastelFor(n);
      return { background: bg };
    },
  },
});
</script>

<style lang="scss" scoped>
/* The app ships a global `* { color }` reset; let descendants inherit unless a rule below sets a color. */
.people-filter-bar *,
.pf-panel * {
  color: inherit;
}

.people-filter-bar {
  background: #fff;
  border: 1px solid var(--line, rgba(22, 19, 16, 0.11));
  border-radius: 18px;
  padding: 14px 16px 12px;
  box-shadow: var(--shadow-sm, 0 8px 24px rgba(18, 16, 14, 0.08));
  color: var(--ink, #161310);
}

svg {
  fill: none;
  stroke: currentColor;
  stroke-width: 2.2;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.pf-head {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 10px;
}
.pf-title {
  font-weight: 800;
  font-size: 1rem;
  display: flex;
  align-items: center;
  gap: 8px;
  svg {
    width: 20px;
    height: 20px;
    stroke-width: 1.9;
  }
}
.pf-tag {
  background: #f3e6cc;
  color: #5a431a;
  font-size: 0.72rem;
  font-weight: 800;
  padding: 2px 8px;
  border-radius: 999px;
}
.pf-meta {
  color: var(--muted, #5e564e);
  font-size: 0.85rem;
  font-weight: 600;
}
.pf-spacer {
  flex: 1;
}

.pf-all-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: 1.5px solid var(--line, rgba(22, 19, 16, 0.11));
  background: #fff;
  color: var(--ink, #161310);
  border-radius: 999px;
  padding: 6px 12px;
  font: inherit;
  font-weight: 800;
  font-size: 0.88rem;
  cursor: pointer;
  svg {
    width: 14px;
    height: 14px;
    stroke-width: 2.6;
  }
  &:hover {
    border-color: rgba(22, 19, 16, 0.4);
  }
  &[aria-expanded="true"] {
    background: var(--deep, #12100e);
    border-color: var(--deep, #12100e);
    color: #fff;
  }
}

/* strip */
.pf-strip {
  display: flex;
  gap: 6px;
  overflow-x: auto;
  scroll-snap-type: x proximity;
  padding: 6px 2px 8px;
  scrollbar-width: thin;
}
.pf-chip-wrap {
  position: relative;
  flex: none;
}
.pf-chip {
  width: 76px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 5px;
  padding: 4px 2px 6px;
  border: 0;
  border-radius: 14px;
  background: transparent;
  color: var(--ink, #161310);
  font: inherit;
  cursor: pointer;
  scroll-snap-align: start;
  &:hover {
    background: rgba(22, 19, 16, 0.06);
  }
  &:focus-visible {
    outline: 2px solid var(--ink, #161310);
    outline-offset: 2px;
  }
  &[aria-pressed="true"] {
    background: var(--deep, #12100e);
    color: #fff;
    :deep(.person-face-avatar) {
      box-shadow: 0 0 0 2.5px #c9a36a;
    }
  }
  &[aria-pressed="true"]:hover {
    background: #2a2521;
  }
}
.pf-av-wrap {
  position: relative;
  display: block;
}
.pf-nm {
  font-size: 0.8rem;
  font-weight: 700;
  line-height: 1.2;
  max-width: 72px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.pf-chip.is-unnamed .pf-nm {
  color: #9a3036;
}
.pf-chip.is-unnamed[aria-pressed="true"] .pf-nm {
  color: #fff;
}
.pf-chip[aria-pressed="true"] .pf-nm {
  font-weight: 800;
}
.pf-ct {
  font-size: 0.72rem;
  color: var(--muted, #5e564e);
  font-weight: 600;
  line-height: 1;
}
.pf-chip[aria-pressed="true"] .pf-ct {
  color: #e9e2d6;
}
.pf-tick,
.pf-eye {
  position: absolute;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  svg {
    width: 11px;
    height: 11px;
    stroke-width: 3.2;
  }
}
.pf-tick {
  inset-block-end: -3px;
  inset-inline-end: -3px;
  background: #c9a36a;
  color: #12100e;
  border: 2px solid #12100e;
}
.pf-eye {
  inset-block-start: -3px;
  inset-inline-start: -3px;
  background: #161310;
  color: #fff;
  border: 2px solid #fff;
}
.pf-kebab {
  position: absolute;
  inset-block-start: -2px;
  inset-inline-end: -2px;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  background: #fff;
  color: #161310;
  border: 1.5px solid #12100e;
  display: grid;
  place-items: center;
  cursor: pointer;
  box-shadow: 0 2px 8px rgba(18, 16, 14, 0.2);
  svg {
    width: 14px;
    height: 14px;
    fill: currentColor;
    stroke: none;
  }
  &:hover {
    background: #f3e6cc;
  }
}

/* active filter row */
.pf-active {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
  border-top: 1px solid var(--line, rgba(22, 19, 16, 0.11));
  margin-top: 6px;
  padding-top: 12px;
}
.pf-active__lab {
  font-weight: 800;
  font-size: 0.85rem;
}
.pf-fchip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: var(--deep, #12100e);
  color: #fff;
  border-radius: 999px;
  padding: 3px 6px 3px 12px;
  padding-inline: 12px 6px;
  font-weight: 700;
  font-size: 0.88rem;
  button {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    border: 0;
    background: #fff;
    color: #12100e;
    display: grid;
    place-items: center;
    cursor: pointer;
    svg {
      width: 10px;
      height: 10px;
      stroke-width: 3.2;
    }
    &:hover {
      background: #c9a36a;
    }
  }
}
.pf-seg {
  display: inline-flex;
  background: var(--bg, #f3eee6);
  border: 1px solid var(--line, rgba(22, 19, 16, 0.11));
  border-radius: 999px;
  padding: 3px;
  button {
    border: 0;
    background: transparent;
    color: var(--ink, #161310);
    font: inherit;
    padding: 5px 12px;
    border-radius: 999px;
    font-weight: 700;
    font-size: 0.85rem;
    cursor: pointer;
    &.on {
      background: var(--deep, #12100e);
      color: #fff;
    }
    &:not(.on):hover {
      background: rgba(22, 19, 16, 0.08);
    }
  }
}
.pf-link {
  border: 0;
  background: transparent;
  color: var(--ink, #161310);
  font: inherit;
  font-weight: 800;
  font-size: 0.88rem;
  text-decoration: underline;
  text-underline-offset: 3px;
  padding: 4px 2px;
  cursor: pointer;
  &:hover {
    color: #9a3036;
  }
}

.pf-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  border-radius: 999px;
  padding: 9px 16px;
  font: inherit;
  font-weight: 800;
  font-size: 0.9rem;
  white-space: nowrap;
  cursor: pointer;
  text-decoration: none;
  border: 1.5px solid transparent;
  svg {
    width: 16px;
    height: 16px;
  }
}
.pf-btn--sm {
  padding: 6px 12px;
  font-size: 0.84rem;
}
.pf-btn--dark {
  background: var(--deep, #12100e);
  color: #fff;
  &:hover {
    background: #2a2521;
    color: #fff;
  }
}
.pf-btn--ghost {
  background: #fff;
  color: var(--ink, #161310);
  border-color: var(--line, rgba(22, 19, 16, 0.11));
  &:hover {
    border-color: rgba(22, 19, 16, 0.4);
  }
}
.pf-btn:disabled {
  background: var(--bg-2, #e8e0d4);
  color: var(--muted, #5e564e);
  cursor: not-allowed;
}

/* states */
.pf-locked {
  display: flex;
  gap: 14px;
  align-items: center;
  flex-wrap: wrap;
  border-radius: 14px;
  background: var(--bg, #f3eee6);
  padding: 14px;
}
.pf-ghosts {
  display: flex;
  gap: 8px;
  filter: blur(3px);
  opacity: 0.75;
}
.pf-ghost {
  width: 52px;
  height: 52px;
  border-radius: 50%;
  border: 2px solid #fff;
}
.pf-locked__txt {
  flex: 1;
  min-width: 220px;
  strong {
    display: block;
    font-weight: 800;
  }
  span {
    color: var(--muted, #5e564e);
    font-size: 0.9rem;
  }
}
.pf-empty {
  color: var(--muted, #5e564e);
  font-size: 0.9rem;
  font-weight: 600;
  padding: 6px 2px;
  margin: 0;
}
.pf-error {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  background: #fff1f1;
  color: #9a3036;
  border-radius: 12px;
  padding: 10px 12px;
  font-weight: 700;
  font-size: 0.9rem;
  svg {
    width: 18px;
    height: 18px;
    flex: none;
  }
}
.pf-progress {
  display: flex;
  flex-direction: column;
  gap: 4px;
  color: var(--muted, #5e564e);
  font-size: 0.85rem;
  font-weight: 600;
  margin-bottom: 2px;
}
.pf-progress__bar {
  display: block;
  height: 6px;
  border-radius: 99px;
  background: var(--bg-2, #e8e0d4);
  overflow: hidden;
  i {
    display: block;
    height: 100%;
    width: 40%;
    background: #12100e;
    border-radius: 99px;
    animation: pf-indeterminate 1.6s ease-in-out infinite;
  }
}
@keyframes pf-indeterminate {
  0% {
    transform: translateX(120%);
  }
  100% {
    transform: translateX(-260%);
  }
}
.pf-skeleton {
  flex: none;
  width: 76px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 4px 2px;
  i {
    display: block;
    width: 52px;
    height: 52px;
    border-radius: 50%;
    background: linear-gradient(90deg, #e8e0d4, #f6f1e9, #e8e0d4);
    background-size: 200% 100%;
    animation: pf-sh 1.4s linear infinite;
  }
  u {
    display: block;
    width: 44px;
    height: 9px;
    border-radius: 5px;
    background: #e8e0d4;
  }
}
@keyframes pf-sh {
  to {
    background-position: -200% 0;
  }
}

/* full list panel */
.pf-scrim {
  display: none;
}
.pf-panel {
  border-top: 1px solid var(--line, rgba(22, 19, 16, 0.11));
  margin-top: 6px;
  padding-top: 12px;
}
.pf-panel__top {
  display: flex;
  gap: 10px;
  align-items: center;
  flex-wrap: wrap;
  margin-bottom: 10px;
}
.pf-search {
  flex: 1;
  min-width: 180px;
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--bg, #f3eee6);
  border: 1.5px solid var(--line, rgba(22, 19, 16, 0.11));
  border-radius: 999px;
  padding: 7px 14px;
  svg {
    width: 16px;
    height: 16px;
    flex: none;
    stroke-width: 2.4;
  }
  input {
    border: 0;
    background: transparent;
    font: inherit;
    font-size: 0.95rem;
    font-weight: 600;
    width: 100%;
    outline: none;
    box-shadow: none;
    padding: 0;
    min-height: 0;
    border-radius: 0;
    -webkit-appearance: none;
    appearance: none;
    color: var(--ink, #161310);
    &:focus,
    &:focus-visible {
      outline: none;
      box-shadow: none;
      border: 0;
    }
    &::placeholder {
      color: var(--muted, #5e564e);
    }
  }
  &:focus-within {
    border-color: var(--ink, #161310);
  }
}
.pf-banner {
  display: flex;
  gap: 10px;
  align-items: center;
  background: #f3e6cc;
  color: #5a431a;
  border-radius: 12px;
  padding: 8px 12px;
  font-weight: 700;
  font-size: 0.86rem;
  margin-bottom: 6px;
  svg {
    width: 18px;
    height: 18px;
    flex: none;
  }
}
.pf-sec {
  margin-top: 12px;
  h4 {
    font-size: 0.8rem;
    font-weight: 800;
    color: var(--muted, #5e564e);
    letter-spacing: 0.04em;
    margin: 0 0 6px;
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
  }
}
.pf-sec__note {
  font-weight: 600;
  letter-spacing: 0;
  font-size: 0.82rem;
}
.pf-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(210px, 100%), 1fr));
  gap: 6px;
}
.pf-row {
  display: flex;
  align-items: center;
  gap: 6px;
  border-radius: 14px;
  border: 1.5px solid var(--line, rgba(22, 19, 16, 0.11));
  background: #fff;
  color: var(--ink, #161310);
  padding-inline-end: 8px;
  min-height: 56px;
  &:hover {
    border-color: rgba(22, 19, 16, 0.4);
  }
  &.on {
    background: var(--deep, #12100e);
    border-color: var(--deep, #12100e);
    color: #fff;
  }
}
.pf-row__pick {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 6px;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
  border-radius: 12px;
}
.pf-row__meta {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.pf-row__nm {
  font-weight: 800;
  font-size: 0.92rem;
  line-height: 1.2;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  &.unn {
    color: #9a3036;
  }
}
.pf-row.on .pf-row__nm.unn {
  color: #fff;
}
.pf-row__ct {
  font-size: 0.78rem;
  color: var(--muted, #5e564e);
  font-weight: 600;
  display: flex;
  flex-wrap: wrap;
  gap: 2px 6px;
  align-items: center;
}
.pf-row.on .pf-row__ct {
  color: #e9e2d6;
}
.pf-hid {
  font-size: 0.7rem;
  font-weight: 800;
  background: #f3e6cc;
  color: #5a431a;
  border-radius: 6px;
  padding: 1px 6px;
}
.pf-row__act {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  border: 0;
  display: grid;
  place-items: center;
  flex: none;
  background: var(--bg, #f3eee6);
  color: var(--ink, #161310);
  cursor: pointer;
  svg {
    width: 15px;
    height: 15px;
  }
  svg.is-dots {
    fill: currentColor;
    stroke: none;
  }
  &:hover {
    background: #c9a36a;
    color: #12100e;
  }
}
.pf-row.on .pf-row__act {
  background: #fff;
  color: #12100e;
}
.pf-special {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  border: 1.5px dashed rgba(22, 19, 16, 0.4);
  background: #fff;
  color: var(--ink, #161310);
  border-radius: 999px;
  padding: 7px 14px;
  font: inherit;
  font-weight: 700;
  font-size: 0.9rem;
  cursor: pointer;
  &[aria-pressed="true"] {
    background: var(--deep, #12100e);
    color: #fff;
    border-style: solid;
    border-color: var(--deep, #12100e);
  }
}

/* phone: full list becomes a bottom sheet */
@media (max-width: 900px) {
  .people-filter-bar {
    padding: 12px 12px 8px;
  }
  .pf-scrim {
    display: block;
    position: fixed;
    inset: 0;
    background: rgba(18, 16, 14, 0.55);
    z-index: 10010; /* above the app bar (10000), below the lightbox (20000) */
  }
  .pf-panel {
    position: fixed;
    z-index: 10020;
    inset-inline: 0;
    bottom: 0;
    margin: 0;
    background: #fff;
    border-radius: 22px 22px 0 0;
    border-top: 0;
    padding: 16px 14px calc(18px + env(safe-area-inset-bottom));
    max-height: 82vh;
    overflow: auto;
    box-shadow: 0 -20px 50px rgba(18, 16, 14, 0.25);
    &::before {
      content: "";
      display: block;
      width: 44px;
      height: 5px;
      border-radius: 99px;
      background: #8a8278;
      margin: -6px auto 12px;
    }
  }
  .pf-grid {
    grid-template-columns: minmax(0, 1fr);
  }
  .pf-row__act {
    width: 36px;
    height: 36px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .pf-progress__bar i,
  .pf-skeleton i {
    animation: none;
  }
}
</style>
