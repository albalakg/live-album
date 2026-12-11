<template>
  <form class="ea-composer" @submit.prevent="submit">
    <label class="ea-sr" for="ea-input">שאלה לעוזר האירוע</label>
    <textarea
      id="ea-input"
      ref="input"
      v-model="text"
      rows="1"
      :maxlength="1000"
      :disabled="disabled"
      placeholder="שאלו אותי על האורחים, התקציב, הספקים…"
      @keydown.enter.exact.prevent="submit"
      @input="grow"
    ></textarea>
    <button class="ea-send" type="submit" :disabled="disabled || sending || !text.trim()" aria-label="שליחה">
      <EventAssistantIcon name="send" :size="18" />
    </button>
  </form>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import EventAssistantIcon from "./EventAssistantIcon.vue";

export default defineComponent({
  name: "EventAssistantComposer",
  components: { EventAssistantIcon },
  props: {
    sending: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
  },
  emits: ["send"],
  data() {
    return { text: "" };
  },
  methods: {
    submit() {
      const t = this.text.trim();
      if (!t || this.sending || this.disabled) return;
      this.$emit("send", t);
      this.text = "";
      this.$nextTick(this.grow);
    },
    grow() {
      const el = this.$refs.input as HTMLTextAreaElement | undefined;
      if (!el) return;
      el.style.height = "auto";
      el.style.height = Math.min(el.scrollHeight, 110) + "px";
    },
    /** Put a question back after a failed send (limit / network) so the host doesn't retype it. */
    restore(t: string) {
      if (this.text.trim()) return;
      this.text = t;
      this.$nextTick(this.grow);
    },
    focus() {
      (this.$refs.input as HTMLTextAreaElement | undefined)?.focus();
    },
  },
});
</script>
