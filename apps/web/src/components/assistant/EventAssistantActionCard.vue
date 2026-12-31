<template>
  <article class="ea-act" :class="'is-' + action.state" :aria-label="action.title">
    <div class="ea-act-head">
      <EventAssistantIcon :name="action.icon" :size="16" />
      <span>{{ headLabel }}</span>
      <span class="ea-act-st">{{ stateLabel }}</span>
    </div>
    <div class="ea-act-body">
      <p class="ea-act-title">{{ action.title }}</p>

      <div v-if="action.fields.length" class="ea-fields">
        <template v-for="f in action.fields" :key="f.key">
          <div v-if="f.input === 'textarea'" class="ea-fld ea-fld-col">
            <label :for="fid(f.key)">{{ f.label }}</label>
            <textarea v-if="isEditable(f.key)" :id="fid(f.key)" v-model="edits[f.key]" class="ea-draft" rows="5" maxlength="1000"></textarea>
            <p v-else :id="fid(f.key)" class="ea-draft ea-draft-ro">{{ friendly(String(f.value || "")) }}</p>
            <div v-if="action.kind === 'draft_guest_message'" class="ea-vars" aria-label="משתנים בהודעה">
              <span class="ea-var">{שם}</span><span class="ea-var">{קישור אישי}</span>
              <small>מתמלאים לכל אורח בנפרד</small>
            </div>
          </div>
          <div v-else-if="f.input !== 'readonly' || f.value" class="ea-fld">
            <label :for="fid(f.key)">{{ f.label }}</label>
            <template v-if="isEditable(f.key)">
              <div v-if="f.key === 'party_size'" class="ea-stepper">
                <button type="button" aria-label="פחות" :disabled="Number(edits[f.key]) <= 1" @click="step(f.key, -1)">−</button>
                <output :id="fid(f.key)" aria-live="polite">{{ edits[f.key] }}</output>
                <button type="button" aria-label="יותר" :disabled="Number(edits[f.key]) >= 30" @click="step(f.key, 1)">+</button>
              </div>
              <DsSelect v-else-if="f.input === 'select'" :id="fid(f.key)" v-model="edits[f.key]" class="ea-input">
                <option v-if="f.key === 'side'" :value="''">לא צוין</option>
                <option v-for="o in f.options || []" :key="o.value" :value="o.value">{{ o.label }}</option>
              </DsSelect>
              <input v-else-if="f.input === 'number'" :id="fid(f.key)" v-model.number="edits[f.key]" class="ea-input ea-num" type="number" min="0" inputmode="numeric" />
              <input v-else-if="f.input === 'date'" :id="fid(f.key)" v-model="edits[f.key]" class="ea-input" type="date" />
              <input v-else :id="fid(f.key)" v-model="edits[f.key]" class="ea-input" type="text" maxlength="120" />
            </template>
            <b v-else :id="fid(f.key)">{{ shown(f) }}</b>
          </div>
        </template>
      </div>

      <p v-if="action.note && action.state === 'pending'" class="ea-note"><EventAssistantIcon name="shield" :size="15" /> <span>{{ action.note }}</span></p>
      <p v-if="error" class="ea-act-err" role="alert">{{ error }}</p>

      <div v-if="action.state === 'pending'" class="ea-act-btns">
        <button class="ea-btn ea-primary" type="button" :disabled="!!busy" @click="confirm">
          <EventAssistantIcon name="check" :size="15" /> {{ busy === "confirm" ? "רגע…" : action.confirm_label }}
        </button>
        <button class="ea-btn ea-ghost" type="button" :disabled="!!busy" @click="reject">לא עכשיו</button>
      </div>
      <div v-else-if="action.state === 'done'" class="ea-act-done" role="status">
        <EventAssistantIcon name="check" :size="16" /> <span>{{ action.done_text }}</span>
        <router-link v-if="link" class="ea-link" :to="link.to" @click="$emit('navigate')">{{ link.label }}</router-link>
        <button v-if="action.kind === 'draft_guest_message' && action.result && action.result.handoff" class="ea-link" type="button" @click="handoff(action.result)">פתיחה שוב</button>
      </div>
      <div v-else class="ea-act-rej" role="status">בוטל. אפשר לבקש שוב בכל רגע.</div>
    </div>
  </article>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import EventAssistantIcon from "./EventAssistantIcon.vue";
import type { ActionBlock, ActionField, ActionResult } from "@/helpers/assistant/types";
import { assistantApi, assistantError } from "@/helpers/assistant/api";
import { applyActionResult } from "@/helpers/assistant/effects";
import { ASSISTANT_COMPOSE_ROUTE, setAssistantDraft } from "@/helpers/assistant/handoff";
import { fromFriendly, toFriendly } from "@/helpers/messaging/journey";
import { isSeatingEnabled, isWhatsAppMessagingEnabled } from "@/helpers/features";
import { notify } from "@/helpers/notify";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

