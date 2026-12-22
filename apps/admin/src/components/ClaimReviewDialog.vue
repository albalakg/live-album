<script setup lang="ts">
import { computed, ref } from "vue";
import { useEnvironmentStore } from "@/stores/environment-store";
import type { AdminClaimRequest } from "@/types/admin-claims";

const props = defineProps<{
  request: AdminClaimRequest;
  decision: "approve" | "reject";
  busy: boolean;
  error: string;
}>();

const emit = defineEmits<{
  (e: "cancel"): void;
  (e: "confirm", note: string): void;
}>();

const environment = useEnvironmentStore();
const note = ref("");
const approving = computed(() => props.decision === "approve");
const removal = computed(() => props.request.type === "removal");
const vendorName = computed(() => props.request.vendor?.name ?? "הספק");

const title = computed(() => {
  if (approving.value) return removal.value ? "אישור בקשת הסרה" : "אישור בקשת בעלות";
  return removal.value ? "דחיית בקשת הסרה" : "דחיית בקשת בעלות";
});

const lines = computed(() => {
  const who = `${props.request.contact_name} · ${vendorName.value}`;
  if (!approving.value) {
    return [
      who,
      "הבקשה תסומן כנדחתה, והספק לא ישתנה.",
      "מומלץ לכתוב הערה פנימית עם סיבת הדחייה (למשל: לא הצלחנו לאמת שהפונה הוא בעל העסק).",
    ];
  }
  if (removal.value) {
    return [
      who,
      `אישור בקשת הסרה משהה את «${vendorName.value}»: הוא יוסר מהקטלוג של מארגני האירועים (מארגנים ששמרו אותו ימשיכו לראות את השורה אצלם).`,
      "אחרי האישור אפשר לשנות את הסטטוס של הספק מדף הספק.",
    ];
  }
  return [
    who,
    "הבקשה תסומן כמאושרת בלבד, והספק עצמו לא ישתנה אוטומטית.",
    "אחרי האישור: לוודא מול הפונה שהוא בעל העסק, ואז לערוך את הספק ולסמן «רישום עצמי» + «ספק מאומת» כדי להשלים את העברת הבעלות.",
  ];
});

function submit() {
  if (!props.busy) emit("confirm", note.value.trim());
}
</script>

<template>
  <div class="dialog-backdrop" @click.self="!busy && emit('cancel')" @keydown.esc="!busy && emit('cancel')">
    <div
      class="dialog-card"
      :class="{ 'is-prod-confirm': environment.isProd }"
      role="dialog"
      aria-modal="true"
      aria-labelledby="claim-review-title"
    >
      <p v-if="environment.isProd" class="prod-dialog-tag">PROD · {{ environment.meta.apiUrl }}</p>
      <h2 id="claim-review-title" class="dialog-title">{{ title }}</h2>
      <form @submit.prevent="submit">
        <div class="dialog-body">
          <p v-for="(line, index) in lines" :key="index">{{ line }}</p>
          <p v-if="environment.isProd">השינוי יישמר בשרת הייצור ויתועד ביומן הפעולות.</p>
        </div>
        <label class="claim-note-field">
          <span class="field-label">הערה פנימית{{ approving ? " (לא חובה)" : " (מומלץ)" }}</span>
          <textarea v-model="note" class="field-control" rows="3" maxlength="500" :disabled="busy" />
          <span class="claim-note-hint">ההערה נשמרת ביומן הפעולות של האדמין ולא נשלחת לפונה.</span>
        </label>
        <p v-if="error" class="form-error" role="alert">{{ error }}</p>
        <div class="dialog-actions">
          <button type="button" class="action-button action-button-ghost" :disabled="busy" @click="emit('cancel')">
            ביטול
          </button>
          <button
            type="submit"
            class="action-button"
            :class="!approving || removal ? 'action-button-danger' : 'action-button-primary'"
            :disabled="busy"
            :aria-disabled="busy ? 'true' : 'false'"
          >
            {{ busy ? "שומר…" : approving ? "אישור הבקשה" : "דחיית הבקשה" }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
