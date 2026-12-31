<template>
  <div class="ds-combobox">
    <input
      :id="id"
      ref="inputRef"
      class="ds-combobox__input"
      :class="inputClass || attrs.class"
      :value="modelValue ?? ''"
      :placeholder="placeholder"
      :disabled="disabled"
      :required="required"
      :maxlength="maxlength"
      :name="name"
      role="combobox"
      aria-autocomplete="list"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="listId"
      :aria-activedescendant="open && activeIndex >= 0 ? optionId(activeIndex) : undefined"
      :aria-invalid="invalid ? 'true' : undefined"
      autocomplete="off"
      @focus="openList"
      @input="onInput"
      @keydown="onKey"
      @blur="onBlur"
    />
    <Teleport to="body">
      <ul
        v-if="open && filtered.length"
        :id="listId"
        ref="listRef"
        class="ds-select__menu ds-combobox__menu"
        role="listbox"
        :style="menuStyle"
      >
        <li
          v-for="(opt, index) in filtered"
          :id="optionId(index)"
          :key="opt"
          class="ds-select__option"
          :class="{ 'is-active': index === activeIndex, 'is-selected': opt === modelValue }"
          role="option"
          :aria-selected="opt === modelValue ? 'true' : 'false'"
          @mousedown.prevent="pick(opt)"
        >
          {{ opt }}
        </li>
      </ul>
    </Teleport>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, nextTick, onBeforeUnmount, onMounted, PropType, ref, useAttrs } from "vue";

let uid = 0;

export default defineComponent({
  name: "DsCombobox",
  inheritAttrs: false,
  props: {
    modelValue: { type: String, default: "" },
    suggestions: { type: Array as PropType<string[]>, default: () => [] },
    placeholder: { type: String, default: "" },
    disabled: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    id: { type: String, default: undefined },
    name: { type: String, default: undefined },
    maxlength: { type: [Number, String], default: undefined },
    inputClass: { type: [String, Array, Object], default: undefined },
  },
  emits: ["update:modelValue"],
  setup(props, { emit }) {
    const attrs = useAttrs();
    const inputRef = ref<HTMLInputElement | null>(null);
    const listRef = ref<HTMLElement | null>(null);
    const open = ref(false);
    const activeIndex = ref(-1);
    const menuStyle = ref<Record<string, string>>({});
    const listId = `ds-combobox-list-${++uid}`;

    const filtered = computed(() => {
      const q = String(props.modelValue || "").trim().toLowerCase();
      const list = props.suggestions || [];
      if (!q) return list.slice(0, 80);
      return list.filter((s) => s.toLowerCase().includes(q)).slice(0, 80);
    });

    function optionId(i: number) {
      return `${listId}-opt-${i}`;
    }

    function placeMenu() {
      const input = inputRef.value;
      if (!input) return;
      const rect = input.getBoundingClientRect();
      const gap = 6;
      const spaceBelow = window.innerHeight - rect.bottom - gap;
      const spaceAbove = rect.top - gap;
      const openUp = spaceBelow < 160 && spaceAbove > spaceBelow;
      menuStyle.value = {
        position: "fixed",
        left: `${Math.max(8, rect.left)}px`,
        width: `${rect.width}px`,
        maxHeight: `${Math.min(280, Math.max(120, openUp ? spaceAbove : spaceBelow))}px`,
        zIndex: "5201",
        direction: getComputedStyle(input).direction || "rtl",
        ...(openUp
          ? { bottom: `${window.innerHeight - rect.top + gap}px` }
          : { top: `${rect.bottom + gap}px` }),
      };
    }

    function openList() {
      if (props.disabled) return;
      open.value = true;
      activeIndex.value = -1;
      nextTick(placeMenu);
    }

    function closeList() {
      open.value = false;
    }

    function pick(value: string) {
      emit("update:modelValue", value);
      closeList();
    }

    function onInput(e: Event) {
      emit("update:modelValue", (e.target as HTMLInputElement).value);
      open.value = true;
      activeIndex.value = -1;
      nextTick(placeMenu);
    }

    function onKey(e: KeyboardEvent) {
      if (e.key === "ArrowDown") {
        e.preventDefault();
        if (!open.value) openList();
        activeIndex.value = Math.min(filtered.value.length - 1, activeIndex.value + 1);
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        activeIndex.value = Math.max(0, activeIndex.value - 1);
      } else if (e.key === "Home" && open.value) {
        e.preventDefault();
        activeIndex.value = 0;
      } else if (e.key === "End" && open.value) {
        e.preventDefault();
        activeIndex.value = filtered.value.length - 1;
      } else if (e.key === "Enter" && open.value && activeIndex.value >= 0) {
        e.preventDefault();
        pick(filtered.value[activeIndex.value]);
      } else if (e.key === "Escape" && open.value) {
        e.preventDefault();
        e.stopPropagation();
        closeList();
      }
    }

    function onBlur() {
      window.setTimeout(() => closeList(), 120);
    }

    function onWin() {
      if (open.value) placeMenu();
    }

    onMounted(() => {
      window.addEventListener("resize", onWin);
      window.addEventListener("scroll", onWin, true);
    });
    onBeforeUnmount(() => {
      window.removeEventListener("resize", onWin);
      window.removeEventListener("scroll", onWin, true);
    });

    return {
      attrs,
      inputRef,
      listRef,
      open,
      activeIndex,
      menuStyle,
      listId,
      filtered,
      optionId,
      openList,
      pick,
      onInput,
      onKey,
      onBlur,
    };
  },
});
</script>

<style>
.ds-combobox {
  position: relative;
  width: 100%;
}
.ds-combobox__input {
  width: 100%;
  box-sizing: border-box;
}
.ds-combobox__menu {
  overflow: auto;
}
</style>
