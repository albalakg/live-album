<template>
  <bdi class="num" dir="rtl"
    ><bdi dir="ltr">{{ sign }}{{ formatted }}</bdi
    >&nbsp;₪</bdi
  >
</template>

<script lang="ts">
import { computed, defineComponent } from "vue";
import { num } from "./money";

export default defineComponent({
  name: "IlsText",
  props: {
    value: { type: Number, required: true },
    signed: { type: Boolean, default: false },
  },
  setup(props) {
    const abs = computed(() => Math.abs(Math.round(props.value || 0)));
    const formatted = computed(() => num(abs.value));
    const sign = computed(() => {
      const v = Math.round(props.value || 0);
      if (props.signed) return v < 0 ? "−" : "+";
      return v < 0 ? "−" : "";
    });
    return { formatted, sign };
  },
});
</script>
