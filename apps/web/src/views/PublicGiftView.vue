<template>
  <main class="gift-public" dir="rtl">
    <section class="card" v-if="loading">טוען…</section>
    <section class="card" v-else-if="missing">
      <h1>המתנה אינה זמינה</h1>
    </section>
    <section class="card" v-else>
      <p class="kicker">מתנה</p>
      <h1>מתנה ל{{ settings?.event_name }}</h1>
      <p class="lede">בחרו סכום, כתבו ברכה, והמשיכו לדף התשלום המאובטח של הספק.</p>
      <div class="pills">
        <button v-for="n in settings?.suggested_amounts || []" :key="n" type="button" class="pill" :class="{ on: amountAgorot === n }" @click="amountAgorot = n; custom = ''">
          ₪{{ shekels(n) }}
        </button>
      </div>
      <label class="field">
        <span>סכום אחר (₪)</span>
        <input v-model="custom" class="txt" type="number" min="1" dir="ltr" @input="onCustom" />
      </label>
      <label class="field">
        <span>השם שלכם</span>
        <input v-model="payerName" class="txt" maxlength="120" />
      </label>
      <label class="field">
        <span>טלפון או אימייל</span>
        <input v-model="contact" class="txt" maxlength="190" />
      </label>
      <label class="field">
        <span>ברכה</span>
        <textarea v-model="blessing" class="txt" rows="3" maxlength="500" />
      </label>
      <p v-if="settings?.fee_payer === 'guest'" class="fee">עמלת סליקה: ₪{{ shekels(feeAgorot) }} · לתשלום: ₪{{ shekels(amountAgorot + feeAgorot) }}</p>
      <p v-else class="fee">הזוג מכסה את עמלת הסליקה. המתנה: ₪{{ shekels(amountAgorot) }}</p>
      <p v-if="error" class="err">{{ error }}</p>
      <button class="save" type="button" :disabled="busy" @click="submit">להמשך לתשלום</button>
    </section>
  </main>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import { giftsApi, GiftPublicSettings, shekels } from "@/helpers/giftsApi";

export default defineComponent({
  name: "PublicGiftView",
  data() {
    return {
      loading: true,
      missing: false,
      busy: false,
      error: "",
      settings: null as GiftPublicSettings | null,
      amountAgorot: 0,
      custom: "",
      payerName: "",
      contact: "",
      blessing: "",
    };
  },
  computed: {
    slug(): string {
      return String(this.$route.params.slug || "");
    },
    feeAgorot(): number {
      if (!this.settings) return 0;
      return Math.round(this.amountAgorot * this.settings.fee_percent / 100);
    },
  },
  created() {
    this.load();
  },
  methods: {
    shekels,
    async load() {
      try {
        this.settings = await giftsApi.publicSettings(this.slug);
        this.amountAgorot = this.settings.suggested_amounts[0] || this.settings.min_amount;
      } catch {
        this.missing = true;
      } finally {
        this.loading = false;
      }
    },
    onCustom() {
      const n = Math.round(Number(this.custom) * 100);
      if (n > 0) this.amountAgorot = n;
    },
    async submit() {
      this.error = "";
      if (!this.payerName.trim()) {
        this.error = "נא למלא שם.";
        return;
      }
      this.busy = true;
      try {
        const res = await giftsApi.pay(this.slug, {
          gift_amount: this.amountAgorot,
          payer_name: this.payerName.trim(),
          payer_contact: this.contact.trim(),
          blessing: this.blessing.trim(),
        });
        window.location.href = res.redirect_url;
      } catch {
        this.error = "לא ניתן להתחיל את התשלום. בדקו את הסכום ונסו שוב.";
      } finally {
        this.busy = false;
      }
    },
  },
});
</script>

<style scoped>
.gift-public { min-height: 100vh; display: grid; place-items: center; background: #f6f1ea; padding: 24px; }
.card { width: min(560px, 100%); background: #fff; border-radius: 26px; padding: 28px; box-shadow: 0 8px 24px rgba(18,16,14,.08); }
.kicker { letter-spacing: .12em; font-weight: 800; color: #8a8278; }
h1 { margin: 0 0 8px; }
.lede, .fee { color: #5e564e; }
.pills { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0; }
.pill { border: 1.5px solid rgba(22,19,16,.11); background: #fff; border-radius: 999px; padding: 8px 14px; font-weight: 700; cursor: pointer; }
.pill.on { background: #12100e; color: #fff; }
.field { display: flex; flex-direction: column; gap: 8px; margin-bottom: 12px; }
.txt { border: 1.5px solid rgba(22,19,16,.11); border-radius: 14px; padding: 12px 14px; font: inherit; }
.save { border: 0; border-radius: 999px; padding: 12px 18px; background: #12100e; color: #fff; font-weight: 800; cursor: pointer; width: 100%; }
.err { color: #9a3036; font-weight: 700; }
</style>