const HEADS: Record<string, string> = {
  add_guest: "אורחים",
  add_task: "משימות",
  add_budget_item: "תקציב",
  draft_guest_message: "הודעה לאורחים",
  save_vendor: "ספקים",
  open_seating_autotables: "הושבה",
};
const LINKS: Record<string, { to: string; label: string }> = {
  add_guest: { to: "/event/guests", label: "לרשימת האורחים" },
  add_task: { to: "/event/tasks", label: "למשימות" },
  add_budget_item: { to: "/event/budget", label: "לתקציב" },
  save_vendor: { to: "/event/vendors", label: "לספקים שלי" },
};

/** A change the assistant proposes. Nothing happens until the host taps the confirm button (server re-checks everything). */
export default defineComponent({
  name: "EventAssistantActionCard",
  components: { DsSelect, EventAssistantIcon },
  props: {
    action: { type: Object as PropType<ActionBlock>, required: true },
    eventId: { type: Number, required: true },
  },
  emits: ["navigate"],
  data() {
    const edits: Record<string, string | number> = {};
    this.action.fields.forEach((f) => {
      if (!this.action.editable.includes(f.key)) return;
      const v = f.value ?? "";
      edits[f.key] = f.key === "text" ? toFriendly(String(v)) : (v as string | number);
    });
    return { edits, busy: "" as "" | "confirm" | "reject", error: "" };
  },
  computed: {
    headLabel(): string {
      return HEADS[this.action.kind] || "פעולה";
    },
    stateLabel(): string {
      return { pending: "ממתין לאישור שלכם", done: "בוצע", rejected: "בוטל", failed: "נכשל" }[this.action.state] || "";
    },
    link(): { to: string; label: string } | null {
      return LINKS[this.action.kind] || null;
    },
  },
  methods: {
    fid(key: string): string {
      return `ea-${this.action.action_id}-${key}`;
    },
    isEditable(key: string): boolean {
      return this.action.state === "pending" && this.action.editable.includes(key);
    },
    friendly(t: string): string {
      return toFriendly(t);
    },
    shown(f: ActionField): string {
      if (f.options) return f.options.find((o) => o.value === f.value)?.label || f.display || "לא צוין";
      if (f.input === "date" && f.value) return new Date(String(f.value)).toLocaleDateString("he-IL");
      if (f.value === null || f.value === "") return "לא צוין";
      return typeof f.value === "number" ? f.value.toLocaleString("he-IL") : String(f.value);
    },
    step(key: string, d: number) {
      this.edits[key] = Math.max(1, Math.min(30, Number(this.edits[key] || 1) + d));
    },
    payload(): Record<string, unknown> {
      const out: Record<string, unknown> = {};
      Object.keys(this.edits).forEach((k) => {
        const v = this.edits[k];
        out[k] = k === "text" ? fromFriendly(String(v)) : v;
      });
      return out;
    },
    async confirm() {
      if (this.busy) return;
      this.busy = "confirm";
      this.error = "";
      try {
        const res = await assistantApi.confirm(this.eventId, this.action.action_id, this.payload());
        this.$store.commit("assistant/UPDATE_ACTION", res.action);
        applyActionResult(this.eventId, res.result);
        if (res.result.handoff) this.handoff(res.result);
        else if (res.result.navigate) this.go(res.result.navigate);
        else if (!res.already) notify({ type: "success", text: res.action.done_text });
      } catch (err) {
        this.error = assistantError(err, "לא הצלחנו לבצע. נסו שוב").message;
      } finally {
        this.busy = "";
      }
    },
    async reject() {
      if (this.busy) return;
      this.busy = "reject";
      try {
        const res = await assistantApi.reject(this.eventId, this.action.action_id);
        this.$store.commit("assistant/UPDATE_ACTION", res.action);
      } catch (err) {
        this.error = assistantError(err).message;
      } finally {
        this.busy = "";
      }
    },
    /** The draft goes to the existing messaging composer. Nothing is sent from the assistant. */
    handoff(result: ActionResult) {
      const h = result.handoff;
      if (!h) return;
      if (isWhatsAppMessagingEnabled()) {
        setAssistantDraft(this.eventId, h.text, h.audience);
        this.$emit("navigate");
        this.$router.push(ASSISTANT_COMPOSE_ROUTE);
        return;
      }
      const text = toFriendly(h.text);
      navigator.clipboard?.writeText(text).then(
        () => notify({ type: "success", text: "הנוסח הועתק. אפשר להדביק אותו בוואטסאפ" }),
        () => notify({ type: "info", text: "מסך ההודעות לא זמין כאן. העתיקו את הנוסח מהכרטיס" })
      );
    },
    go(path: string) {
      if (path.startsWith("/event/seating") && !isSeatingEnabled()) {
        notify({ type: "info", text: "ההושבה לא זמינה כאן עדיין" });
        return;
      }
      this.$emit("navigate");
      this.$router.push(path);
    },
  },
});
</script>
