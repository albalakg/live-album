<template>
  <div class="alog" :class="{ 'is-undone': item.undone }">
    <span class="ava" :style="{ background: color }" aria-hidden="true">{{ ini }}</span>
    <div class="grow">
      <div class="nm">{{ item.full_name }}</div>
      <div class="ds">{{ item.undone ? "העדכון בוטל, הרשימה חזרה לקודם" : "עודכן: " + change }} · {{ ago }}</div>
      <div class="alog-msg">"{{ item.body }}"</div>
    </div>
    <button class="btn btn-sm btn-ghost" type="button" :disabled="busy" @click="toggle">
      <template v-if="item.undone"><MessagesIcon name="check" /> <span class="hide-m">להחזיר</span><span class="hide-d">החזר</span></template>
      <template v-else><MessagesIcon name="undo" /> <span class="hide-m">בטל עדכון</span><span class="hide-d">בטל</span></template>
    </button>
  </div>
</template>

<script lang="ts">
import { defineComponent, PropType } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import { gm, refresh } from "@/helpers/messaging/store";
import { agoText, avatarColor, changeText, initials } from "@/helpers/messaging/journey";
import { messagingApi } from "@/helpers/messaging/api";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { AutoUpdate } from "@/helpers/messaging/types";

export default defineComponent({
  name: "MessagesAutoRow",
  components: { MessagesIcon },
  props: { item: { type: Object as PropType<AutoUpdate>, required: true } },
  data() {
    return { busy: false };
  },
  computed: {
    ini(): string {
      return initials(this.item.full_name);
    },
    color(): string {
      return avatarColor(this.item.guest_id);
    },
    ago(): string {
      return agoText(this.item.at);
    },
    change(): string {
      return changeText(this.item.before, this.item.after);
    },
  },
  methods: {
    async toggle() {
      this.busy = true;
      const undo = !this.item.undone;
      try {
        await messagingApi.toggleAutoUpdate(gm.eventId, this.item.message_id, !undo);
        await refresh(["auto", "overview", "audience"]);
        notify({ type: "success", text: undo ? "העדכון בוטל" : "העדכון הוחזר לרשימה" });
      } catch (e) {
        notify({ type: "error", text: msgError(e, "לא הצלחנו לשנות את העדכון") });
      } finally {
        this.busy = false;
      }
    },
  },
});
</script>
