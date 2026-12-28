<template>
  <div class="plan-page" dir="rtl">
    <header class="page-head">
      <div>
        <p class="kicker">החבילה שלי ושדרוג</p>
        <h1>חבילה</h1>
        <p class="lede">תשלום אחד לאירוע, בלי מנוי. בשדרוג משלמים רק את ההפרש, וכל מה שכבר עשיתם נשמר.</p>
      </div>
    </header>

    <!-- Current package + usage: dark hero, light text -->
    <section class="cur-plan" aria-labelledby="cur-plan-title">
      <div class="cur-plan__main">
        <div class="cur-plan__k">החבילה הנוכחית</div>
        <h2 id="cur-plan-title">{{ currentPlanTitle }}</h2>
        <p class="cur-plan__desc">{{ currentPlanDesc }}</p>
      </div>
      <div class="cur-plan__usage">
        <div class="u">
          <div class="u__row">
            <span>קבצים באלבום</span>
            <b>{{ totalAssets }} מתוך {{ filesAllowedLabel }}</b>
          </div>
          <div class="prog" aria-hidden="true"><i :style="{ width: filesPct + '%' }"></i></div>
        </div>
        <div v-if="storageLabel" class="u">
          <div class="u__row">
            <span>שמירת האלבום</span>
            <b>{{ storageLabel }}</b>
          </div>
        </div>
        <div v-if="expiryLabel" class="u">
          <div class="u__row">
            <span>תוקף אחסון / מחיקה</span>
            <b>{{ expiryLabel }}</b>
          </div>
        </div>
      </div>
    </section>

    <div class="sec-h">
      <h2>חבילות לאירוע</h2>
      <span class="sec-h__note">תשלום אחד לאירוע · בשדרוג משלמים רק את ההפרש</span>
    </div>

    <section class="plans" aria-label="חבילות לאירוע">
      <article
        v-for="plan in plans"
        :key="plan.slug"
        class="plan-card"
        :class="{ 'is-current': plan.isCurrent, 'is-pop': plan.pop && !plan.isCurrent }"
      >
        <span v-if="plan.isCurrent" class="badge-top badge-top--current">החבילה שלכם</span>
        <span v-else-if="plan.pop" class="badge-top">הכי נבחרת</span>
        <h3>{{ plan.title }}</h3>
        <p class="price"><bdi>{{ plan.price }}</bdi></p>
        <p class="sub">{{ plan.sub }}</p>
        <ul>
          <li v-for="(feature, index) in plan.features" :key="plan.slug + '-' + index">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            <span>{{ feature }}</span>
          </li>
        </ul>
        <router-link
          v-if="plan.cta && canUpgrade"
          class="btn btn-block"
          :class="plan.pop ? 'btn-gold' : 'btn-primary'"
          :to="'/order?subscription=' + plan.slug"
        >
          {{ plan.cta }}
        </router-link>
        <p v-else-if="plan.isCurrent" class="state-note state-note--current">החבילה הנוכחית שלכם</p>
        <p v-else-if="plan.included" class="state-note">כלול בחבילה שלכם</p>
      </article>
    </section>

    <p v-if="!canUpgrade && !isPremium" class="locked-note">
      שדרוג חבילה זמין כשהאירוע בסטטוס ממתין או מוכן.
    </p>

    <!-- Prepaid WhatsApp add-ons (approved list only) -->
    <section v-if="showAddons" class="addons" aria-labelledby="addons-title">
      <div class="sec-h sec-h--in">
        <h2 id="addons-title">תוספות הודעות (תשלום מראש)</h2>
        <span class="sec-h__note">הודעות WhatsApp נקנות מראש, לפי צורך</span>
      </div>
      <div class="addons__grid">
        <div v-for="addon in addonCards" :key="addon.key" class="addon">
          <div class="addon__text">
            <b>{{ addon.title }}</b>
            <small>{{ addon.desc }}</small>
          </div>
          <div class="addon__buy">
            <b class="addon__price"><bdi>₪{{ addon.price }}</bdi></b>
            <span v-if="addon.owned" class="addon__owned">נרכש</span>
            <button
              v-else
              type="button"
              class="btn btn-sm"
              :class="addon.key === 'wa_pro' ? 'btn-primary' : 'btn-ghost'"
              :disabled="!addon.available || buyingKey !== ''"
              @click="buyAddon(addon.key)"
            >
              {{ buyingKey === addon.key ? "פותחים תשלום…" : "הוספה" }}
            </button>
          </div>
        </div>
      </div>
      <p v-if="addonError" class="addon-error" role="alert">{{ addonError }}</p>
    </section>

    <section v-if="paidPurchases.length" class="hist">
      <h2>היסטוריית רכישות</h2>
      <table>
        <thead>
          <tr><th>תאריך</th><th>פריט</th><th>סכום</th></tr>
        </thead>
        <tbody>
          <tr v-for="p in paidPurchases" :key="p.uid">
            <td>{{ formatDate(p.paid_at || p.created_at) }}</td>
            <td>{{ p.title }}<span v-if="p.quantity > 1"> × {{ p.quantity }}</span></td>
            <td><bdi>₪{{ p.amount }}</bdi></td>
          </tr>
        </tbody>
      </table>
    </section>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import Time from "@/helpers/time";
