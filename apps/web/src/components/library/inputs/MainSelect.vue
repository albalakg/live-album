<template>
  <div class="main-select">
    <p v-if="title" class="title--small">{{ title }}</p>
    <DsSelect
      :model-value="modelValue"
      :options="normalized"
      :placeholder="placeholder"
      :disabled="disabled"
      @update:model-value="$emit('update:modelValue', $event)"
    />
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

export default defineComponent({
  name: "CustomSelect",
  components: { DsSelect },
  props: {
    options: {
      type: Array as () => { label: string; value: string | number }[],
      required: true,
    },
    modelValue: [String, Number],
    placeholder: {
      type: String,
      default: "בחר פעולה",
    },
    title: {
      type: String,
      default: "",
    },
    disabled: {
      type: Boolean,
      default: false,
    },
  },
  emits: ["update:modelValue"],
  computed: {
    normalized(): { label: string; value: string | number }[] {
      return this.options;
    },
  },
  methods: {
    setValue(value: string | number) {
      this.$emit("update:modelValue", value);
    },
  },
});
</script>
