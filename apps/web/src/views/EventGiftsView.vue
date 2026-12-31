<template>
  <div class="gifts-page" dir="rtl">
    <header class="page-head">
      <div>
        <h1>מתנות באשראי</h1>
        <p class="lede">הגדרות תשלום לאורחים ורשימת המתנות שהתקבלו. המעקב הידני נשאר בתקציב.</p>
      </div>
      <router-link class="btn-link" to="/event/budget">למעקב המתנות הידני בתקציב</router-link>
    </header>

    <p v-if="error" class="err">{{ error }}</p>
    <p v-else-if="loading">טוען…</p>

    <template v-else-if="settings">
      <section class="card">
        <h2>הגדרות מתנה</h2>
        <label class="field">
          <span>מצב</span>
          <div class="pills">
            <button v-for="m in modes" :key="m.id" type="button" class="pill" :class="{ on: form.mode === m.id }" @click="form.mode = m.id">{{ m.label }}</button>
          </div>
        </label>
        <label class="field">
          <span>קישור חיצוני</span>
          <input v-model="form.external_link" class="txt" dir="ltr" maxlength="500" placeholder="https://" />
        </label>
        <label class="field">
          <span>סכומים מוצעים (₪, מופרדים בפסיק)</span>
          <input v-model="suggestedText" class="txt" dir="ltr" />
        </label>
        <div class="grid">
          <label class="field">
            <span>מינימום (₪)</span>
            <input v-model.number="minShekel" class="txt" type="number" min="1" dir="ltr" />
          </label>
          <label class="field">
            <span>מקסימום (₪)</span>
            <input v-model.number="maxShekel" class="txt" type="number" min="1" dir="ltr" />
          </label>
        </div>
        <label class="field">
          <span>מי משלם את עמלת הסליקה</span>
          <div class="pills">
            <button type="button" class="pill" :class="{ on: form.fee_payer === 'guest' }" @click="form.fee_payer = 'guest'">האורח</button>
            <button type="button" class="pill" :class="{ on: form.fee_payer === 'couple' }" @click="form.fee_payer = 'couple'">הזוג</button>
          </div>
          <small class="hint">עמלה נוכחית: {{ settings.fee_percent }}%. הכסף של המתנה עובר מהספק ישירות לזוג, לא דרך SnapShare.</small>
        </label>
        <p v-if="settings.warning" class="warn">{{ settings.warning }}</p>
        <button class="save" type="button" :disabled="saving" @click="save">שמירת הגדרות</button>
      </section>

      <section class="card">
        <h2>קליטת תשלומים (מדומה)</h2>
        <p>סטטוס KYC: <b>{{ kycLabel }}</b></p>
        <div class="pills">
          <button type="button" class="pill" @click="onboard">פתיחת חשבון מקבל</button>
          <button type="button" class="pill" @click="refreshKyc">רענון סטטוס</button>
        </div>
      </section>

      <section class="card">
        <h2>מתנות שהתקבלו</h2>
        <p v-if="!payments.length" class="hint">עדיין אין מתנות באשראי.</p>
        <table v-else class="tbl">
          <thead>
            <tr>
              <th>שם</th>
              <th>ברכה</th>
              <th>סכום</th>
              <th>סטטוס</th>
              <th>תודה נשלחה</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in payments" :key="p.public_id">
              <td>{{ p.payer_name }}</td>
              <td>{{ p.blessing || "—" }}</td>
              <td>₪{{ shekels(p.gift_amount) }}</td>
              <td>{{ statusLabel(p.status) }}</td>
              <td>
                <input type="checkbox" :checked="p.thanks_sent" @change="toggleThanks(p, ($event.target as HTMLInputElement).checked)" />
              </td>
            </tr>
          </tbody>
        </table>
      </section>
    </template>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import { giftsApi, GiftHostSettings, GiftPaymentRow, shekels } from "@/helpers/giftsApi";
import { notify } from "@/helpers/notify";