import { StatusEnum, SubscriptionTypesEnum } from "@/helpers/enums";
import { PLAN_FACTS } from "@snapshare/design/site";
import { isWhatsAppMessagingEnabled } from "@/helpers/features";
import {
  addonsApi,
  startAddonCheckout,
  type AddonCatalog,
  type AddonProductKey,
  type AddonPurchase,
} from "@/helpers/addons/api";

type PlanSlug = "demo" | "classic" | "premium";

const PLAN_PRICE: Record<PlanSlug, number> = { demo: 0, classic: 200, premium: 300 };

interface PlanCard {
  slug: PlanSlug;
  title: string;
  price: string;
  sub: string;
  features: string[];
  cta: string;
  isCurrent: boolean;
  included: boolean;
  pop: boolean;
}

interface AddonCard {
  key: "wa_pro" | "wa_topup";
  title: string;
  desc: string;
  price: number;
  owned: boolean;
  available: boolean;
}

export default defineComponent({
  name: "EventPlanView",

  data(): { catalog: AddonCatalog | null; buyingKey: string; addonError: string } {
    return {
      catalog: null as AddonCatalog | null,
      buyingKey: "" as string,
      addonError: "" as string,
    };
  },

  computed: {
    eventId(): number {
      return Number(this.$store.getters["event/getEvent"]?.id || 0);
    },
    totalAssets(): number {
      return Number(this.$store.getters["event/getTotalAssets"] || 0);
    },
    filesAllowed(): number | null {
      const allowed = this.$store.getters["user/getSubscriptionFilesAllowed"];
      return allowed == null ? null : Number(allowed);
    },
    filesAllowedLabel(): string {
      return this.filesAllowed == null ? "—" : String(this.filesAllowed);
    },
    filesPct(): number {
      if (!this.filesAllowed) return 0;
      return Math.min(100, Math.round((this.totalAssets / this.filesAllowed) * 100));
    },
    subscriptionName(): string {
      return String(this.$store.getters["user/getSubscriptionName"] || "");
    },
    currentSlug(): PlanSlug {
      const n = this.subscriptionName;
      if (n === SubscriptionTypesEnum.PREMIUM || n === "פרימיום") return "premium";
      if (n === SubscriptionTypesEnum.CLASSIC || n === "קלאסי") return "classic";
      return "demo";
    },
    isPremium(): boolean {
      return this.currentSlug === "premium";
    },
    currentPlanTitle(): string {
      const price = PLAN_PRICE[this.currentSlug];
      const name = this.currentSlug === "demo" ? "ניסיון" : this.currentSlug === "classic" ? "קלאסי" : "פרימיום";
      return name + " · " + (price ? "₪" + price : "חינם");
    },
    currentPlanDesc(): string {
      if (this.currentSlug === "demo") {
        return "לבדיקת המוצר לפני שמתחייבים. בשדרוג כל המידע נשמר.";
      }
      if (this.currentSlug === "classic") {
        return "האירוע פתוח. שדרוג לפרימיום עולה ₪100 בלבד (ההפרש).";
      }
      return "החבילה המלאה. אפשר להוסיף הודעות WhatsApp מראש לפי צורך.";
    },
    storageLabel(): string {
      const hours = Number(this.$store.getters["user/getSubscriptionFilesStorageTime"]) || 0;
      if (!hours) return "";
      const days = Math.round(hours / 24);
      if (days >= 60) {
        const months = Math.round(days / 30);
        return "כ-" + months + " חודשים";
      }
      if (days >= 1) return days + " ימים";
      return hours + " שעות";
    },
    expiryLabel(): string {
      const finish = this.$store.getters["event/getEventFinishTime"];
      const hours =
        Number(this.$store.getters["user/getSubscriptionFilesStorageTime"]) || 0;
      if (!finish || !hours) return "";
      const status = this.$store.getters["event/getEventStatus"];
      if (status === StatusEnum.PENDING || status === StatusEnum.READY) return "";
      return Time.addHours(finish, hours) || "";
    },
    canUpgrade(): boolean {
      const status = this.$store.getters["event/getEventStatus"];
      return (
        [StatusEnum.READY, StatusEnum.PENDING].includes(status) &&
        !this.isPremium
      );
    },
    plans(): PlanCard[] {
      const cur = this.currentSlug;
      const curPrice = PLAN_PRICE[cur];
      return (["demo", "classic", "premium"] as PlanSlug[]).map((slug) => {
        const fact = PLAN_FACTS.find((f: { slug: string }) => f.slug === slug);
        const price = PLAN_PRICE[slug];
        const isCurrent = slug === cur;
        const included = !isCurrent && price <= curPrice;
        let cta = "";
        if (!isCurrent && price > curPrice) {
          const diff = price - curPrice;
          const name = fact?.nameHe || slug;
          cta = curPrice > 0 ? "שדרוג בתוספת ₪" + diff : "שדרוג ל" + name + " · ₪" + diff;
        }
        return {
          slug,
          title: fact?.nameHe || slug,
          price: "₪" + price,
          sub: slug === "demo" ? "בלי כרטיס אשראי" : "תשלום אחד לאירוע",
          features: fact ? [...fact.features] : [],
          cta,
          isCurrent,
          included,
          pop: slug === "premium",
        };
      });
    },
    showAddons(): boolean {
      if (!isWhatsAppMessagingEnabled()) return false;
      if (this.catalog && !this.catalog.enabled) return false;
      return true;
    },
    addonCards(): AddonCard[] {
      const products = this.catalog?.products || [];
      const find = (key: string) => products.find((p) => p.key === key);
      const pro = find("wa_pro");
      const topup = find("wa_topup");
      const proOwned = Boolean(this.catalog?.whatsapp?.pro_addon || pro?.owned);
      return [
        {
          key: "wa_pro",
          title: "WhatsApp Pro",
          desc: "6 הודעות לכל אורח",
          price: pro ? Number(pro.price) : 129,
          owned: proOwned,
          available: pro ? Boolean(pro.available) || proOwned : true,
        },
        {
          key: "wa_topup",
          title: "תוספת הודעות",
          desc: "עוד 2 הודעות לכל אורח",
          price: topup ? Number(topup.price) : 59,
          owned: false,
          available: topup ? Boolean(topup.available) : true,
        },
      ];
    },
    paidPurchases(): AddonPurchase[] {
      const list = this.catalog?.purchases || [];
      return list.filter(
        (p: AddonPurchase) => p.status === "paid" && (p.product === "wa_pro" || p.product === "wa_topup")
      );
    },
  },

  methods: {
    formatDate(iso: string | null): string {
      if (!iso) return "";
      const d = new Date(iso);
      if (Number.isNaN(d.getTime())) return "";
      const dd = String(d.getDate()).padStart(2, "0");
      const mm = String(d.getMonth() + 1).padStart(2, "0");
      return dd + "/" + mm + "/" + d.getFullYear();
    },
    async loadCatalog() {
      if (!this.eventId || !isWhatsAppMessagingEnabled()) return;
      try {
        this.catalog = await addonsApi.catalog(this.eventId);
      } catch {
        this.catalog = null;
      }
    },
    async buyAddon(key: AddonProductKey) {
      if (!this.eventId || this.buyingKey) return;
      this.addonError = "";
      this.buyingKey = key;
      try {
        await startAddonCheckout(this.eventId, key, 1);
      } catch {
        this.addonError = "לא הצלחנו לפתוח את התשלום כרגע. נסו שוב בעוד רגע.";
        this.buyingKey = "";
      }
    },
  },

  async created() {
    if (!this.$store.getters["event/getEvent"]) return;
    await this.$store.dispatch("event/getEventAssets");
    await this.loadCatalog();
  },
});

