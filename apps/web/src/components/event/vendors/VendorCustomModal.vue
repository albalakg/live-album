<template>
  <Teleport to="body">
    <div v-if="open" class="vcm-scrim" @click="$emit('close')" />
    <div
      v-if="open"
      class="vcm-modal"
      role="dialog"
      aria-modal="true"
      aria-label="הוספת ספק פרטי לאירוע"
      data-testid="custom-vendor-modal"
    >
      <header class="vcm-head">
        <div>
          <h2>הוספת ספק פרטי לאירוע</h2>
          <p>ספק שלא נמצא בקטלוג — נשמר עבור האירוע הזה בלבד.</p>
        </div>
        <button class="vcm-close" type="button" aria-label="סגור" @click="$emit('close')">×</button>
      </header>
      <form class="vcm-body" @submit.prevent="submit">
        <label class="vcm-fld">
          <span>שם הספק *</span>
          <input v-model="name" class="vcm-inp" type="text" required maxlength="160" placeholder="למשל: אורי עיצוב פרחים" data-testid="custom-vendor-name" />
        </label>
        <div class="vcm-row2">
          <label class="vcm-fld">
            <span>קטגוריה</span>
            <DsSelect v-model="categoryKey" class="vcm-inp" data-testid="custom-vendor-cat">
              <option v-for="c in categoryOptions" :key="c.key" :value="c.key">{{ c.label }}</option>
            </DsSelect>
          </label>
          <label class="vcm-fld">
            <span>סטטוס</span>
            <DsSelect v-model="status" class="vcm-inp">
              <option value="saved">נשמר</option>
              <option value="sent">פנייה נשלחה</option>
              <option value="quote">הצעת מחיר</option>
              <option value="booked">נסגר</option>
            </DsSelect>
          </label>
        </div>
        <div class="vcm-row2">
          <label class="vcm-fld">
            <span>טלפון</span>
            <input v-model="phone" class="vcm-inp" type="tel" maxlength="60" placeholder="050-0000000" />
          </label>
          <label class="vcm-fld">
            <span>עיר / אזור</span>
            <input v-model="city" class="vcm-inp" type="text" maxlength="120" placeholder="תל אביב" />
          </label>
        </div>
        <p class="vcm-note">משימות קיימות עם שם ספק זהה יקושרו אוטומטית (עם אפשרות לביטול).</p>
        <div class="vcm-foot">
          <button class="vcm-btn" type="button" @click="$emit('close')">ביטול</button>
          <button class="vcm-btn vcm-btn-primary" type="submit" :disabled="!name.trim() || saving" data-testid="custom-vendor-submit">
            {{ saving ? "שומר…" : "הוספה לאירוע" }}
          </button>
        </div>
      </form>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, ref, watch } from "vue";
import type { CreateCustomVendorPayload, VendorEventStatus } from "@/helpers/vendors/types";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

const CATEGORY_OPTIONS = [
  { key: "venue", label: "אולם וגן אירועים" },
  { key: "catering", label: "קייטרינג" },
  { key: "photography", label: "צילום" },
  { key: "dj", label: "מוזיקה ו־DJ" },
  { key: "flowers", label: "פרחים ועיצוב" },
  { key: "attire", label: "לבוש וסטיילינג" },
  { key: "beauty", label: "איפור ושיער" },
  { key: "attractions", label: "אטרקציות" },
  { key: "rabbi", label: "רב / עורך טקס" },
  { key: "other", label: "אחר" },
];

export default defineComponent({
  components: { DsSelect },
  name: "VendorCustomModal",
  props: {
    open: { type: Boolean, default: false },
    initialName: { type: String, default: "" },
    saving: { type: Boolean, default: false },
  },
  emits: ["close", "save"],
  setup(props, { emit }) {
    const name = ref("");
    const categoryKey = ref("other");
    const status = ref<VendorEventStatus>("saved");
    const phone = ref("");
    const city = ref("");

    watch(
      () => [props.open, props.initialName] as const,
      ([isOpen, init]) => {
        if (isOpen) {
          name.value = init || "";
          categoryKey.value = "other";
          status.value = "saved";
          phone.value = "";
          city.value = "";
        }
      },
      { immediate: true }
    );

    function submit() {
      if (!name.value.trim()) return;
      const payload: CreateCustomVendorPayload = {
        name: name.value.trim(),
        category_key: categoryKey.value || "other",
        status: status.value,
        phone: phone.value.trim() || null,
        city: city.value.trim() || null,
      };
      emit("save", payload);
    }

    return {
      name,
      categoryKey,
      status,
      phone,
      city,
      categoryOptions: CATEGORY_OPTIONS,
      submit,
    };
  },
});
</script>

<style scoped lang="scss">
.vcm-scrim {
  position: fixed;
  inset: 0;
  background: rgba(20, 18, 16, 0.45);
  z-index: 1210;
}
.vcm-modal {
  position: fixed;
  z-index: 1212;
  left: 50%;
  top: 12vh;
  transform: translateX(-50%);
  width: min(460px, calc(100vw - 24px));
  background: #faf7f2;
  color: #161310;
  border-radius: 16px;
  padding: 18px 20px;
  box-shadow: 0 20px 56px rgba(0, 0, 0, 0.24);
  direction: rtl;
  font-family: inherit;
}
.vcm-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 10px;
  margin-bottom: 12px;
  h2 { margin: 0; font-size: 1.15rem; color: #161310; }
  p { margin: 3px 0 0; font-size: 0.85rem; color: #5e564e; }
}
.vcm-close {
  border: 0;
  background: transparent;
  color: #161310;
  width: 32px;
  height: 32px;
  border-radius: 8px;
  font-size: 1.3rem;
  line-height: 1;
  cursor: pointer;
  &:hover { background: #ece4d7; }
}
.vcm-body {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.vcm-fld {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 0.85rem;
}
.vcm-inp {
  width: 100%;
  box-sizing: border-box;
  height: 38px;
  padding: 0 10px;
  border: 1px solid rgba(22, 19, 16, 0.22);
  border-radius: 10px;
  background: #fffcfa;
  color: #161310;
  font: inherit;
  font-size: 0.9rem;
}
.vcm-row2 {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}
.vcm-note {
  margin: 0;
  font-size: 0.8rem;
  color: #5e564e;
  background: #f1e8da;
  padding: 8px 10px;
  border-radius: 10px;
}
.vcm-foot {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 4px;
}
.vcm-btn {
  height: 36px;
  padding: 0 14px;
  border-radius: 10px;
  border: 1px solid rgba(22, 19, 16, 0.18);
  background: #fff;
  color: #161310;
  font: inherit;
  font-size: 0.88rem;
  font-weight: 600;
  cursor: pointer;
  &:hover { background: #f1e8da; }
  &:disabled { opacity: 0.55; cursor: not-allowed; }
}
.vcm-btn-primary {
  background: #2c241c;
  color: #fff;
  border-color: #2c241c;
  &:hover { background: #3f3429; color: #fff; }
}
</style>
