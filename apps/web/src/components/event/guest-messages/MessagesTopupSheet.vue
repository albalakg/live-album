<template>
  <MessagesSheetFrame title="הוספת הודעות למכסה" size="narrow" @close="$emit('close')">
    <p class="lead" style="margin-bottom: 14px">{{ lead }}</p>
    <section class="card" style="border-color: rgba(224, 100, 110, 0.35)">
      <div class="row between">
        <div>
          <div class="h2">עוד {{ topupCount }} הודעות לכל אורח</div>
          <div class="sub">אחרי התוספת, גם התזכורת וגם {{ lastName ? "הודעת \"" + lastName + "\"" : "התודה" }} ייכנסו לכולם.</div>
        </div>
      </div>
      <div class="chip c-warn" style="margin-top: 12px">מחיר לדוגמה</div>
    </section>
    <template #foot>
      <button class="btn btn-pri" type="button" style="flex: 1" :disabled="buying" @click="buy">להוספה · מחיר לדוגמה</button>
      <button class="btn btn-ghost" type="button" @click="$emit('close')">ביטול</button>
    </template>
  </MessagesSheetFrame>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesSheetFrame from "./MessagesSheetFrame.vue";
import { gm, journeyItems, pendingGuests, perGuestLimit, quotaItems } from "@/helpers/messaging/store";
import { perGuest } from "@/helpers/messaging/journey";
import { startAddonCheckout } from "@/helpers/addons/api";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";

export default defineComponent({
  name: "MessagesTopupSheet",
  components: { MessagesSheetFrame },
  emits: ["close"],
  data() {
    return { buying: false };
  },
  computed: {
    topupCount(): number {
      return gm.overview?.quota.pricing.topup.per_guest || 2;
    },
    lastName(): string {
      const on = quotaItems(journeyItems()).filter((i) => i.on);
      return on.length ? on[on.length - 1].name : "";
    },
    lead(): string {
      const n = perGuestLimit();
      const pkg = gm.overview?.quota.package.label || "";
      const c = perGuest(quotaItems(journeyItems()));
      if (c.withNudge > n) {
        return `בחבילת ${pkg} יש ${n} הודעות לכל אורח. עם התזכורת, ${pendingGuests().length} ההזמנות שעוד לא ענו מגיעות ל-${c.withNudge} הודעות, ואז ${this.lastName ? "הודעת \"" + this.lastName + "\"" : "ההודעה האחרונה"} לא תצא אליהן.`;
      }
      return `בחבילת ${pkg} יש ${n} הודעות לכל אורח. תוספת נותנת מקום להודעות נוספות, כמו עדכון דחוף או קישור למתנה.`;
    },
  },
  methods: {
    async buy() {
      this.buying = true;
      try {
        await startAddonCheckout(gm.eventId, "wa_topup", 1);
      } catch (e) {
        notify({ type: "error", text: msgError(e, "לא הצלחנו לפתוח את דף התשלום"), duration: 5000 });
        this.buying = false;
      }
    },
  },
});
</script>
