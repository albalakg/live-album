<template>
  <div class="details-save-bar">
    <button
      type="submit"
      class="details-save-btn"
      :class="{ 'is-saved': saved && !saving }"
      :disabled="saving"
      :aria-busy="saving ? 'true' : 'false'"
    >
      <span class="details-save-btn-label">{{ buttonLabel }}</span>
    </button>
    <p
      class="details-save-status"
      :class="statusClass"
      aria-live="polite"
    >
      {{ statusText }}
    </p>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";

export default defineComponent({
  name: "EventDetailsSaveBar",

  props: {
    dirty: { type: Boolean, default: false },
    saving: { type: Boolean, default: false },
    saved: { type: Boolean, default: false },
  },

  computed: {
    buttonLabel(): string {
      if (this.saving) return "שומר…";
      if (this.saved) return "נשמר";
      return "שמירה";
    },
    statusText(): string {
      if (this.saving) return "שומר את השינויים…";
      if (this.saved) return "השינויים נשמרו";
      if (this.dirty) return "יש שינויים שלא נשמרו";
      return "";
    },
    statusClass(): string {
      if (this.saving) return "is-saving";
      if (this.saved) return "is-saved";
      if (this.dirty) return "is-dirty";
      return "is-idle";
    },
  },
});
</script>

<style lang="scss" scoped>
/* Light bar, dark type. The app's global `* { color: #161310 }` is the right
   default here; the primary button must force light type on every state. */
.details-save-bar {
  display: flex;
  flex-direction: row;
  align-items: center;
  justify-content: flex-start;
  gap: 14px;
  flex-wrap: wrap;
  position: fixed;
  bottom: 0;
  z-index: 30;
  /* Stay in the centered content column (vars come from .event-main). */
  inset-inline-start: var(--event-shell-start, calc(var(--host-sidebar, 236px) + 16px));
  inset-inline-end: var(--event-shell-end, 24px);
  margin: 0;
  padding: 12px 16px;
  padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px));
  background: rgba(255, 252, 250, 0.96);
  backdrop-filter: blur(10px);
  border-top: 1px solid rgba(22, 19, 16, 0.12);
  box-shadow: 0 -8px 24px rgba(18, 16, 14, 0.06);
  color: #161310;
}

.details-save-btn {
  appearance: none;
  border: 0;
  border-radius: 999px;
  padding: 12px 22px;
  min-height: 44px;
  min-width: 120px;
  font-family: inherit;
  font-weight: 800;
  font-size: 1rem;
  line-height: 1.2;
  cursor: pointer;
  background: linear-gradient(135deg, #dc5b66, #c9a36a);
  color: #fff;
}

.details-save-btn,
.details-save-btn * {
  color: #fff;
}

.details-save-btn:hover:not(:disabled) {
  background: linear-gradient(135deg, #c94a56, #b8924e);
  color: #fff;
}

.details-save-btn:active:not(:disabled) {
  background: linear-gradient(135deg, #b8434e, #a07f3f);
  color: #fff;
}

.details-save-btn:focus-visible {
  outline: 2px solid #161310;
  outline-offset: 2px;
}

.details-save-btn:disabled {
  opacity: 0.62;
  cursor: not-allowed;
}

.details-save-btn.is-saved {
  background: #1b5e2a;
  color: #fff;
}

.details-save-btn.is-saved:hover:not(:disabled) {
  background: #164d22;
  color: #fff;
}

.details-save-btn.is-saved:active:not(:disabled) {
  background: #12401c;
  color: #fff;
}

.details-save-status {
  margin: 0;
  font-size: 0.95rem;
  font-weight: 700;
  color: #5e564e;
  min-height: 1.2em;
}

.details-save-status.is-dirty {
  color: #8a3540;
}

.details-save-status.is-saved {
  color: #1b5e2a;
}

.details-save-status.is-saving {
  color: #5e564e;
}

@media (max-width: 900px) {
  .details-save-bar {
    inset-inline: 0;
    bottom: calc(78px + env(safe-area-inset-bottom, 0px));
    padding-bottom: 10px;
  }

  .details-save-btn {
    flex: 1 1 160px;
  }
}
</style>
