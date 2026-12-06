<template>
  <div class="event-details">
    <header class="page-head">
      <div>
        <h1>פרטי האירוע</h1>
        <p class="lede">
          שם, תאריך, מקום, קישורים וטקסט ברכה — המידע הכללי של האירוע. פרטים אלה משמשים גם כברירת מחדל בהודעות לאורחים.
        </p>
      </div>
    </header>

    <EventDetailsForm ref="detailsForm" />
  </div>
</template>

<script lang="ts">
import EventDetailsForm from "@/components/event/EventDetailsForm.vue";
import { defineComponent } from "vue";
import type {
  NavigationGuardNext,
  RouteLocationNormalized,
} from "vue-router";

export default defineComponent({
  name: "EventDetailsView",

  components: {
    EventDetailsForm,
  },

  beforeRouteLeave(
    _to: RouteLocationNormalized,
    _from: RouteLocationNormalized,
    next: NavigationGuardNext
  ) {
    const form = this.$refs.detailsForm as { isDirty?: boolean } | undefined;
    if (form?.isDirty && !window.confirm("יש שינויים שלא נשמרו. לעזוב בלי לשמור?")) {
      next(false);
      return;
    }
    next();
  },
});
</script>

<style lang="scss" scoped>
.event-details {
  display: flex;
  flex-direction: column;
  min-height: calc(100vh - 72px - 24px);
}
.page-head {
  margin-bottom: 18px;
}
.page-head h1 {
  margin: 0;
  font-size: clamp(1.9rem, 3vw, 2.55rem);
  font-weight: 900;
  letter-spacing: -0.04em;
}
.lede {
  margin: 8px 0 0;
  color: #5e564e;
  font-size: 1.05rem;
  max-width: 42em;
}
@media (max-width: 900px) {
  .event-details {
    min-height: calc(100vh - 72px - 128px);
  }
}
</style>

<style lang="scss">
/* Extra inset when the rail is collapsed (the 148px gutter is on .event-main). */
.event-main.is-sidebar-collapsed .details-save-bar {
  inset-inline-start: calc(var(--host-sidebar, 72px) + 148px);
}
/* Keep the floating help button clear of the sticky save bar. */
body:has(.event-details .details-save-bar) .assist,
body:has(.event-details .details-save-bar) .assist-fab--wa {
  bottom: calc(112px + env(safe-area-inset-bottom, 0px));
}
@media (max-width: 900px) {
  body:has(.event-details .details-save-bar) .assist,
  body:has(.event-details .details-save-bar) .assist-fab--wa {
    bottom: calc(176px + env(safe-area-inset-bottom, 0px));
  }
}
</style>
