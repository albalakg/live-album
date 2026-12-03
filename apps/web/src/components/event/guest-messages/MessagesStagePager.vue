<template>
  <nav class="stage-pager" aria-label="חזרה והמשך בין השלבים">
    <button v-if="prev" class="btn btn-ghost" type="button" @click="$emit('go', prev.key)">חזרה · {{ prev.label }}</button>
    <span v-else class="grow"></span>
    <button v-if="next" class="btn btn-pri" type="button" @click="$emit('go', next.key)">המשך · {{ next.label }} <MessagesIcon name="chev" /></button>
  </nav>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesIcon from "./MessagesIcon.vue";

type Stage = "plan" | "track" | "finish";
interface StageLink { key: Stage; label: string }

export default defineComponent({
  name: "MessagesStagePager",
  components: { MessagesIcon },
  props: { active: { type: String as PropType<Stage>, required: true } },
  emits: ["go"],
  computed: {
    prev(): StageLink | null {
      if (this.active === "track") return { key: "plan", label: "תכנון" };
      if (this.active === "finish") return { key: "track", label: "מעקב" };
      return null;
    },
    next(): StageLink | null {
      if (this.active === "plan") return { key: "track", label: "מעקב" };
      if (this.active === "track") return { key: "finish", label: "סיום" };
      return null;
    },
  },
});
</script>
