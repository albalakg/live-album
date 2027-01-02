<template>
  <VendorModalShell
    :open="open"
    title="פרטי האירוע להתאמת ספקים"
    lede="הפרטים האלה משפיעים רק על ההמלצות והציון. תאריך וסוג האירוע נלקחים מפרטי האירוע."
    title-id="vendor-prefs-title"
    @close="$emit('close')"
  >
    <form class="prefs-form" @submit.prevent="submit">
      <div class="field">
        <label for="vp-city">עיר האירוע</label>
        <DsCombobox id="vp-city" v-model="form.city" input-class="inp" placeholder="למשל: כפר סבא" :suggestions="cities" />
      </div>
      <div class="field">
        <label for="vp-region">אזור</label>
        <DsSelect id="vp-region" v-model="form.region" class="sel">
          <option value="">לפי העיר</option>
          <option v-for="r in regions" :key="r.key" :value="r.key">{{ r.name }}</option>
        </DsSelect>
      </div>
      <div class="two">
        <div class="field">
          <label for="vp-guests">כמות אורחים</label>
          <input id="vp-guests" v-model.number="form.guests" class="inp" type="number" min="1" dir="ltr" />
        </div>
        <div class="field">
          <label for="vp-budget">תקציב האירוע (₪)</label>
          <input id="vp-budget" v-model.number="form.budget" class="inp" type="number" min="0" step="1000" dir="ltr" />
        </div>
      </div>
      <fieldset class="field">
        <legend class="lbl">סגנון (עד 3)</legend>
        <div class="chips">
          <button
            v-for="s in styles"
            :key="s.key"
            type="button"
            class="chip"
            :class="{ on: form.styles.includes(s.key) }"
            :aria-pressed="form.styles.includes(s.key)"
            @click="toggleStyle(s.key)"
          >
            {{ s.name }}
          </button>
        </div>
      </fieldset>
      <p v-if="error" class="form-err" role="alert">{{ error }}</p>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" @click="$emit('close')">ביטול</button>
        <button type="submit" class="btn btn-primary" :disabled="busy">שמירה</button>
      </div>
    </form>
  </VendorModalShell>
</template>

<script lang="ts">
import { computed, defineComponent, reactive, watch, type PropType } from "vue";
import VendorModalShell from "@/components/event/vendors/VendorModalShell.vue";
import type { VendorContext } from "@/helpers/vendors/types";
import DsSelect from "@snapshare/design/components/DsSelect.vue";
import DsCombobox from "@snapshare/design/components/DsCombobox.vue";

export default defineComponent({
  name: "VendorPrefsModal",
  components: { DsSelect, DsCombobox, VendorModalShell },
  props: {
    open: { type: Boolean, default: false },
    context: { type: Object as PropType<VendorContext | null>, default: null },
    regions: { type: Array as PropType<{ key: string; name: string; cities: string[] }[]>, default: () => [] },
    styles: { type: Array as PropType<{ key: string; name: string }[]>, default: () => [] },
    busy: { type: Boolean, default: false },
    error: { type: String, default: "" },
  },
  emits: ["close", "save"],
  setup(props, { emit }) {
    const form = reactive({
      city: "",
      region: "",
      guests: null as number | null,
      budget: null as number | null,
      styles: [] as string[],
    });
    const cities = computed(() => props.regions.flatMap((r) => r.cities));

    watch(
      () => props.open,
      (o) => {
        if (!o || !props.context) return;
        form.city = props.context.city || "";
        form.region = props.context.city ? "" : props.context.region || "";
        form.guests = props.context.guests;
        form.budget = props.context.budget;
        form.styles = [...props.context.styles];
      },
      { immediate: true }
    );

    function toggleStyle(k: string) {
      const i = form.styles.indexOf(k);
      if (i >= 0) form.styles.splice(i, 1);
      else if (form.styles.length < 3) form.styles.push(k);
    }

    function submit() {
      const payload: Record<string, unknown> = {
        city: form.city.trim() || null,
        guests: form.guests || null,
        budget: form.budget || null,
        styles: form.styles,
      };
      if (form.region) payload.region = form.region;
      emit("save", payload);
    }

    return { form, cities, toggleStyle, submit };
  },
});
</script>