</script>

<style lang="scss" scoped>
.plan-page {
  color: #161310;
}
.page-head {
  margin-bottom: 18px;
}
.kicker {
  margin: 0 0 4px;
  color: #8a6424;
  font-weight: 800;
  font-size: 0.86rem;
}
.page-head h1 {
  margin: 0;
  font-size: clamp(1.9rem, 3vw, 2.55rem);
  font-weight: 900;
  letter-spacing: -0.04em;
  color: #161310;
}
.lede {
  margin: 8px 0 0;
  color: #5e564e;
  max-width: 44em;
}

/* Dark hero */
.cur-plan {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 18px;
  align-items: center;
  background: #12100e;
  color: #f7f1e8;
  border-radius: 22px;
  padding: 22px 24px;
  margin-bottom: 26px;
}
.cur-plan__k {
  color: #e6c58f;
  font-size: 0.84rem;
  font-weight: 800;
}
.cur-plan h2 {
  margin: 2px 0 6px;
  color: #f7f1e8;
  font-size: 1.55rem;
  font-weight: 900;
}
.cur-plan__desc {
  margin: 0;
  color: #e2d8cb;
  font-size: 0.95rem;
  max-width: 40em;
}
.cur-plan__usage {
  display: grid;
  gap: 12px;
  min-width: 270px;
}
.u {
  font-size: 0.88rem;
  color: #ece3d7;
}
.u__row {
  display: flex;
  justify-content: space-between;
  gap: 14px;
}
.u__row span {
  color: #d9cfc2;
}
.u__row b {
  color: #f7f1e8;
  font-weight: 800;
}
.prog {
  display: block;
  height: 7px;
  border-radius: 999px;
  background: #3a3128;
  margin-top: 6px;
  overflow: hidden;
}
.prog i {
  display: block;
  height: 100%;
  background: #c9a36a;
  border-radius: 999px;
}

