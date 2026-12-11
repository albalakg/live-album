<template>
  <article class="ea-vcard">
    <div class="ea-v-mono" aria-hidden="true">{{ initial }}</div>
    <div class="ea-v-main">
      <div class="ea-v-top">
        <b>{{ vendor.name }}</b>
        <span v-if="vendor.rating" class="ea-rate"><EventAssistantIcon name="star" :size="13" /> {{ vendor.rating }}</span>
      </div>
      <div class="ea-v-meta">{{ meta }}</div>
      <div class="ea-v-price">{{ price }}</div>
      <div v-if="reason" class="ea-v-why"><EventAssistantIcon name="check" :size="13" /> {{ reason }}</div>
      <div class="ea-v-btns">
        <button v-if="!saved" class="ea-btn ea-sm ea-primary" type="button" :disabled="saving" @click="save">
          {{ saving ? "שומרים…" : "שמירה לספקים שלי" }}
        </button>
        <span v-else class="ea-btn ea-sm ea-saved" role="status"><EventAssistantIcon name="check" :size="14" /> נשמר</span>
        <router-link class="ea-btn ea-sm" :to="'/event/vendors/' + vendor.id" @click="$emit('navigate')">לפרופיל</router-link>
      </div>
    </div>
  </article>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import EventAssistantIcon from "./EventAssistantIcon.vue";
import type { VendorCardData } from "@/helpers/assistant/types";
import { vendorsApi } from "@/helpers/vendors/api";
import { applyActionResult } from "@/helpers/assistant/effects";
import { notify } from "@/helpers/notify";

/** A vendor from the catalog inside the chat. "שמירה" is the host's own click (no extra card needed). */
export default defineComponent({
  name: "EventAssistantVendorCard",
  components: { EventAssistantIcon },
  props: {
    vendor: { type: Object as PropType<VendorCardData>, required: true },
    eventId: { type: Number, required: true },
  },
  emits: ["navigate"],
  data() {
    return { saving: false, saved: !!this.vendor.mine };
  },
  computed: {
    initial(): string {
      return (this.vendor.name || "?").trim().charAt(0);
    },
    meta(): string {
      return [this.vendor.category?.name, this.vendor.city || this.vendor.region_name].filter(Boolean).join(" · ");
    },
    price(): string {
      if (this.vendor.is_index_listing && !this.vendor.price_from) return "תמחור מול הספק · לא מאומת";
      if (this.vendor.price_on_request || !this.vendor.price_from) return "מחיר לפי הצעה";
      return "החל מ-" + Number(this.vendor.price_from).toLocaleString("he-IL") + " ₪";
    },
    reason(): string {
      return this.vendor.match?.reasons?.[0] || "";
    },
  },
  methods: {
    async save() {
      this.saving = true;
      try {
        await vendorsApi.save(this.eventId, this.vendor.id);
        this.saved = true;
        applyActionResult(this.eventId, { resource: "vendors" });
      } catch {
        notify({ type: "error", text: "לא הצלחנו לשמור את הספק" });
      } finally {
        this.saving = false;
      }
    },
  },
});
</script>
