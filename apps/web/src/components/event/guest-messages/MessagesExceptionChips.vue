<template>
  <div class="ex-row">
    <span v-for="e in list" :key="e.id" class="ex-chip">
      <button type="button" class="ex-open" @click="$emit('open')">{{ e.name }} · {{ e.label }}</button>
      <button type="button" class="ex-x" :aria-label="'הסרת החריג של ' + e.name" @click="remove(e.id)">×</button>
    </span>
    <button type="button" class="ex-chip add" @click="$emit('open')"><MessagesIcon name="plus" /> הוספת חריג</button>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import MessagesIcon from "./MessagesIcon.vue";
import { gm, saveSettings } from "@/helpers/messaging/store";
import { overrideLabel } from "@/helpers/messaging/journey";
import { msgError } from "@/helpers/messaging/labels";
import { notify } from "@/helpers/notify";
import { GuestOverride } from "@/helpers/messaging/types";

export default defineComponent({
  name: "MessagesExceptionChips",
  components: { MessagesIcon },
  emits: ["open"],
  computed: {
    list(): { id: string; name: string; label: string }[] {
      const ov = gm.overview?.settings.guest_overrides || {};
      const names = new Map((gm.audience?.guests || []).map((g) => [String(g.id), g.full_name]));
      return Object.entries(ov)
        .filter(([, o]) => o && (o.channel || o.rules))
        .map(([id, o]) => ({ id, name: names.get(id) || "אורח", label: overrideLabel(o) }));
    },
  },
  methods: {
    async remove(id: string) {
      const next: Record<string, GuestOverride> = { ...(gm.overview?.settings.guest_overrides || {}) };
      delete next[id];
      try {
        await saveSettings({ guest_overrides: next });
        notify({ type: "success", text: "החריג הוסר" });
      } catch (e) {
        notify({ type: "error", text: msgError(e, "לא הצלחנו להסיר את החריג") });
      }
    },
  },
});
</script>
