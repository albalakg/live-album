<template>
  <div>
    <router-link class="back-link" :to="{ name: 'eventVendors', query: { tab: backTab } }">
      <span v-html="ICONS.arrowRight" />חזרה לספקים
    </router-link>

    <section class="vp-hero" :class="{ 'vp-hero-index': v.is_index_listing }" :style="{ backgroundColor: v.category?.color || '#3d2f2a' }">
      <span class="hero-ic" v-html="categoryIcon(v.category?.key)" />
      <div class="hero-txt">
        <div class="row wrap gap6">
          <span class="badge">{{ v.category?.name }}</span>
          <span v-if="v.is_index_listing" class="badge badge-index" data-testid="index-badge"><span v-html="ICONS.info" />{{ INDEX_BADGE }}</span>
          <span v-if="v.verified && !v.is_index_listing" class="badge"><span v-html="ICONS.verified" />מאומת</span>
          <span v-if="v.is_demo" class="badge">דוגמה (ספק לא אמיתי)</span>
        </div>
        <h1>{{ v.name }}</h1>
        <p v-if="v.tagline">{{ v.tagline }}</p>
        <div class="hero-meta">
          <span v-if="v.rating"><span v-html="ICONS.star" />{{ v.rating }} ({{ v.reviews }} ביקורות)</span>
          <span v-if="v.city"><span v-html="ICONS.pin" />{{ v.city }}</span>
          <span v-if="v.response_hours"><span v-html="ICONS.clock" />עונה תוך {{ responseLabel(v.response_hours) }}</span>
          <span v-if="v.years_active">{{ v.years_active }} שנות ניסיון</span>
        </div>
      </div>
    </section>

    <div class="vp-layout">
      <div class="vp-main">
        <section v-if="v.is_index_listing" class="idx-note card pad" data-testid="index-disclaimer" aria-labelledby="idx-note-title">
          <div class="idx-note-head">
            <span class="idx-note-ic" v-html="ICONS.info" />
            <h2 id="idx-note-title">{{ INDEX_BADGE }}</h2>
          </div>
          <p>{{ INDEX_DISCLAIMER }}</p>
          <div class="idx-note-actions">
            <a v-if="externalLink" class="btn btn-primary" :href="externalLink.url" target="_blank" rel="noopener nofollow noreferrer" data-testid="index-external-link">
              <span v-html="ICONS.externalLink" />{{ externalLink.label }}
            </a>
            <button type="button" class="btn btn-line" data-testid="index-claim-link" @click="$emit('claim')">
              {{ INDEX_CLAIM_LINK }}
            </button>
          </div>
        </section>

        <section v-if="detail.score && detail.score.parts.length" class="card pad">
          <div class="row between wrap">
            <h2>למה זה מתאים לאירוע שלכם</h2>
            <span class="match big"><span v-html="ICONS.sparkle" />{{ detail.score.total }}% התאמה</span>
          </div>
          <div class="score">
            <div v-for="p in detail.score.parts" :key="p.key" class="sc-row">
              <span class="small b">{{ p.label }}</span>
              <div class="bar thin" role="img" :aria-label="p.label + ': ' + Math.round(p.value * p.weight) + ' מתוך ' + p.weight">
                <span :style="{ width: Math.round(p.value * 100) + '%' }" />
              </div>
              <span class="small">{{ Math.round(p.value * p.weight) }}/{{ p.weight }}</span>
              <span class="tiny muted sc-note">{{ p.note }}</span>
            </div>
          </div>
          <div class="ai-panel">
            <div class="row between wrap">
              <span class="b"><span v-html="ICONS.sparkle" />סיכום קצר</span>
              <button v-if="!explain" type="button" class="btn btn-light btn-sm" :disabled="explainBusy" @click="loadExplain">
                {{ explainBusy ? "כותב…" : "למה זה מתאים לנו?" }}
              </button>
            </div>
            <p v-if="explain">{{ explain.text }}</p>
            <p v-if="explain" class="tiny ai-src">{{ explain.source === "ai" ? "נכתב עם AI לפי הנתונים למעלה" : "סיכום אוטומטי לפי הנתונים למעלה" }}</p>
          </div>
        </section>

        <section v-if="v.packages.length" class="card pad">
          <h2>חבילות</h2>
          <div class="pk-grid">
            <div v-for="(p, i) in v.packages" :key="p.id" class="pk" :class="{ hl: i === 1 }">
              <span v-if="i === 1" class="pk-tag">הכי נבחרת</span>
              <h3>{{ p.name }}</h3>
              <div class="pk-price">
                <template v-if="p.price_on_request || p.price === null">לפי הצעה</template>
                <template v-else>{{ ils(p.price) }} <small>{{ unitLabel(p.unit) }}</small></template>
              </div>
              <ul>
                <li v-for="ft in p.features" :key="ft"><span v-html="ICONS.check" />{{ ft }}</li>
              </ul>
              <button type="button" class="btn btn-line btn-block btn-sm" @click="$emit('inquire', p.id)">פנייה על החבילה</button>
            </div>
          </div>
        </section>

        <section v-if="v.bio" class="card pad">
          <h2>על הספק</h2>
          <p class="bio">{{ v.bio }}</p>
          <div class="chips mt6">
            <span v-for="s in v.styles" :key="s.key" class="chip static">{{ s.name }}</span>
            <span v-for="t in v.event_types" :key="t.key" class="chip static">{{ t.name }}</span>
          </div>
          <p v-if="v.areas.length" class="small mt6"><b>אזורי שירות:</b> {{ v.areas.map((a) => a.name || a.key).join(", ") }}</p>
          <p v-if="v.capacity_max" class="small"><b>קיבולת:</b> {{ v.capacity_min || 0 }}–{{ v.capacity_max }} אורחים</p>
        </section>

        <section v-if="!v.is_index_listing" class="card pad">
          <h2>זמינות</h2>
          <p class="small muted">התאריכים לפי מה שהספק עדכן אצלנו. כדאי לוודא איתו לפני סגירה.</p>
          <div class="cal-wrap">
            <div v-for="m in months" :key="m.key" class="cal">
              <div class="cal-h">{{ m.title }}</div>
              <div class="cal-g">
                <span v-for="d in dayNames" :key="d" class="dn">{{ d }}</span>
                <span v-for="n in m.offset" :key="'o' + n" />
                <span
                  v-for="d in m.days"
                  :key="d.iso"
                  class="d"
                  :class="{ busy: d.busy, ev: d.iso === eventDay }"
                  :title="d.iso === eventDay ? 'תאריך האירוע' : d.busy ? 'תפוס' : 'פנוי'"
                >{{ d.n }}</span>
              </div>
            </div>
          </div>
          <div class="legend small">
            <span><i class="lg free" />פנוי</span><span><i class="lg busy" />תפוס</span><span><i class="lg ev" />תאריך האירוע</span>
          </div>
        </section>

        <section v-if="!v.is_index_listing" class="card pad">
          <h2>ביקורות</h2>
          <p v-if="!v.review_items.length" class="small muted">עדיין אין ביקורות.</p>
          <div v-for="r in v.review_items" :key="r.id" class="rev">
            <div class="row between">
              <span class="b">{{ r.author }}</span>
              <span class="stars" :aria-label="'דירוג ' + r.rating + ' מתוך 5'">
                <span v-for="n in 5" :key="n" :class="{ dim: n > r.rating }" v-html="ICONS.star" />
              </span>
            </div>
            <p class="small">{{ r.text }}</p>
            <span class="tiny muted">{{ hebDate(r.date, false) }}</span>
          </div>
        </section>
      </div>

      <aside class="vp-side card pad">
        <div class="side-price">
          <template v-if="v.is_index_listing && v.price_from === null">{{ INDEX_PRICE_LABEL }}</template>
          <template v-else-if="v.price_on_request">מחיר לפי הצעה</template>
          <template v-else-if="v.price_from !== null"><small>החל מ-</small>{{ ils(v.price_from) }} <small>{{ unitLabel(v.price_unit) }}</small></template>
        </div>
        <p v-if="detail.score.estimate" class="small">הערכה לאירוע שלכם: <b>{{ ils(detail.score.estimate) }}</b></p>
        <span v-if="v.is_index_listing" class="pill pill-mute">זמינות מול הספק</span>
        <span v-else-if="eventDay && v.busy" class="pill pill-err"><span v-html="ICONS.calendarBusy" />לא פנוי בתאריך האירוע</span>
        <span v-else-if="eventDay" class="pill pill-ok"><span v-html="ICONS.calendarOk" />פנוי בתאריך האירוע</span>
        <div v-if="v.mine" class="row wrap gap6 mt6">
          <span class="small">אצלכם:</span>
          <span :class="['pill', STATUS_META[v.mine.status].pill]">{{ STATUS_META[v.mine.status].label }}</span>
        </div>
        <button v-if="!v.is_index_listing || v.phone || v.whatsapp" type="button" class="btn btn-grad btn-block mt16" @click="$emit('inquire', null)"><span v-html="ICONS.send" />שליחת פנייה</button>
        <button type="button" class="btn btn-line btn-block" :disabled="toggling" @click="$emit('toggle-save', v)">
          <span v-html="v.mine ? ICONS.heartFill : ICONS.heart" />{{ v.mine ? "שמור באירוע · הסרה" : "שמירה לאירוע" }}
        </button>
        <div class="contact small">
          <a v-if="v.phone" :href="'tel:' + v.phone" dir="ltr"><span v-html="ICONS.phone" />{{ v.phone }}</a>
          <a v-if="websiteUrl" :href="websiteUrl" target="_blank" rel="noopener nofollow"><span v-html="ICONS.link" />אתר</a>
          <a v-if="igUrl" :href="igUrl" target="_blank" rel="noopener nofollow"><span v-html="ICONS.link" />אינסטגרם</a>
        </div>
        <p class="tiny muted"><span v-html="ICONS.shield" />פרטי האירוע נשלחים לספק רק אחרי שתאשרו בפנייה.</p>
      </aside>
    </div>
    <VendorTasksSection
      v-if="v.mine"
      :event-id="eventId"
      :event-vendor-id="v.mine.id"
      :vendor-name="v.name"
      :refresh-key="tasksRefreshKey"
      @open-suggestions="$emit('open-suggestions', $event)"
      @changed="$emit('tasks-changed')"
    />
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, ref, watch, type PropType } from "vue";
import { vendorsApi } from "@/helpers/vendors/api";
import { ICONS, categoryIcon } from "@/helpers/vendors/icons";
import { STATUS_META, hebDate, ils, responseLabel, unitLabel } from "@/helpers/vendors/format";
import { INDEX_BADGE, INDEX_CLAIM_LINK, INDEX_DISCLAIMER, INDEX_PRICE_LABEL, instagramUrl, primaryExternalLink, safeExternalUrl } from "@/helpers/vendors/index-listing";
import type { VendorDetailResponse } from "@/helpers/vendors/types";
import VendorTasksSection from "@/components/event/vendors/VendorTasksSection.vue";

