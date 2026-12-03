<template>
  <div class="cols">
    <div>
      <div class="row between" style="margin-bottom: 12px">
        <div>
          <div class="h2">מסע ההודעות שלכם</div>
          <div class="sub">ההודעות המומלצות כבר פעילות. לחיצה על הודעה פותחת עריכה.</div>
        </div>
      </div>
      <div class="hide-d" style="margin-bottom: 14px">
        <MessagesQuotaCard :items="qItems" :per-guest="perGuest" :package-label="packageLabel" :topup-count="topupCount" @topup="$emit('topup')" />
      </div>
      <div class="tl">
        <template v-for="(it, idx) in items" :key="it.automation.id">
          <div v-if="idx === 0 || items[idx - 1].def.phase !== it.def.phase" class="tl-phase">{{ it.def.phase }}</div>
          <article
            class="tl-item"
            :class="[it.state, { next: it.next && it.state === 'on' }]"
            role="button"
            tabindex="0"
            :aria-label="'עריכת ' + it.def.name"
            @click="$emit('edit', it.def.key)"
            @keydown.enter.self="$emit('edit', it.def.key)"
          >
            <div class="tl-top">
              <div class="tl-ico" aria-hidden="true">{{ it.def.ico }}</div>
              <div class="grow">
                <div class="tl-name">{{ it.def.name }}</div>
                <div class="tl-when"><b>{{ when(it).rel }}</b><template v-if="when(it).rest"> · {{ when(it).rest }}</template></div>
              </div>
              <MessagesToggleSwitch :model-value="it.state !== 'off'" :locked="it.state === 'sent'" :label="'הפעלה או כיבוי של ' + it.def.name" :disabled="busy === it.automation.id" @update:model-value="toggle(it, $event)" />
            </div>
            <div class="tl-meta">
              <template v-if="it.state === 'sent'">
                <span class="chip c-dark"><MessagesIcon name="check" /> נשלח ל-{{ it.send ? it.send.counts.sent : 0 }}</span>
                <span v-if="it.def.rsvp || it.def.key === 'rsvp_nudge'" class="chip c-ok">{{ it.send ? it.send.counts.replied : 0 }} ענו</span>
              </template>
              <template v-else-if="it.state === 'on'">
                <span v-if="it.send && it.send.status === 'review'" class="chip c-warn"><MessagesIcon name="clock" /> הנוסח בבדיקה</span>
                <span v-else-if="it.send && it.send.status === 'paused'" class="chip c-warn"><MessagesIcon name="pause" /> מושהה</span>
                <span v-else-if="it.next" class="chip c-grad"><MessagesIcon name="clock" /> הבא בתור</span>
                <span v-else-if="it.at && it.at.getTime() < now" class="chip">המועד עבר</span>
                <span v-else class="chip c-ok"><MessagesIcon name="clock" /> מתוזמן</span>
              </template>
              <span v-else class="chip">כבוי</span>
              <span v-if="it.def.recommended && it.state === 'on'" class="chip c-ok">מומלץ</span>
              <span class="chip"><MessagesIcon name="users" /> {{ audLabel(it) }} · {{ it.audience === "pending" ? "כרגע " : "" }}{{ it.reach }}</span>
              <span v-if="it.def.rsvp" class="chip c-info"><MessagesIcon name="spark" /> שאלון חכם · {{ questionCount }} שאלות</span>
            </div>
            <div v-if="it.def.hint && it.state !== 'off'" class="note" style="margin-top: 8px"><MessagesIcon name="spark" /> {{ it.def.hint }}</div>
            <div v-if="it.state === 'off' && whyFor(it)" class="note" style="margin-top: 8px"><MessagesIcon name="spark" /> {{ whyFor(it) }}</div>
          </article>
        </template>
      </div>
      <button class="tl-add" type="button" @click="$emit('library')"><MessagesIcon name="plus" /> הוספת הודעה (מתנה, עדכון דחוף, הודעה חופשית)</button>
    </div>
    <div class="stack">
      <div class="hide-m">
        <MessagesQuotaCard :items="qItems" :per-guest="perGuest" :package-label="packageLabel" :topup-count="topupCount" @topup="$emit('topup')" />
      </div>
      <MessagesChannelCard @exceptions="$emit('exceptions')" />
      <section class="card">
        <div class="row">
          <span class="tl-ico" style="width: 36px; height: 36px; font-size: 17px" aria-hidden="true">⚡</span>
          <div class="grow"><b>שינוי ברגע האחרון?</b><div class="sub">שעה או מקום השתנו: הודעת עדכון לכל המגיעים</div></div>
        </div>
        <button class="btn btn-ghost btn-block" type="button" style="margin-top: 12px" @click="$emit('compose', 'schedule_change')">שליחת עדכון דחוף</button>
      </section>
    </div>
  </div>
  <div v-if="nextItem" class="bbar">
    <div class="grow"><small>ההודעה הבאה</small><b>{{ nextItem.def.name }} · {{ shortWhen(nextItem) }}</b></div>
    <button class="btn btn-pri" type="button" @click="$emit('edit', nextItem.def.key)"><MessagesIcon name="edit" /> עריכה</button>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import MessagesToggleSwitch from "./MessagesToggleSwitch.vue";
