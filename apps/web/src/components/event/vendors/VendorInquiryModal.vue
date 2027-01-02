<template>
  <VendorModalShell
    :open="open"
    :title="sent ? 'הפנייה נשמרה' : 'פנייה ל' + vendor.name"
    :lede="sent ? '' : 'הספק יקבל את פרטי האירוע שמופיעים כאן. פרטי הקשר שלכם נשלחים רק אם תסמנו.'"
    title-id="vendor-inquiry-title"
    @close="$emit('close')"
  >
    <div v-if="sent" class="sent">
      <div class="okmark"><span v-html="ICONS.check" /></div>
      <p class="center">
        הפנייה נשמרה אצלכם תחת «הספקים שלי» בסטטוס «נשלחה פנייה».
        <template v-if="sent.whatsapp_url"> כדי שהספק יקבל אותה, שלחו אותה מהוואטסאפ שלכם:</template>
      </p>
      <a v-if="sent.whatsapp_url" class="btn btn-wa btn-block" :href="sent.whatsapp_url" target="_blank" rel="noopener">
        <span v-html="ICONS.chat" />פתיחה בוואטסאפ עם ההודעה
      </a>
      <p class="tiny muted center">בשלב הזה SnapShare לא שולחת הודעות לספקים בעצמה.</p>
      <button type="button" class="btn btn-ghost btn-block" @click="$emit('close')">סגירה</button>
    </div>
    <form v-else @submit.prevent="submit">
      <div class="facts">
        <span class="k">{{ context.event_type_name }}</span>
        <span v-if="context.date" class="k">{{ hebDate(context.date) }}</span>
        <span v-if="context.city" class="k">{{ context.city }}</span>
        <span v-if="context.guests" class="k">{{ context.guests }} אורחים</span>
      </div>
      <div v-if="packages.length" class="field">
        <label for="vi-pkg">חבילה (לא חובה)</label>
        <DsSelect id="vi-pkg" v-model="packageId" class="sel">
          <option :value="null">בלי חבילה מסוימת</option>
          <option v-for="p in packages" :key="p.id" :value="p.id">
            {{ p.name }}{{ p.price_on_request ? " · לפי הצעה" : p.price ? " · " + ils(p.price) : "" }}
          </option>
        </DsSelect>
      </div>
      <div class="field">
        <label for="vi-msg">ההודעה</label>
        <textarea id="vi-msg" v-model="message" class="txt" rows="4" maxlength="2000" required />
      </div>
      <label class="check">
        <input v-model="shareContact" type="checkbox" />
        <span>לשתף עם הספק את השם והמייל שלי, כדי שיחזור אליי</span>
      </label>
      <div v-if="shareContact" class="field">
        <label for="vi-phone">טלפון לחזרה (לא חובה)</label>
        <input id="vi-phone" v-model="phone" class="inp" type="tel" dir="ltr" placeholder="050-0000000" />
      </div>
      <label class="check">
        <input v-model="consent" type="checkbox" />
        <span>אני מאשר/ת לשלוח לספק את פרטי האירוע שמופיעים למעלה</span>
      </label>
      <p v-if="error" class="form-err" role="alert">{{ error }}</p>
      <button type="submit" class="btn btn-grad btn-block" :disabled="!consent || busy || message.trim().length < 2">
        <span v-html="ICONS.send" />שמירת הפנייה
      </button>
      <p v-if="!consent" class="tiny muted">יש לאשר את שליחת פרטי האירוע כדי להמשיך</p>
    </form>
  </VendorModalShell>
</template>

<script lang="ts">
import { defineComponent, ref, watch, type PropType } from "vue";
import VendorModalShell from "@/components/event/vendors/VendorModalShell.vue";
import { ICONS } from "@/helpers/vendors/icons";
import { hebDate, ils } from "@/helpers/vendors/format";
import type { InquiryResponse, VendorContext, VendorDetail, VendorPackage } from "@/helpers/vendors/types";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

export default defineComponent({
  name: "VendorInquiryModal",
  components: { DsSelect, VendorModalShell },
  props: {
    open: { type: Boolean, default: false },
    vendor: { type: Object as PropType<VendorDetail>, required: true },
    context: { type: Object as PropType<VendorContext>, required: true },
    packages: { type: Array as PropType<VendorPackage[]>, default: () => [] },
    presetPackageId: { type: Number as PropType<number | null>, default: null },
    busy: { type: Boolean, default: false },
    error: { type: String, default: "" },
    sent: { type: Object as PropType<InquiryResponse | null>, default: null },
  },
  emits: ["close", "submit"],
  setup(props, { emit }) {
    const message = ref("");
    const shareContact = ref(true);
    const phone = ref("");
    const consent = ref(false);
    const packageId = ref<number | null>(null);

    watch(
      () => props.open,
      (o) => {
        if (!o) return;
        message.value = `היי, אנחנו מתכננים ${props.context.event_type_name}${props.context.date ? " ב-" + hebDate(props.context.date, false) : ""}. נשמח לשמוע אם אתם פנויים ומה המחיר.`;
        consent.value = false;
        packageId.value = props.presetPackageId;
      },
      { immediate: true }
    );

    function submit() {
      emit("submit", {
        message: message.value.trim(),
        share_contact: shareContact.value,
        contact_phone: shareContact.value && phone.value.trim() ? phone.value.trim() : null,
        consent: consent.value,
        package_id: packageId.value,
        channel: "whatsapp",
      });
    }

    return { ICONS, hebDate, ils, message, shareContact, phone, consent, packageId, submit };
  },
});
</script>
