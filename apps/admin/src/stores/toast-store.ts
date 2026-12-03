import { ref } from "vue";
import { defineStore } from "pinia";

export const useToastStore = defineStore("toast-store", () => {
  const message = ref("");
  const tone = ref<"info" | "error">("info");
  let timer: ReturnType<typeof setTimeout> | undefined;

  function show(text: string, kind: "info" | "error" = "info") {
    message.value = text;
    tone.value = kind;
    if (timer) clearTimeout(timer);
    timer = setTimeout(() => {
      message.value = "";
    }, kind === "error" ? 6000 : 3200);
  }

  function clear() {
    message.value = "";
    if (timer) clearTimeout(timer);
  }

  return { message, tone, show, clear };
});
