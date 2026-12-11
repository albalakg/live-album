<template>
  <VendorModalShell
    :open="open"
    :title="done ? 'הבקשה התקבלה' : INDEX_CLAIM_LINK"
    :lede="done ? '' : 'הפרופיל מבוסס על מידע פומבי. ספרו לנו מי אתם, ונחזור אליכם במייל אחרי בדיקה. לא נשלחות הודעות אוטומטיות לספקים.'"
    title-id="vendor-claim-title"
    @close="$emit('close')"
  >
    <div v-if="done" class="sent" data-testid="claim-done">
      <div class="okmark"><span v-html="ICONS.check" /></div>
      <p class="center" data-testid="claim-done-text">
        <template v-if="done.type === 'claim'">
          קיבלנו את הבקשה לקחת בעלות על «{{ vendor.name }}». נבדוק אותה וניצור איתך קשר בכתובת {{ lastEmail }}.
        </template>
        <template v-else>
          קיבלנו את הבקשה להסיר את «{{ vendor.name }}» מהאינדקס. נבדוק אותה וניצור איתך קשר בכתובת {{ lastEmail }}.
        </template>
      </p>
      <p v-if="done.duplicate" class="tiny muted center">כבר קיימת בקשה פתוחה כזו מהכתובת הזו, אין צורך לשלוח שוב.</p>
      <router-link
        v-if="done.type === 'claim'"
        class="btn btn-grad btn-block"
        :to="{ path: '/vendors/apply' }"
        data-testid="claim-apply-link"
        @click="$emit('close')"
      >
        <span v-html="ICONS.arrowLeft" />להשלמת הרשמה מלאה כספק
      </router-link>
      <button type="button" class="btn btn-ghost btn-block" @click="$emit('close')">סגירה</button>
    </div>

    <form v-else novalidate @submit.prevent="submit">
      <div class="seg" role="radiogroup" aria-label="סוג הבקשה">
        <button
          v-for="t in CLAIM_TYPES"
          :key="t.key"
          type="button"
          role="radio"
          class="seg-btn"
          :class="{ on: type === t.key }"
          :aria-checked="type === t.key"
          :data-type="t.key"
          @click="type = t.key"
        >
          {{ t.label }}
        </button>
      </div>
      <p class="small seg-help">
        <template v-if="type === 'claim'">נבדוק שאתם בעלי העסק ונעזור לכם לעדכן את הפרופיל, התמונות והמחירים.</template>
        <template v-else>נבדוק את הבקשה ונסיר את הפרופיל מהאינדקס. הוא לא יופיע יותר בחיפושים של מארחים.</template>
      </p>

      <div class="field">
        <label for="vc-name">שם מלא</label>
        <input id="vc-name" v-model.trim="name" class="inp" type="text" autocomplete="name" maxlength="120" required />
      </div>
      <div class="field">
        <label for="vc-email">אימייל</label>
        <input id="vc-email" v-model.trim="email" class="inp" type="email" dir="ltr" autocomplete="email" maxlength="190" required />
      </div>
      <div class="field">
        <label for="vc-phone">טלפון (לא חובה)</label>
        <input id="vc-phone" v-model.trim="phone" class="inp" type="tel" dir="ltr" autocomplete="tel" placeholder="050-0000000" maxlength="32" />
      </div>
      <div class="field">
        <label for="vc-proof">קישור לאתר או לאינסטגרם של העסק, לאימות (לא חובה)</label>
        <input id="vc-proof" v-model.trim="proof" class="inp" type="text" dir="ltr" placeholder="https://instagram.com/…" maxlength="255" />
      </div>
      <div class="field">
        <label for="vc-notes">הערות (לא חובה)</label>
        <textarea id="vc-notes" v-model="notes" class="txt" rows="3" maxlength="2000" />
      </div>

      <p v-if="error" class="form-err" role="alert" data-testid="claim-error">{{ error }}</p>
      <button type="submit" class="btn btn-grad btn-block" :disabled="busy">
        {{ busy ? "שולח…" : type === "claim" ? "שליחת בקשת בעלות" : "שליחת בקשת הסרה" }}
      </button>
      <p class="tiny muted claim-fine">הפרטים נשמרים רק לצורך בדיקת הבקשה.</p>
    </form>
  </VendorModalShell>
</template>

<script lang="ts">
import { defineComponent, ref, watch, type PropType } from "vue";
import VendorModalShell from "@/components/event/vendors/VendorModalShell.vue";
import { vendorsApi } from "@/helpers/vendors/api";
import { ICONS } from "@/helpers/vendors/icons";
import { CLAIM_TYPES, INDEX_CLAIM_LINK } from "@/helpers/vendors/index-listing";
import type { ClaimRequestResponse, ClaimRequestType } from "@/helpers/vendors/types";

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function apiError(e: unknown): string {
  const err = e as { response?: { status?: number; data?: { message?: string; errors?: Record<string, string[]> } } };
  const res = err?.response;
  if (res?.status === 429) return "יותר מדי ניסיונות. נסו שוב בעוד דקה.";
  if (res?.status === 404) return "הפרופיל הזה כבר לא זמין.";
  const first = res?.data?.errors ? Object.values(res.data.errors)[0]?.[0] : null;
  return first || res?.data?.message || "לא הצלחנו לשלוח את הבקשה. נסו שוב.";
}

/** Owner of an unverified index listing: claim it, or ask for its removal. Works without signing in. */
export default defineComponent({
  name: "VendorClaimModal",
  components: { VendorModalShell },
  props: {
    open: { type: Boolean, default: false },
    vendor: { type: Object as PropType<{ id: number; name: string }>, required: true },
  },
  emits: ["close"],
  setup(props) {
    const type = ref<ClaimRequestType>("claim");
    const name = ref("");
    const email = ref("");
    const phone = ref("");
    const proof = ref("");
    const notes = ref("");
    const busy = ref(false);
    const error = ref("");
    const done = ref<ClaimRequestResponse | null>(null);
    const lastEmail = ref("");

    watch(
      () => props.open,
      (o) => {
        if (!o) return;
        type.value = "claim";
        error.value = "";
        done.value = null;
        busy.value = false;
      }
    );

    async function submit() {
      error.value = "";
      if (name.value.length < 2) {
        error.value = "נא למלא שם מלא.";
        return;
      }
      if (!EMAIL_RE.test(email.value)) {
        error.value = "כתובת האימייל לא תקינה.";
        return;
      }
      busy.value = true;
      try {
        done.value = await vendorsApi.claimRequest(props.vendor.id, {
          type: type.value,
          contact_name: name.value,
          contact_email: email.value,
          contact_phone: phone.value || null,
          proof_url: proof.value || null,
          notes: notes.value.trim() || null,
        });
        lastEmail.value = email.value;
      } catch (e) {
        error.value = apiError(e);
      } finally {
        busy.value = false;
      }
    }

    return { ICONS, CLAIM_TYPES, INDEX_CLAIM_LINK, type, name, email, phone, proof, notes, busy, error, done, lastEmail, submit };
  },
});
</script>
