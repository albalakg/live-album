<template>
  <Teleport to="body">
    <div class="pd-scrim" @click="$emit('close')" />
    <div
      class="pd-card people-merge-dialog"
      role="dialog"
      aria-modal="true"
      aria-labelledby="people-merge-title"
      @keydown.esc="$emit('close')"
    >
      <button type="button" class="pd-close" aria-label="סגירה" @click="$emit('close')">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
      </button>

      <template v-if="source">
        <h3 id="people-merge-title">מיזוג «{{ source.name }}»</h3>
        <p class="pd-sub">
          בחרו את האדם שאליו מצרפים. כל התמונות של «{{ source.name }}» עוברות אליו.
        </p>
      </template>
      <template v-else>
        <h3 id="people-merge-title">מיזוג {{ candidates.length }} אנשים לאדם אחד</h3>
        <p class="pd-sub">בחרו מי יישאר. השאר יתמזגו אליו ויימחקו.</p>
      </template>

      <div class="pmg-list" role="radiogroup" :aria-label="source ? 'האדם שיישאר' : 'מי יישאר'">
        <button
          v-for="p in options"
          :key="p.id"
          type="button"
          class="pmg-opt"
          role="radio"
          :aria-checked="chosen === p.id"
          @click="chosen = p.id"
        >
          <PersonFaceAvatar :person="p" size="md" />
          <span class="pmg-meta">
            <span class="pmg-nm">{{ p.name }}</span>
            <span class="pmg-ct">{{ files(counts[p.id] || 0) }}</span>
          </span>
          <span class="pmg-radio" aria-hidden="true" />
        </button>
      </div>

      <div v-if="chosenPerson" class="pmg-confirm">
        <template v-if="source">«{{ source.name }}» ימוזג לתוך «{{ chosenPerson.name }}».</template>
        <template v-else
          >יישאר «{{ chosenPerson.name }}» עם כל התמונות של {{ candidates.length }} האנשים.</template
        >
        <em>אי אפשר לבטל.</em>
      </div>

      <div class="pd-actions">
        <button type="button" class="pd-btn pd-btn--danger" :disabled="!chosen || busy" @click="confirm">
          {{ busy ? "ממזגים…" : "מיזוג" }}
        </button>
        <button type="button" class="pd-btn pd-btn--ghost" :disabled="busy" @click="$emit('close')">
          ביטול
        </button>
      </div>
      <p v-if="error" class="pd-error" role="alert">{{ error }}</p>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import PersonFaceAvatar from "@/components/event/people/PersonFaceAvatar.vue";
import { filesLabel, type FilterPerson } from "@/helpers/peopleFilter";

export default defineComponent({
  name: "PeopleMergeDialog",
  components: { PersonFaceAvatar },
  props: {
    /** Merge from one person's menu: pick the target among `candidates`. */
    source: { type: Object as PropType<FilterPerson | null>, default: null },
    /** Multi-select merge (no source): pick which of these stays. */
    candidates: { type: Array as PropType<FilterPerson[]>, required: true },
    counts: { type: Object as PropType<Record<number, number>>, default: () => ({}) },
    busy: { type: Boolean, default: false },
    error: { type: String, default: "" },
  },
  emits: ["close", "confirm"],
  data() {
    return { chosen: null as number | null };
  },
  computed: {
    options(): FilterPerson[] {
      return this.source ? this.candidates.filter((p) => p.id !== this.source?.id) : this.candidates;
    },
    chosenPerson(): FilterPerson | null {
      return this.options.find((p) => p.id === this.chosen) || null;
    },
  },
  created() {
    if (!this.source && this.candidates.length) {
      // Default keep: the one with most files.
      const best = [...this.candidates].sort(
        (a, b) => (this.counts[b.id] || 0) - (this.counts[a.id] || 0)
      )[0];
      this.chosen = best.id;
    }
  },
  methods: {
    files(n: number): string {
      return filesLabel(n);
    },
    confirm() {
      if (!this.chosen || this.busy) return;
      const target = this.chosen;
      const sources = this.source
        ? [this.source.id]
        : this.candidates.map((p) => p.id).filter((id) => id !== target);
      this.$emit("confirm", { targetId: target, sourceIds: sources });
    },
  },
});
</script>

<style lang="scss" scoped>
@import "./peopleDialog.scss";

.pmg-list {
  display: grid;
  gap: 6px;
  margin-top: 12px;
  max-height: 300px;
  overflow: auto;
}
.pmg-opt {
  display: flex;
  align-items: center;
  gap: 10px;
  border: 1.5px solid rgba(22, 19, 16, 0.14);
  border-radius: 14px;
  padding: 6px;
  padding-inline-end: 12px;
  background: #fff;
  color: #161310;
  font: inherit;
  text-align: start;
  cursor: pointer;
  &:hover {
    border-color: rgba(22, 19, 16, 0.4);
  }
  &[aria-checked="true"] {
    background: #12100e;
    border-color: #12100e;
    color: #fff;
  }
}
.pmg-meta {
  display: flex;
  flex-direction: column;
  min-width: 0;
  flex: 1;
}
.pmg-nm {
  font-weight: 800;
}
.pmg-ct {
  font-size: 0.8rem;
  color: #5e564e;
}
.pmg-opt[aria-checked="true"] .pmg-ct {
  color: #e9e2d6;
}
.pmg-radio {
  width: 20px;
  height: 20px;
  border-radius: 50%;
  border: 2px solid #5e564e;
  display: grid;
  place-items: center;
  flex: none;
}
.pmg-opt[aria-checked="true"] .pmg-radio {
  border-color: #fff;
  background: #c9a36a;
  &::after {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #12100e;
  }
}
.pmg-confirm {
  background: #f3eee6;
  border-radius: 12px;
  padding: 12px;
  margin-top: 12px;
  font-weight: 700;
  font-size: 0.92rem;
  color: #161310;
  em {
    font-style: normal;
    color: #9a3036;
    margin-inline-start: 4px;
  }
}
</style>
