<template>
  <MessagesSheetFrame title="דוח מנות לקייטרינג" size="wide" @close="$emit('close')">
    <p v-if="!report" class="empty">טוען…</p>
    <div v-else class="ed-wrap">
      <div class="ed-grid">
        <section class="card" style="box-shadow: none">
          <div class="h2">הסיכום</div>
          <div class="sub">{{ report.people }} אורחים מגיעים · {{ report.households }} הזמנות<span v-if="report.kids"> · מתוכם {{ report.kids === 1 ? "ילד אחד" : report.kids + " ילדים" }}</span></div>
          <div v-if="report.meals.length" class="meals" style="margin-top: 10px">
            <div v-for="m in report.meals" :key="m.label" class="meal">
              <span>{{ m.label }}</span>
              <div class="bar"><i :style="{ width: (m.count / max) * 100 + '%' }"></i></div>
              <b>{{ m.count }}</b>
            </div>
          </div>
          <p v-else class="sub" style="margin-top: 10px">עוד אין אורחים שאישרו הגעה.</p>
          <span v-if="report.unanswered" class="chip c-warn" style="margin-top: 12px">{{ report.unanswered }} הזמנות לא ענו על התפריט</span>
          <span v-if="report.allergies" class="chip c-warn" style="margin-top: 12px">{{ report.allergies }} עם אלרגיות, הפירוט בקובץ</span>
          <button class="btn btn-ghost btn-block" type="button" style="margin-top: 14px" :disabled="downloading" @click="download"><MessagesIcon name="download" /> הורדה ל-Excel</button>
        </section>
        <div class="field">
          <label for="gm-cat-phone">מספר הקייטרינג</label>
          <input id="gm-cat-phone" v-model="phone" class="input" type="tel" inputmode="tel" placeholder="03-5550000" />
          <div class="sub">ההודעה תישלח לוואטסאפ, עם קישור לקובץ האקסל.</div>
          <div v-if="!report.can_send" class="note"><MessagesIcon name="alert" /> שליחת הדוח בוואטסאפ עוד לא זמינה בחשבון הזה. אפשר להוריד את הקובץ ולשלוח אותו בעצמכם.</div>
        </div>
      </div>
      <div class="preview-col">
        <div class="flabel" style="text-align: center; margin-bottom: 8px">כך הקייטרינג יראה את ההודעה</div>
        <MessagesPhonePreview :header="header" :body="body" footer="" :buttons="['הורדת הקובץ Excel']" :sender="'SnapShare'" />
      </div>
    </div>
    <template #foot>
      <button class="btn btn-wa" type="button" style="flex: 1" :disabled="sending || !phone || !report || !report.can_send" @click="send"><MessagesIcon name="wa" /> שליחה ל-{{ phone || "…" }}</button>
      <button class="btn btn-ghost" type="button" @click="$emit('close')">ביטול</button>
    </template>
  </MessagesSheetFrame>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesSheetFrame from "./MessagesSheetFrame.vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesPhonePreview from "./MessagesPhonePreview.vue";
import { downloadCatererFile, gm, saveSettings } from "@/helpers/messaging/store";
import { messagingApi } from "@/helpers/messaging/api";
import { CatererReport } from "@/helpers/messaging/types";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";

export default defineComponent({
  name: "MessagesCatererSheet",
  components: { MessagesSheetFrame, MessagesIcon, MessagesPhonePreview },
  emits: ["close"],
  data() {
    return { report: null as CatererReport | null, phone: "", sending: false, downloading: false };
  },
  computed: {
    max(): number {
      return Math.max(1, ...(this.report?.meals || []).map((m) => m.count));
    },
    header(): string {
      return `סיכום מנות · ${this.report?.event.name || ""}`;
    },
    body(): string {
      const r = this.report;
      if (!r) return "";
      const lines = r.meals.map((m) => `${m.label}: ${m.count}`).join("\n");
      const kids = r.kids ? `\n\nמתוכם ${r.kids === 1 ? "ילד אחד" : r.kids + " ילדים"}.` : "";
      const allergies = r.allergies ? `\n\nיש ${r.allergies} אורחים עם אלרגיות. הפירוט המלא בקובץ המצורף.` : "";
      return `היי, זה סיכום המנות ל${r.event.name}${r.event.date ? " בתאריך " + r.event.date : ""}, ל-${r.people} אורחים:\n\n${lines}${kids}${allergies}`;
    },
  },
  async created() {
    try {
      this.report = await messagingApi.caterer(gm.eventId);
      this.phone = this.report.caterer_phone || "";
    } catch (e) {
      notify({ type: "error", text: msgError(e, "לא הצלחנו לטעון את דוח המנות") });
    }
  },
  methods: {
    async download() {
      this.downloading = true;
      try {
        await downloadCatererFile(gm.eventId, this.report?.event.name || "");
      } catch (e) {
        notify({ type: "error", text: msgError(e, "ההורדה נכשלה") });
      } finally {
        this.downloading = false;
      }
    },
    async send() {
      this.sending = true;
      try {
        const r = await messagingApi.catererSend(gm.eventId, this.phone);
        if (gm.overview) gm.overview.settings.caterer_phone = r.phone;
        notify({ type: "success", text: "הדוח נשלח לקייטרינג, עם קישור לקובץ" });
        this.$emit("close");
      } catch (e) {
        notify({ type: "error", text: msgError(e, "השליחה לקייטרינג נכשלה") });
        if (this.phone) saveSettings({ caterer_phone: this.phone }).catch(() => undefined);
      } finally {
        this.sending = false;
      }
    },
  },
});
</script>
