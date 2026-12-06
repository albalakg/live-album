<template>
  <MessagesSheetFrame title="לשלוח תזכורת עכשיו?" size="narrow" @close="$emit('close')">
    <div class="stat-grid" style="grid-template-columns: 1fr 1fr">
      <div class="stat"><b>{{ targets.length }}</b><span>אורחים יקבלו</span></div>
      <div class="stat"><b>1</b><span>הודעה מתוך {{ limit }} לכל אחד</span></div>
    </div>
    <div class="ch-split" style="margin-top: 10px">
      <span><MessagesIcon name="wa" /> {{ split.wa }} בוואטסאפ</span>
      <span v-if="smsEnabled && split.sms"><MessagesIcon name="sms" /> {{ split.sms }} מסרונים</span>
    </div>
    <div v-if="nudgeDate" class="card" style="margin-top: 12px; box-shadow: none">
      <div class="row">
        <MessagesIcon name="spark" />
        <div class="grow"><b>התזכורת של {{ nudgeDate }} תתבטל</b><div class="sub">כדי שאף אחד לא יקבל אותה פעמיים</div></div>
      </div>
    </div>
    <div v-if="missing > 0" class="card warn-card" style="margin-top: 12px; box-shadow: none">
      <b>{{ missingTitle }} במכסה</b>
      <p class="sub">מי שיקבל תזכורת לא יקבל אחר כך את {{ lastName ? "הודעת \"" + lastName + "\"" : "ההודעה האחרונה" }}, אלא אם תוסיפו הודעות.</p>
      <button class="btn btn-pri btn-sm" type="button" style="margin-top: 8px" @click="$emit('topup')">הוספת {{ topupCount }} הודעות לכל אורח · מחיר לדוגמה</button>
    </div>
    <div style="margin-top: 14px">
      <MessagesPhonePreview :header="content.header" :body="content.body" :footer="content.footer" :buttons="content.buttons" :vars="vars" :sender="sender" />
    </div>
    <template #foot>
      <button class="btn btn-wa" type="button" style="flex: 1" :disabled="sending || !targets.length" @click="send"><MessagesIcon name="send" /> שליחה ל-{{ targets.length }}</button>
      <button class="btn btn-ghost" type="button" @click="$emit('close')">ביטול</button>
    </template>
  </MessagesSheetFrame>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesSheetFrame from "./MessagesSheetFrame.vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesPhonePreview from "./MessagesPhonePreview.vue";
import { gm, guestChannel, journeyItems, pendingGuests, perGuestLimit, quotaItems, quotaMissing, refresh, sampleVars } from "@/helpers/messaging/store";
import { ddmm, JourneyItem, missingTitleFor } from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { CONFLICT_LABEL, errData, msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AudienceGuest } from "@/helpers/messaging/types";
import { smsChannelEnabled } from "@/helpers/messaging/channels";

export default defineComponent({
  name: "MessagesResendSheet",
  components: { MessagesSheetFrame, MessagesIcon, MessagesPhonePreview },
  props: {
    /** limit to some pending guests (e.g. "לא נמסר" filter); empty = everyone who has not answered */
    guestIds: { type: Array as PropType<number[]>, default: () => [] },
  },
  emits: ["close", "topup"],
  data() {
    return { sending: false };
  },
  computed: {
    targets(): AudienceGuest[] {
      const all = pendingGuests();
      return this.guestIds.length ? all.filter((g) => this.guestIds.includes(g.id)) : all;
    },
    smsEnabled(): boolean {
      return smsChannelEnabled();
    },
    split(): { wa: number; sms: number } {
      const sms = this.targets.filter((g) => guestChannel(g) === "sms").length;
      return { wa: this.targets.length - sms, sms };
    },
    limit(): number {
      return perGuestLimit();
    },
    nudge(): JourneyItem | null {
      return journeyItems().find((i) => i.def.key === "rsvp_nudge") || null;
    },
    nudgeDate(): string {
      const n = this.nudge;
      return n && n.state === "on" && n.at && n.at.getTime() > Date.now() ? ddmm(n.at) : "";
    },
    missing(): number {
      return quotaMissing();
    },
    missingTitle(): string {
      return missingTitleFor(this.missing);
    },
    lastName(): string {
      const on = quotaItems().filter((i) => i.on);
      return on.length ? on[on.length - 1].name : "";
    },
    topupCount(): number {
      return gm.overview?.quota.pricing.topup.per_guest || 2;
    },
    content(): { header: string; body: string; footer: string; buttons: string[]; raw: { type: "quick_reply" | "url"; text: string }[] } {
      const src = this.nudge?.send || gm.templates.find((t) => t.key === "rsvp_nudge") || null;
      return {
        header: src?.header || "",
        body: src?.body || "",
        footer: src?.footer || "",
        buttons: (src?.buttons || []).map((b) => b.text),
        raw: src?.buttons || [],
      };
    },
    vars(): Record<string, string> {
      return sampleVars((this.targets[0]?.full_name || "").split(" ")[0] || undefined);
    },
    sender(): string {
      return `${sampleVars().couple_names || gm.overview?.event.name || ""} · SnapShare`;
    },
  },
  methods: {
    async create(override: boolean) {
      const src = this.nudge?.send || gm.templates.find((t) => t.key === "rsvp_nudge") || null;
      await messagingApi.create(gm.eventId, {
        template_key: "rsvp_nudge",
        title: "תזכורת למי שלא ענה",
        header: src?.header || null,
        body: src?.body || "",
        footer: src?.footer || null,
        buttons: src?.buttons || [],
        segment: this.guestIds.length ? { guest_ids: this.targets.map((g) => g.id) } : { statuses: [0, 3] },
        send_now: true,
        ...(override ? { override_quiet: true } : {}),
      });
    },
    async send() {
      this.sending = true;
      try {
        try {
          await this.create(false);
        } catch (e) {
          const d = errData<{ conflicts?: string[] }>(e);
          if (!d?.conflicts?.length) throw e;
          const what = d.conflicts.map((c) => CONFLICT_LABEL[c] || c).join(", ");
          if (!window.confirm(`עכשיו ${what}. לשלוח בכל זאת?`)) return;
          await this.create(true);
        }
        // the automatic reminder would reach the same people again
        if (this.nudgeDate && this.nudge && !this.guestIds.length) await messagingApi.saveAutomation(gm.eventId, this.nudge.automation.id, { enabled: false });
        await refresh(["automations", "queue", "overview", "audience"]);
        notify({ type: "success", text: `התזכורת יוצאת ל-${this.targets.length} אורחים` });
        this.$emit("close");
      } catch (e) {
        notify({ type: "error", text: msgError(e, "השליחה נכשלה") });
      } finally {
        this.sending = false;
      }
    },
  },
});
</script>
