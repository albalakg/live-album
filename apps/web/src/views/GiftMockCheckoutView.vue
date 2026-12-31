<template>
  <main class="pay-page" dir="rtl">
    <div class="pay-card">
      <p class="pay-badge">סביבת בדיקה · אין חיוב אמיתי · הכסף לא עובר דרך SnapShare</p>
      <p v-if="loading">טוען…</p>
      <template v-else-if="page">
        <h1>תשלום מתנה</h1>
        <p>{{ page.event_name }}</p>
        <p>לתשלום: ₪{{ shekels(page.payment.total_amount) }}</p>
        <p v-if="error" class="err">{{ error }}</p>
        <button class="pay-btn" type="button" :disabled="busy" @click="finish('success')">אישור תשלום (בדיקה)</button>
        <button class="pay-btn-ghost" type="button" :disabled="busy" @click="finish('failure')">הדמיית כישלון</button>
      </template>
      <p v-else>דף התשלום לא נמצא.</p>
    </div>
  </main>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import { giftsApi, GiftMockPage, shekels } from "@/helpers/giftsApi";

export default defineComponent({
  name: "GiftMockCheckoutView",
  data() {
    return { loading: true, busy: false, error: "", page: null as GiftMockPage | null };
  },
  computed: {
    pageId(): string {
      return String(this.$route.query.page || "");
    },
  },
  created() {
    this.load();
  },
  methods: {
    shekels,
    async load() {
      try {
        this.page = await giftsApi.mockPage(this.pageId);
      } catch {
        this.page = null;
      } finally {
        this.loading = false;
      }
    },
    async finish(outcome: string) {
      this.busy = true;
      this.error = "";
      try {
        const payment = await giftsApi.mockComplete(this.pageId, outcome);
        this.$router.replace({ name: "publicGiftThanks", params: { publicId: payment.public_id } });
      } catch {
        this.error = "התשלום לא הושלם.";
      } finally {
        this.busy = false;
      }
    },
  },
});
</script>

<style scoped>
.pay-page { min-height: 100vh; display: grid; place-items: center; background: #f6f1ea; padding: 24px; }
.pay-card { width: min(480px, 100%); background: #fff; border-radius: 26px; padding: 28px; }
.pay-badge { font-weight: 800; color: #9a5b12; }
.pay-btn, .pay-btn-ghost { display: block; width: 100%; margin-top: 10px; border-radius: 999px; padding: 12px; font-weight: 800; cursor: pointer; }
.pay-btn { border: 0; background: #12100e; color: #fff; }
.pay-btn-ghost { border: 1.5px solid rgba(22,19,16,.11); background: #fff; }
.err { color: #9a3036; }
</style>
