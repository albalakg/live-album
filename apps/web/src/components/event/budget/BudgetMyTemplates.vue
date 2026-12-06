<template>
  <section v-if="items.length" class="card my-tpls">
    <h2>התבניות שלי</h2>
    <p class="hint">
      תבניות ששמרתם מהתקציב של אירוע, לשימוש באירוע הבא. הן נשמרות בדפדפן הזה בלבד.
    </p>
    <ul>
      <li v-for="t in items" :key="t.id" class="my-tpl">
        <div>
          <b>{{ t.name }}</b>
          <small
            >{{ t.expenses.length }} סעיפים · {{ t.guests }} אורחים · נשמר ב-{{ saved(t) }}</small
          >
        </div>
        <div class="my-tpl-act">
          <button type="button" class="btn btn-dark btn-sm" :disabled="busy" @click="$emit('apply', t.id)">
            החלה
          </button>
          <button type="button" class="btn btn-ghost btn-sm" :disabled="busy" @click="$emit('remove', t.id)">
            מחיקה
          </button>
        </div>
      </li>
    </ul>
  </section>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import type { MyTemplate } from "@/helpers/budget/myTemplates";

export default defineComponent({
  name: "BudgetMyTemplates",
  props: {
    items: { type: Array as PropType<MyTemplate[]>, required: true },
    busy: { type: Boolean, default: false },
  },
  emits: ["apply", "remove"],
  setup() {
    const saved = (t: MyTemplate) =>
      new Date(t.savedAt + "T12:00:00").toLocaleDateString("he-IL", {
        day: "numeric",
        month: "numeric",
        year: "numeric",
      });
    return { saved };
  },
});
</script>