const MONTHS = ["ינואר", "פברואר", "מרץ", "אפריל", "מאי", "יוני", "יולי", "אוגוסט", "ספטמבר", "אוקטובר", "נובמבר", "דצמבר"];

export default defineComponent({
  name: "VendorProfilePanel",
  components: { VendorTasksSection },
  props: {
    tasksRefreshKey: { type: Number, default: 0 },
    eventId: { type: Number, required: true },
    detail: { type: Object as PropType<VendorDetailResponse>, required: true },
    toggling: { type: Boolean, default: false },
    backTab: { type: String, default: "recs" },
  },
  emits: ["inquire", "toggle-save", "error", "claim", "open-suggestions", "tasks-changed"],
  setup(props, { emit }) {
    const v = computed(() => props.detail.vendor);
    const externalLink = computed(() => primaryExternalLink(v.value.website, v.value.instagram));
    const websiteUrl = computed(() => safeExternalUrl(v.value.website));
    const igUrl = computed(() => instagramUrl(v.value.instagram));
    const eventDay = computed(() => (props.detail.availability.event_date || "").slice(0, 10) || null);
    const dayNames = ["א", "ב", "ג", "ד", "ה", "ו", "ש"];
    const months = computed(() => {
      const busy = new Set(props.detail.availability.busy_days);
      const start = new Date(props.detail.availability.from + "T12:00:00");
      const out: { key: string; title: string; offset: number; days: { n: number; iso: string; busy: boolean }[] }[] = [];
      for (let i = 0; i < 3; i++) {
        const first = new Date(start.getFullYear(), start.getMonth() + i, 1, 12);
        const y = first.getFullYear();
        const m = first.getMonth();
        const count = new Date(y, m + 1, 0).getDate();
        const days = [];
        for (let d = 1; d <= count; d++) {
          const iso = `${y}-${String(m + 1).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
          days.push({ n: d, iso, busy: busy.has(iso) });
        }
        out.push({ key: `${y}-${m}`, title: `${MONTHS[m]} ${y}`, offset: first.getDay(), days });
      }
      return out;
    });

    const explain = ref<{ text: string; source: "ai" | "rules" } | null>(null);
    const explainBusy = ref(false);
    async function loadExplain() {
      explainBusy.value = true;
      try {
        explain.value = await vendorsApi.explain(props.eventId, v.value.id);
      } catch (e) {
        emit("error", e);
      } finally {
        explainBusy.value = false;
      }
    }
    watch(
      () => v.value.id,
      () => (explain.value = null)
    );

    return {
      ICONS, categoryIcon, STATUS_META, hebDate, ils, responseLabel, unitLabel,
      INDEX_BADGE, INDEX_CLAIM_LINK, INDEX_DISCLAIMER, INDEX_PRICE_LABEL, externalLink, websiteUrl, igUrl,
      v, eventDay, dayNames, months, explain, explainBusy, loadExplain,
    };
  },
});
</script>