export default defineComponent({
  name: "EventGiftsView",
  data() {
    return {
      loading: true,
      saving: false,
      error: "",
      settings: null as GiftHostSettings | null,
      payments: [] as GiftPaymentRow[],
      form: { mode: "off" as GiftHostSettings["mode"], external_link: "", fee_payer: "guest" as "guest" | "couple" },
      suggestedText: "",
      minShekel: 18,
      maxShekel: 5000,
      modes: [
        { id: "off", label: "כבוי" },
        { id: "external_link", label: "קישור חיצוני" },
        { id: "payments", label: "תשלום באתר" },
      ],
    };
  },
  computed: {
    eventId(): number {
      return this.$store.getters["event/getEvent"]?.id;
    },
    kycLabel(): string {
      const s = this.settings?.recipient?.kyc_status || "not_started";
      return { not_started: "טרם התחיל", pending: "בבדיקה", verified: "אומת" }[s] || s;
    },
  },
  created() {
    this.load();
  },
  methods: {
    shekels,
    statusLabel(status: string) {
      return { pending: "ממתין", paid: "שולם", failed: "נכשל", refunded: "הוחזר", chargeback: "הכחשה", canceled: "בוטל" }[status] || status;
    },
    async load() {
      this.loading = true;
      this.error = "";
      try {
        this.settings = await giftsApi.settings(this.eventId);
        this.payments = await giftsApi.list(this.eventId);
        this.form.mode = this.settings.mode;
        this.form.external_link = this.settings.external_link || "";
        this.form.fee_payer = this.settings.fee_payer;
        this.suggestedText = (this.settings.suggested_amounts || []).map((n) => n / 100).join(", ");
        this.minShekel = this.settings.min_amount / 100;
        this.maxShekel = this.settings.max_amount / 100;
      } catch {
        this.error = "מתנות באשראי אינן זמינות בשרת הזה.";
      } finally {
        this.loading = false;
      }
    },
    async save() {
      this.saving = true;
      try {
        const suggested = this.suggestedText.split(",").map((s) => Math.round(Number(s.trim()) * 100)).filter((n) => n > 0);
        this.settings = await giftsApi.saveSettings(this.eventId, {
          mode: this.form.mode,
          external_link: this.form.external_link,
          fee_payer: this.form.fee_payer,
          suggested_amounts: suggested,
          min_amount: Math.round(this.minShekel * 100),
          max_amount: Math.round(this.maxShekel * 100),
        });
        notify({ type: "success", text: "הגדרות המתנה נשמרו" });
      } catch (e: unknown) {
        notify({ type: "error", text: "שמירת ההגדרות נכשלה" });
      } finally {
        this.saving = false;
      }
    },
    async onboard() {
      this.settings = await giftsApi.onboard(this.eventId);
    },
    async refreshKyc() {
      this.settings = await giftsApi.refreshKyc(this.eventId);
    },
    async toggleThanks(row: GiftPaymentRow, thanks: boolean) {
      const updated = await giftsApi.thanks(this.eventId, row.public_id, thanks);
      this.payments = this.payments.map((p) => (p.public_id === updated.public_id ? { ...p, ...updated } : p));
    },
  },
});
</script>

<style scoped>
.gifts-page { display: flex; flex-direction: column; gap: 16px; }
.page-head { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; }
.page-head h1 { margin: 0; font-size: 2rem; font-weight: 900; }
.lede, .hint { color: #5e564e; }
.card { background: #fff; border-radius: 26px; padding: 24px; box-shadow: 0 8px 24px rgba(18,16,14,.08); }
.card h2 { margin: 0 0 12px; }
.field { display: flex; flex-direction: column; gap: 8px; margin-bottom: 14px; }
.txt { border: 1.5px solid rgba(22,19,16,.11); border-radius: 14px; padding: 12px 14px; font: inherit; }
.pills { display: flex; flex-wrap: wrap; gap: 8px; }
.pill { border: 1.5px solid rgba(22,19,16,.11); background: #fff; border-radius: 999px; padding: 8px 14px; font-weight: 700; cursor: pointer; }
.pill.on { background: #12100e; color: #fff; }
.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.save { border: 0; border-radius: 999px; padding: 10px 18px; background: #12100e; color: #fff; font-weight: 800; cursor: pointer; }
.tbl { width: 100%; border-collapse: collapse; }
.tbl th, .tbl td { text-align: right; padding: 8px; border-bottom: 1px solid #eee; }
.warn, .err { color: #9a3036; font-weight: 700; }
.btn-link { font-weight: 800; }
@media (max-width: 700px) { .grid, .page-head { grid-template-columns: 1fr; display: grid; } }
</style>