import MessagesQuotaCard from "./MessagesQuotaCard.vue";
import MessagesChannelCard from "./MessagesChannelCard.vue";
import { eventIso, gm, journeyItems, perGuestLimit, quotaItems, refresh } from "@/helpers/messaging/store";
import { AUDIENCE_LABEL, AudienceKey, daysUntil, JourneyItem, whenParts, weekday, ddmm, hhmm } from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";

export default defineComponent({
  name: "MessagesPlanStage",
  components: { MessagesIcon, MessagesToggleSwitch, MessagesQuotaCard, MessagesChannelCard },
  emits: ["edit", "topup", "exceptions", "library", "compose"],
  data() {
    return { busy: 0, now: Date.now() };
  },
  computed: {
    items(): JourneyItem[] {
      return journeyItems();
    },
    qItems(): { audience: AudienceKey; on: boolean; name: string }[] {
      return quotaItems(this.items);
    },
    perGuest(): number {
      return perGuestLimit();
    },
    packageLabel(): string {
      return gm.overview?.quota.package.label || "";
    },
    topupCount(): number {
      return gm.overview?.quota.pricing.topup.per_guest || 2;
    },
    nextItem(): JourneyItem | null {
      return this.items.find((i) => i.next) || null;
    },
    questionCount(): number {
      const c = gm.overview?.settings.rsvp_config;
      if (!c) return 0;
      return [c.ask_party_size, c.ask_kids, c.ask_diet, c.ask_meal, c.ask_allergies, c.ask_shuttle].filter(Boolean).length;
    },
  },
  methods: {
    when(it: JourneyItem) {
      return whenParts(it.at, it.automation.offset_days);
    },
    shortWhen(it: JourneyItem): string {
      if (!it.at) return "";
      return `${weekday(it.at).replace("יום ", "")} ${ddmm(it.at)} ב-${hhmm(it.at)}`;
    },
    audLabel(it: JourneyItem): string {
      return AUDIENCE_LABEL[it.audience];
    },
    whyFor(it: JourneyItem): string {
      if (it.def.key === "save_the_date") {
        const d = daysUntil(eventIso());
        if (d !== null && d >= 0 && d < 60) {
          const span = d < 14 ? `${d} ימים` : d < 56 ? `${Math.round(d / 7)} שבועות` : "פחות מחודשיים";
          return `האירוע בעוד ${span}, פחות רלוונטי עכשיו`;
        }
      }
      return it.def.why || "";
    },
    async toggle(it: JourneyItem, on: boolean) {
      this.busy = it.automation.id;
      try {
        await messagingApi.saveAutomation(gm.eventId, it.automation.id, { enabled: on });
        await refresh(["automations", "queue", "overview"]);
        notify({ type: "success", text: on ? `"${it.def.name}" הופעלה` : `"${it.def.name}" כובתה` });
      } catch (e) {
        notify({ type: "error", text: msgError(e, "לא הצלחנו לעדכן את ההודעה") });
      } finally {
        this.busy = 0;
      }
    },
  },
});
</script>