.sec-h {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  margin: 0 0 14px;
}
.sec-h h2 {
  margin: 0;
  font-size: 1.25rem;
  font-weight: 900;
  color: #161310;
}
.sec-h__note {
  color: #5e564e;
  font-size: 0.88rem;
}
.sec-h--in {
  margin-bottom: 4px;
}

.plans {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
  align-items: stretch;
}
.plan-card {
  position: relative;
  background: #fffcf7;
  border: 2px solid rgba(22, 19, 16, 0.12);
  border-radius: 22px;
  padding: 24px 20px 20px;
  display: flex;
  flex-direction: column;
  gap: 8px;
  color: #161310;
}
.plan-card.is-pop {
  border-color: #12100e;
}
.plan-card.is-current {
  background: #fbf6ec;
  border-color: #b8924f;
}
.badge-top {
  position: absolute;
  top: -13px;
  inset-inline-start: 18px;
  background: #12100e;
  color: #f7f1e8;
  border-radius: 999px;
  padding: 4px 12px;
  font-size: 0.78rem;
  font-weight: 800;
}
.badge-top--current {
  background: #c9a36a;
  color: #161310;
}
.plan-card h3 {
  margin: 0;
  font-size: 1.25rem;
  font-weight: 900;
  color: #161310;
}
.price {
  margin: 0;
  font-size: 2.1rem;
  font-weight: 900;
  line-height: 1.1;
  letter-spacing: -0.03em;
  color: #161310;
}
.sub {
  margin: -2px 0 0;
  color: #5e564e;
  font-size: 0.86rem;
}
.plan-card ul {
  list-style: none;
  margin: 6px 0 14px;
  padding: 0;
  display: grid;
  gap: 7px;
  font-size: 0.92rem;
  color: #3d3731;
}
.plan-card li {
  display: flex;
  gap: 8px;
  align-items: flex-start;
}
.plan-card li svg {
  flex: none;
  margin-top: 4px;
  color: #1f6f6a;
}
.plan-card li span {
  color: #3d3731;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 999px;
  padding: 12px 18px;
  font-weight: 800;
  text-decoration: none;
  border: 1px solid transparent;
  cursor: pointer;
  font-family: inherit;
  font-size: 0.95rem;
}
.btn-block {
  margin-top: auto;
  width: 100%;
}
.btn-primary {
  background: #12100e;
  color: #f7f1e8;
}
.btn-primary:hover {
  background: #2c2621;
  color: #fff;
}
.btn-gold {
  background: #c9a36a;
  color: #161310;
}
.btn-gold:hover {
  background: #d8b57e;
  color: #161310;
}
.btn-ghost {
  background: #fffcf7;
  color: #161310;
  border-color: rgba(22, 19, 16, 0.28);
}
.btn-ghost:hover {
  background: #ece4d8;
  color: #161310;
}
.btn-sm {
  padding: 8px 14px;
  font-size: 0.88rem;
}
.btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.state-note {
  margin: auto 0 0;
  padding: 11px 14px;
  border-radius: 999px;
  text-align: center;
  font-weight: 800;
  color: #5e564e;
  background: #f1ebe1;
}
.state-note--current {
  color: #1f6f6a;
  background: #e6f1ef;
}
.locked-note {
  margin: 14px 0 0;
  color: #5e564e;
  font-size: 0.9rem;
}

