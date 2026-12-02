<template>
  <span v-if="locked" class="tg on lock" :title="lockedTitle" role="img" :aria-label="label + ' · ' + lockedTitle"></span>
  <button v-else type="button" class="tg" :class="{ on: modelValue }" role="switch" :aria-checked="modelValue ? 'true' : 'false'" :aria-label="label" :disabled="disabled" @click.stop="$emit('update:modelValue', !modelValue)"></button>
</template>

<script lang="ts">
import { defineComponent } from "vue";

export default defineComponent({
  name: "MessagesToggleSwitch",
  props: {
    modelValue: { type: Boolean, default: false },
    label: { type: String, required: true },
    locked: { type: Boolean, default: false },
    lockedTitle: { type: String, default: "כבר נשלח" },
    disabled: { type: Boolean, default: false },
  },
  emits: ["update:modelValue"],
});
</script>
