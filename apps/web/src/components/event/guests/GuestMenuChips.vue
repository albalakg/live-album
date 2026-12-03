<template>
  <span class="gs-mc-row">
    <span v-if="guest.vegetarian_count" class="gs-mc veg"><b>{{ guest.vegetarian_count }}</b> צמחוני</span>
    <span v-if="guest.vegan_count" class="gs-mc vegan"><b>{{ guest.vegan_count }}</b> טבעוני</span>
    <span v-if="guest.allergies" class="gs-mc alg" :title="guest.allergies">אלרגיה: {{ guest.allergies }}</span>
    <span v-if="legacy" class="gs-mc miss" title="תשובה מהשאלון הישן. אפשר לעדכן ידנית.">תשובה ישנה: {{ guest.legacy_meal }}</span>
    <span v-else-if="missing" class="gs-mc miss">חסר מידע</span>
    <span v-else-if="regularOnly" class="gs-mc reg">הכול רגיל</span>
    <span v-if="withKids && guest.kids_count" class="gs-mc kids kids-inline"><template v-if="guest.kids_count === 1">ילד אחד</template><template v-else><b>{{ guest.kids_count }}</b> ילדים</template></span>
  </span>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import { CrmGuest } from "@/helpers/seating/types";

/** Menu chips for one invitation: vegetarian / vegan / allergies, or why there is nothing to show. */
export default defineComponent({
  name: "GuestMenuChips",
  props: {
    guest: { type: Object as PropType<CrmGuest>, required: true },
    /** kids chip is shown inline on narrow screens, where the kids column is hidden */
    withKids: { type: Boolean, default: false },
  },
  computed: {
    hasFlags(): boolean {
      const g = this.guest;
      return g.vegetarian_count > 0 || g.vegan_count > 0 || !!g.allergies;
    },
    legacy(): boolean {
      return !!this.guest.legacy_meal && !this.hasFlags;
    },
    missing(): boolean {
      return this.guest.status === 1 && !this.guest.menu_answered && !this.hasFlags;
    },
    regularOnly(): boolean {
      return this.guest.status === 1 && this.guest.menu_answered && !this.hasFlags;
    },
  },
});
</script>

<style lang="scss" scoped>
.gs-mc.kids-inline {
  display: none;
}
@media (max-width: 900px) {
  .gs-mc.kids-inline {
    display: inline-flex;
  }
}
</style>
