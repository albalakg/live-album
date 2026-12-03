<template>
  <Teleport to="body">
    <div class="pd-scrim" @click="$emit('close')" />
    <div
      class="pd-card people-manage-dialog"
      role="dialog"
      aria-modal="true"
      aria-labelledby="people-manage-title"
      @keydown.esc="$emit('close')"
    >
      <button type="button" class="pd-close" aria-label="סגירה" @click="$emit('close')">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
      </button>
      <div class="pd-head">
        <PersonFaceAvatar :person="person" size="xl" />
        <div>
          <h3 id="people-manage-title">{{ person.name }}</h3>
          <p class="pd-sub">
            {{ filesText }}<template v-if="unclear"> · פנים לא ברורות</template>
          </p>
        </div>
      </div>

      <label class="pd-lab" for="people-manage-name">שם</label>
      <div class="pm-rename">
        <input
          id="people-manage-name"
          ref="name"
          v-model="name"
          type="text"
          maxlength="120"
          placeholder="למשל: דודה רחל"
          @keydown.enter.prevent="save"
        />
        <button type="button" class="pd-btn pd-btn--dark" :disabled="busy || !dirty" @click="save">
          שמירה
        </button>
      </div>

      <div class="pm-switch-row">
        <div>
          <strong>הסתרה מאורחים</strong>
          <small>האורחים לא יראו את האדם בחיפוש ובסינון. אצלכם הוא נשאר.</small>
        </div>
        <button
          type="button"
          class="pm-switch"
          role="switch"
          :aria-checked="Boolean(person.is_hidden)"
          aria-label="הסתרה מאורחים"
          :disabled="busy"
          @click="$emit('toggle-hidden', !person.is_hidden)"
        >
          <i />
        </button>
      </div>

      <div class="pd-actions">
        <button type="button" class="pd-btn pd-btn--ghost" :disabled="busy" @click="$emit('merge-from')">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M6 4v5a4 4 0 004 4h4a4 4 0 014 4v3M18 4v5a4 4 0 01-4 4" />
            <path d="M15 17l3 3 3-3" />
          </svg>
          <span>מיזוג עם אדם אחר…</span>
        </button>
      </div>
      <p v-if="error" class="pd-error" role="alert">{{ error }}</p>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import PersonFaceAvatar from "@/components/event/people/PersonFaceAvatar.vue";
import { filesLabel, isUnclear, isUnnamed, type FilterPerson } from "@/helpers/peopleFilter";

export default defineComponent({
  name: "PeopleManageDialog",
  components: { PersonFaceAvatar },
  props: {
    person: { type: Object as PropType<FilterPerson>, required: true },
    count: { type: Number, default: 0 },
    busy: { type: Boolean, default: false },
    error: { type: String, default: "" },
  },
  emits: ["close", "save-name", "toggle-hidden", "merge-from"],
  data() {
    return { name: "" };
  },
  computed: {
    filesText(): string {
      return filesLabel(this.count);
    },
    unclear(): boolean {
      return isUnclear(this.person);
    },
    original(): string {
      return isUnnamed(this.person) ? "" : String(this.person.display_name || "");
    },
    dirty(): boolean {
      return this.name.trim() !== this.original.trim();
    },
  },
  watch: {
    "person.id": {
      immediate: true,
      handler() {
        this.name = this.original;
      },
    },
  },
  mounted() {
    this.$nextTick(() => (this.$refs.name as HTMLInputElement | undefined)?.focus());
  },
  methods: {
    save() {
      if (this.busy || !this.dirty) return;
      this.$emit("save-name", this.name.trim());
    },
  },
});
</script>

<style lang="scss" scoped>
@import "./peopleDialog.scss";

.pm-rename {
  display: flex;
  gap: 8px;
  input {
    flex: 1;
    min-width: 0;
    border: 1.5px solid rgba(22, 19, 16, 0.14);
    border-radius: 12px;
    padding: 10px 12px;
    font: inherit;
    font-size: 1rem;
    font-weight: 700;
    background: #fff;
    color: #161310;
    &::placeholder {
      color: #5e564e;
    }
    &:focus {
      outline: none;
      border-color: #161310;
    }
  }
}
.pm-switch-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 14px;
  padding: 12px 0;
  border-top: 1px solid rgba(22, 19, 16, 0.11);
  margin-top: 14px;
  strong {
    display: block;
    font-weight: 800;
    font-size: 0.95rem;
  }
  small {
    color: #5e564e;
    font-size: 0.85rem;
  }
}
.pm-switch {
  width: 48px;
  height: 28px;
  border-radius: 999px;
  border: 0;
  background: #6b6157;
  position: relative;
  flex: none;
  cursor: pointer;
  transition: background 0.2s;
  i {
    position: absolute;
    top: 3px;
    inset-inline-start: 3px;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: #fff;
    transition: transform 0.2s;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
  }
  &[aria-checked="true"] {
    background: #12100e;
  }
  &[aria-checked="true"] i {
    transform: translateX(-20px);
  }
  &:disabled {
    opacity: 0.6;
    cursor: not-allowed;
  }
}
</style>
