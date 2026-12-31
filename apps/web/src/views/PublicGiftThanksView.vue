<template>
  <main class="gift-public" dir="rtl">
    <section class="card">
      <p v-if="loading">טוען…</p>
      <template v-else-if="payment">
        <p class="kicker">תודה</p>
        <h1>{{ payment.status === 'paid' ? 'המתנה התקבלה' : 'התשלום לא הושלם' }}</h1>
        <p v-if="payment.status === 'paid'">תודה {{ payment.payer_name }}. המתנה של ₪{{ shekels(payment.gift_amount) }} נקלטה.</p>
        <p v-else>אפשר לחזור לדף המתנה ולנסות שוב.</p>
        <p v-if="payment.blessing" class="blessing">{{ payment.blessing }}</p>
      </template>
      <p v-else>המתנה לא נמצאה.</p>
    </section>
  </main>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import { giftsApi, GiftPaymentRow, shekels } from "@/helpers/giftsApi";

export default defineComponent({
  name: "PublicGiftThanksView",
  data() {
    return { loading: true, payment: null as GiftPaymentRow | null };
  },
  created() {
    this.load();
  },
  methods: {
    shekels,
    async load() {
      try {
        this.payment = await giftsApi.status(String(this.$route.params.publicId || ""));
      } catch {
        this.payment = null;
      } finally {
        this.loading = false;
      }
    },
  },
});
</script>

<style scoped>
.gift-public { min-height: 100vh; display: grid; place-items: center; background: #f6f1ea; padding: 24px; }
.card { width: min(560px, 100%); background: #fff; border-radius: 26px; padding: 28px; }
.kicker { letter-spacing: .12em; font-weight: 800; color: #8a8278; }
.blessing { margin-top: 16px; padding: 12px; background: #fffcfa; border-radius: 14px; }
</style>