.addons {
  margin-top: 24px;
  background: #fffcf7;
  border: 1px solid rgba(22, 19, 16, 0.11);
  border-radius: 20px;
  padding: 18px 20px;
}
.addons__grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-top: 12px;
}
.addon {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  border: 1.5px solid rgba(22, 19, 16, 0.14);
  border-radius: 14px;
  padding: 12px 14px;
  background: #fff;
}
.addon__text b {
  display: block;
  color: #161310;
}
.addon__text small {
  color: #5e564e;
}
.addon__buy {
  display: flex;
  gap: 10px;
  align-items: center;
}
.addon__price {
  color: #161310;
  font-weight: 900;
}
.addon__owned {
  color: #1f6f6a;
  font-weight: 800;
  font-size: 0.88rem;
}
.addon-error {
  margin: 10px 0 0;
  color: #a3303b;
  font-weight: 700;
}

.hist {
  margin-top: 20px;
  background: #fffcf7;
  border: 1px solid rgba(22, 19, 16, 0.11);
  border-radius: 20px;
  padding: 18px 20px;
}
.hist h2 {
  margin: 0 0 8px;
  font-size: 1.1rem;
  color: #161310;
}
.hist table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.92rem;
}
.hist th,
.hist td {
  text-align: right;
  padding: 9px 8px;
  border-bottom: 1px solid rgba(22, 19, 16, 0.1);
  color: #161310;
}
.hist th {
  color: #5e564e;
  font-weight: 700;
  font-size: 0.86rem;
}

@media (max-width: 900px) {
  .plans,
  .addons__grid {
    grid-template-columns: 1fr;
  }
  .plan-card {
    padding-top: 26px;
  }
  .cur-plan {
    grid-template-columns: 1fr;
  }
  .cur-plan__usage {
    min-width: 0;
  }
}
</style>
