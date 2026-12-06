<template>
  <div>
    <div class="sum">
      <div class="s">
        <div class="v">{{ data.stats.budget ? ils(data.stats.budget) : "—" }}</div>
        <div class="l">
          תקציב האירוע<template v-if="data.stats.vendors_allocation">
            ({{ ils(data.stats.vendors_allocation) }} מוקצה לספקים)</template
          >
        </div>
      </div>
      <div class="s">
        <div class="v">{{ ils(data.stats.top_picks_estimate) || "—" }}</div>
        <div class="l">אם בוחרים את ההמלצה הראשונה בכל קטגוריה</div>
      </div>
      <div class="s">
        <div class="v">{{ data.stats.categories_with_saved }}/{{ data.stats.categories_total }}</div>
        <div class="l">קטגוריות עם ספק שמור</div>
      </div>
      <div class="s">
        <div class="v">{{ data.stats.hidden_busy }}</div>
        <div class="l">ספקים הוסתרו כי תפוסים בתאריך</div>
      </div>
    </div>

    <div class="hint">
      <span v-html="ICONS.sparkle" />
      <p>
        <b>איך נבחרו ההמלצות?</b> מדרגים לפי מיקום, תקציב מוקצה לכל קטגוריה, סגנון, התמחות בסוג האירוע, כמות
        אורחים, דירוג וזמן תגובה. ספק שתפוס בתאריך האירוע לא מוצג.
      </p>
    </div>
    <div v-if="missing.length" class="hint warn">
      <span v-html="ICONS.info" />
      <p>
        חסרים {{ missing.join(", ") }}, ולכן ההמלצות פחות מדויקות.
        <button type="button" class="link-btn" @click="$emit('edit-prefs')">עדכון פרטים</button>
      </p>
    </div>

    <div v-if="!data.sections.length" class="empty card">
      <span class="empty-ic" v-html="ICONS.search" />
      <p>עדיין אין ספקים שמתאימים לאירוע. נסו לעדכן אזור או לחפש בכל הקטלוג.</p>
      <button type="button" class="btn btn-primary" @click="$emit('browse', 'all')">לכל הקטלוג</button>
    </div>

    <section v-for="sec in data.sections" :key="sec.category.key" class="catsec">
      <div class="hd">
        <h2><span class="cat-ic" v-html="categoryIcon(sec.category.key)" />{{ sec.category.name }}</h2>
        <div class="row wrap">
          <span v-if="sec.allocation" class="pill pill-mute">
            <span v-html="ICONS.wallet" />תקציב מוקצה {{ ils(sec.allocation) }} ({{ Math.round(sec.share * 100) }}%)
          </span>
          <button type="button" class="btn btn-line btn-sm" @click="$emit('browse', sec.category.key)">
            כל ה{{ sec.category.name }} ({{ sec.total }}) <span v-html="ICONS.arrowLeft" />
          </button>
        </div>
      </div>
      <div class="vgrid">
        <VendorCard
          v-for="v in sec.vendors"
          :key="v.id"
          :vendor="v"
          :event-date="data.context.date"
          show-why
          :busy-toggle="togglingId === v.id"
          @toggle-save="$emit('toggle-save', $event)"
        />
      </div>
    </section>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, type PropType } from "vue";
import VendorCard from "@/components/event/vendors/VendorCard.vue";
import { ICONS, categoryIcon } from "@/helpers/vendors/icons";
import { ils } from "@/helpers/vendors/format";
import type { RecommendationsResponse } from "@/helpers/vendors/types";

export default defineComponent({
  name: "VendorRecsPanel",
  components: { VendorCard },
  props: {
    data: { type: Object as PropType<RecommendationsResponse>, required: true },
    togglingId: { type: Number as PropType<number | null>, default: null },
  },
  emits: ["toggle-save", "browse", "edit-prefs"],
  setup(props) {
    const missing = computed(() => {
      const c = props.data.context;
      const out: string[] = [];
      if (!c.region) out.push("מיקום");
      if (!c.budget) out.push("תקציב");
      if (!c.guests) out.push("כמות אורחים");
      if (!c.styles.length) out.push("סגנון");
      return out;
    });
    return { ICONS, categoryIcon, ils, missing };
  },
});
</script>
