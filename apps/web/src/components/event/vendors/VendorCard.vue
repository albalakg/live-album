<template>
  <article class="vcard" :class="{ 'is-busy': vendor.busy, 'is-index': vendor.is_index_listing }">
    <div
      class="cover"
      :class="{ 'cover-index': vendor.is_index_listing }"
      :style="{ backgroundColor: vendor.category?.color || '#3d2f2a' }"
    >
      <span class="cover-ic" v-html="categoryIcon(vendor.category?.key)" />
      <span v-if="vendor.is_index_listing" class="cover-cat">{{ vendor.category?.name }}</span>
      <div class="tl">
        <span v-if="vendor.is_index_listing" class="badge badge-index" data-testid="index-badge">
          <span v-html="ICONS.info" />{{ INDEX_BADGE }}
        </span>
        <span v-if="vendor.featured && !vendor.is_index_listing" class="badge gold"><span v-html="ICONS.megaphone" />ממומן</span>
        <span v-if="vendor.is_demo" class="badge">דוגמה</span>
      </div>
      <div class="tr">
        <button
          type="button"
          class="heart"
          :class="{ on: !!vendor.mine }"
          :aria-pressed="!!vendor.mine"
          :aria-label="(vendor.mine ? 'הסרה מהספקים שלי: ' : 'שמירה לאירוע: ') + vendor.name"
          :disabled="busyToggle"
          @click.stop="$emit('toggle-save', vendor)"
        >
          <span v-html="vendor.mine ? ICONS.heartFill : ICONS.heart" />
        </button>
      </div>
    </div>
    <div class="vbody">
      <div class="row between gap6">
        <span class="small b">{{ vendor.category?.name }}</span>
        <span v-if="vendor.match" class="match" title="התאמה לאירוע שלכם">
          <span v-html="ICONS.sparkle" />{{ vendor.match.total }}% התאמה
        </span>
      </div>
      <h3>
        <router-link :to="{ name: 'eventVendor', params: { vendorId: vendor.id } }">{{ vendor.name }}</router-link>
      </h3>
      <div class="vmeta">
        <span v-if="vendor.rating"><span class="star" v-html="ICONS.star" /><b>{{ vendor.rating }}</b> ({{ vendor.reviews }})</span>
        <span v-else-if="!vendor.is_index_listing" class="muted">עדיין אין ביקורות</span>
        <span v-if="vendor.city"><span v-html="ICONS.pin" />{{ vendor.city }}</span>
        <span v-if="vendor.verified && !vendor.is_index_listing"><span v-html="ICONS.verified" />מאומת</span>
      </div>
      <p v-if="vendor.tagline" class="small muted">{{ vendor.tagline }}</p>
      <ul v-if="showWhy && vendor.match && vendor.match.reasons.length" class="why">
        <li v-for="r in vendor.match.reasons" :key="r"><span class="ok-ic" v-html="ICONS.check" /><span>{{ r }}</span></li>
      </ul>
      <div class="vfoot">
        <div class="price">
          <template v-if="vendor.is_index_listing && vendor.price_from === null"><span class="idx-price">{{ INDEX_PRICE_LABEL }}</span></template>
          <template v-else-if="vendor.price_on_request">מחיר לפי הצעה</template>
          <template v-else-if="vendor.price_from !== null">
            <small>החל מ-</small>{{ ils(vendor.price_from) }} <small>{{ unitLabel(vendor.price_unit) }}</small>
          </template>
        </div>
        <span v-if="vendor.is_index_listing" class="pill pill-mute">זמינות מול הספק</span>
        <span v-else-if="eventDate && vendor.busy" class="pill pill-err">
          <span v-html="ICONS.calendarBusy" />לא פנוי ב-{{ shortDate(eventDate) }}
        </span>
        <span v-else-if="eventDate" class="pill pill-ok"><span v-html="ICONS.calendarOk" />פנוי בתאריך</span>
      </div>
    </div>
  </article>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import { ICONS, categoryIcon } from "@/helpers/vendors/icons";
import { ils, shortDate, unitLabel } from "@/helpers/vendors/format";
import { INDEX_BADGE, INDEX_PRICE_LABEL } from "@/helpers/vendors/index-listing";
import type { VendorCardData } from "@/helpers/vendors/types";

export default defineComponent({
  name: "VendorCard",
  props: {
    vendor: { type: Object as PropType<VendorCardData>, required: true },
    eventDate: { type: String as PropType<string | null>, default: null },
    showWhy: { type: Boolean, default: false },
    busyToggle: { type: Boolean, default: false },
  },
  emits: ["toggle-save"],
  setup() {
    return { ICONS, categoryIcon, ils, shortDate, unitLabel, INDEX_BADGE, INDEX_PRICE_LABEL };
  },
});
</script>
