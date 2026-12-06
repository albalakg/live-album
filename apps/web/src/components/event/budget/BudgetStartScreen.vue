<template>
  <section class="start-screen">
    <h2>איך תרצו להתחיל?</h2>
    <p class="lede">
      בחרו תבנית מוכנה לפי סוג האירוע{{ eventName ? " (כבר מסומנת לפי ״" + eventName + "״)" : "" }}.
      לחיצה אחת ממלאת את התקציב בסעיפים כרעיונות, והכול ניתן לעריכה אחר כך. אפשר גם להתחיל מאפס.
    </p>

    <BudgetMyTemplates
      :items="myTemplates"
      :busy="busy"
      @apply="$emit('apply-mine', $event)"
      @remove="$emit('remove-mine', $event)"
    />

    <div class="tcards" role="group" aria-label="סוג אירוע">
      <button
        v-for="t in templates"
        :key="t.event_type"
        type="button"
        class="tcard"
        :class="{ on: type === t.event_type }"
        :aria-pressed="type === t.event_type"
        @click="type = t.event_type"
      >
        <span class="t-ic" aria-hidden="true" v-html="iconFor(t)" />
        <b>{{ t.name }}</b>
        <small>{{ t.items.length }} סעיפים · {{ t.default_guests }} אורחים</small>
      </button>
    </div>

    <div class="start-cta">
      <button type="button" class="btn btn-dark" :disabled="busy || !active" @click="startWithTemplate">
        התחלה עם התבנית הזאת
      </button>
      <button type="button" class="btn btn-ghost" :disabled="busy" @click="$emit('blank')">
        התחלה מאפס
      </button>
    </div>
    <p class="hint">
      אפשר תמיד לעבור לטאב תבניות כדי לשנות רמת תקציב, אזור ומספר אורחים, ולהחליף או למזג תבנית אחרת.
    </p>
  </section>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, ref } from "vue";
import type { BudgetStateResponse } from "@/helpers/budget/types";
import type { MyTemplate } from "@/helpers/budget/myTemplates";
import { EVENT_TYPE_ICON, TPL_ICONS } from "@/helpers/budget/constants";
import BudgetMyTemplates from "@/components/event/budget/BudgetMyTemplates.vue";

export default defineComponent({
  name: "BudgetStartScreen",
  components: { BudgetMyTemplates },
  props: {
    state: { type: Object as PropType<BudgetStateResponse>, required: true },
    myTemplates: { type: Array as PropType<MyTemplate[]>, default: () => [] },
    busy: { type: Boolean, default: false },
  },
  emits: ["apply-template", "apply-mine", "remove-mine", "blank"],
  setup(props, { emit }) {
    const templates = computed(() => props.state.templates?.templates || []);
    const type = ref(
      props.state.budget.template_key ||
        props.state.event.event_type ||
        templates.value[0]?.event_type ||
        "wedding"
    );
    const active = computed(() => templates.value.find((t) => t.event_type === type.value) || null);
    const eventName = computed(() => props.state.event.name || "");
    const iconFor = (t: { event_type: string; icon: string | null }) => {
      const key = t.icon || EVENT_TYPE_ICON[t.event_type] || "star";
      return TPL_ICONS[key] || TPL_ICONS.star;
    };
    const startWithTemplate = () => {
      if (!active.value) return;
      emit("apply-template", {
        type: type.value,
        tier: "mid",
        region: "center",
        guests: active.value.default_guests,
        overrides: {},
      });
    };
    return { templates, type, active, eventName, iconFor, startWithTemplate };
  },
});
</script>
