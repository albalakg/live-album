<template>
  <div class="cols">
    <div>
      <div class="row between wrap" style="margin-bottom: 12px; gap: 8px">
        <div>
          <div class="h2">תגובות מהאורחים</div>
          <div class="sub">כשה-AI בטוח, הרשימה מתעדכנת לבד. לכאן מגיעות רק תשובות לא ברורות ושאלות.</div>
        </div>
      </div>
      <div class="seg" role="tablist" aria-label="סינון תגובות" style="margin-bottom: 12px">
        <button type="button" role="tab" :aria-selected="filter === 'need'" :class="{ on: filter === 'need' }" @click="$emit('filter', 'need')">מחכות לכם {{ attention.length }}</button>
        <button type="button" role="tab" :aria-selected="filter === 'auto'" :class="{ on: filter === 'auto' }" @click="$emit('filter', 'auto')">עודכנו לבד {{ autoTotal }}</button>
        <button type="button" role="tab" :aria-selected="filter === 'all'" :class="{ on: filter === 'all' }" @click="$emit('filter', 'all')">כל השיחות</button>
      </div>
      <template v-if="filter !== 'auto'">
        <MessagesAttentionCard v-for="a in attention" :key="a.message_id" :item="a" />
        <p v-if="!attention.length" class="card empty">אין תגובות שמחכות לכם 🎉</p>
      </template>
      <div v-if="filter === 'all'" class="h2" style="margin: 18px 0 8px">עודכנו לבד</div>
      <section v-if="filter !== 'need'" class="card" style="padding-top: 4px; padding-bottom: 4px">
        <MessagesAutoRow v-for="a in autoItems" :key="a.message_id" :item="a" />
        <p v-if="!autoItems.length" class="empty">עוד אין עדכונים אוטומטיים.</p>
      </section>
    </div>
    <div class="stack">
      <section class="card">
        <div class="h2">מה הבוט עשה לבד השבוע</div>
        <div class="stat-grid" style="grid-template-columns: 1fr 1fr; margin-top: 10px">
          <div class="stat"><b>{{ week.auto }}</b><span>אישורים שעודכנו ברשימה</span></div>
          <div class="stat"><b>{{ week.hands_free_pct === null ? "—" : week.hands_free_pct + "%" }}</b><span>מהתשובות בלי מגע יד</span></div>
          <div class="stat"><b>{{ week.opted_out }}</b><span>ביקשו להסיר</span></div>
          <div class="stat"><b>חינם</b><span>התשובות לבוט</span></div>
        </div>
      </section>
      <section class="card">
        <div class="row">
          <span class="spark-tile" aria-hidden="true"><MessagesIcon name="spark" /></span>
          <div class="grow"><b>כשה-AI בטוח, הרשימה מתעדכנת לבד</b><div class="sub">למשל "נגיע 3". אפשר לבטל כל עדכון מהיומן.</div></div>
          <MessagesToggleSwitch :model-value="autoOn" label="עדכון אוטומטי של הרשימה" @update:model-value="setAuto" />
        </div>
      </section>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesToggleSwitch from "./MessagesToggleSwitch.vue";
import MessagesAttentionCard from "./MessagesAttentionCard.vue";
import MessagesAutoRow from "./MessagesAutoRow.vue";
import { gm, saveSettings } from "@/helpers/messaging/store";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AttentionItem, AutoLogResponse, AutoUpdate } from "@/helpers/messaging/types";

export default defineComponent({
  name: "MessagesRepliesStage",
  components: { MessagesIcon, MessagesToggleSwitch, MessagesAttentionCard, MessagesAutoRow },
  props: { filter: { type: String as PropType<"need" | "auto" | "all">, default: "need" } },
  emits: ["filter"],
  computed: {
    attention(): AttentionItem[] {
      return gm.attention;
    },
    autoItems(): AutoUpdate[] {
      return gm.autoLog?.items || [];
    },
    autoTotal(): number {
      return gm.autoLog?.total || 0;
    },
    week(): AutoLogResponse["week"] {
      return gm.autoLog?.week || { auto: 0, bot: 0, hands_free_pct: null, opted_out: 0 };
    },
    autoOn(): boolean {
      return gm.overview?.settings.auto_apply_ai !== false;
    },
  },
  methods: {
    async setAuto(v: boolean) {
      try {
        await saveSettings({ auto_apply_ai: v });
        notify({ type: "success", text: v ? "עדכון אוטומטי הופעל" : "עדכון אוטומטי כובה. כל תשובה תגיע אליכם לאישור" });
      } catch (e) {
        notify({ type: "error", text: msgError(e, "השמירה נכשלה") });
      }
    },
  },
});
</script>
