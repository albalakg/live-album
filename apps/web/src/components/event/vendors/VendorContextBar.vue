<template>
  <div class="ctxbar" aria-label="פרטי האירוע שמשפיעים על ההמלצות">
    <span class="small b">ההמלצות מבוססות על:</span>
    <span class="k"><span v-html="ICONS.party" />{{ context.event_type_name }}</span>
    <span v-if="context.date" class="k"><span v-html="ICONS.calendar" />{{ hebDate(context.date) }}</span>
    <span class="k" :class="{ missing: !context.city && !context.region_name }">
      <span v-html="ICONS.pin" />{{ context.city || context.region_name || "חסר מיקום" }}
    </span>
    <span class="k" :class="{ missing: !context.guests }">
      <span v-html="ICONS.users" />{{ context.guests ? context.guests + " אורחים" : "חסרה כמות אורחים" }}
    </span>
    <span class="k" :class="{ missing: !context.budget }">
      <span v-html="ICONS.wallet" />{{ context.budget ? "תקציב האירוע " + ils(context.budget) : "חסר תקציב" }}
    </span>
    <span v-if="styleNames" class="k"><span v-html="ICONS.palette" />{{ styleNames }}</span>
    <button type="button" class="btn btn-line btn-sm" @click="$emit('edit')">
      <span v-html="ICONS.edit" /> עדכון פרטים
    </button>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, type PropType } from "vue";
import { ICONS } from "@/helpers/vendors/icons";
import { hebDate, ils } from "@/helpers/vendors/format";
import type { VendorContext } from "@/helpers/vendors/types";

export default defineComponent({
  name: "VendorContextBar",
  props: {
    context: { type: Object as PropType<VendorContext>, required: true },
    styles: { type: Array as PropType<{ key: string; name: string }[]>, default: () => [] },
  },
  emits: ["edit"],
  setup(props) {
    const styleNames = computed(() =>
      props.context.styles
        .map((k) => props.styles.find((s) => s.key === k)?.name || k)
        .join(" · ")
    );
    return { ICONS, hebDate, ils, styleNames };
  },
});
</script>
