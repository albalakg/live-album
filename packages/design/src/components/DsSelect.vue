<template>
  <div
    ref="rootRef"
    class="ds-select"
    :class="{
      'is-open': open,
      'is-disabled': disabled,
      'is-invalid': invalid,
      'is-placeholder': showingPlaceholder,
      'ds-select--sm': size === 'sm',
    }"
  >
    <button
      :id="id"
      ref="triggerRef"
      type="button"
      class="ds-select__trigger"
      :disabled="disabled"
      :aria-label="ariaLabel || undefined"
      :aria-invalid="invalid ? 'true' : undefined"
      :aria-required="required ? 'true' : undefined"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="listId"
      :aria-activedescendant="open && activeIndex >= 0 ? optionId(activeIndex) : undefined"
      aria-haspopup="listbox"
      role="combobox"
      @click="toggle"
      @keydown="onTriggerKey"
      @blur="onBlur"
    >
      <span class="ds-select__value">{{ displayLabel }}</span>
      <span class="ds-select__chevron" aria-hidden="true">
        <svg viewBox="0 0 12 12" width="12" height="12">
          <path d="M2.5 4.5 6 8l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </span>
    </button>
    <input
      v-if="name || required"
      class="ds-select__native"
      tabindex="-1"
      aria-hidden="true"
      :name="name || undefined"
      :required="required"
      :disabled="disabled"
      :value="currentValue == null ? '' : String(currentValue)"
      @focus="triggerRef?.focus({ preventScroll: true })"
    />
    <Teleport to="body">
      <div
        v-if="open"
        class="ds-select__layer"
        :style="{ zIndex: 5200 }"
        @mousedown.prevent
      >
        <ul
          :id="listId"
          ref="listRef"
          class="ds-select__menu"
          role="listbox"
          :aria-label="ariaLabel || 'אפשרויות'"
          :style="menuStyle"
          tabindex="-1"
          @keydown="onListKey"
        >
          <template v-for="item in flatItems" :key="item.key">
            <li v-if="item.kind === 'group'" class="ds-select__group" role="presentation">{{ item.label }}</li>
            <li
              v-else
              :id="optionId(item.optionIndex)"
              class="ds-select__option"
              :class="{
                'is-active': item.optionIndex === activeIndex,
                'is-selected': valuesMatch(item.option.value, currentValue),
                'is-disabled': item.option.disabled,
              }"
              role="option"
              :aria-selected="valuesMatch(item.option.value, currentValue) ? 'true' : 'false'"
              :aria-disabled="item.option.disabled ? 'true' : undefined"
              @mouseenter="activeIndex = item.optionIndex"
              @click="choose(item.option)"
            >
              {{ item.option.label }}
            </li>
          </template>
          <li v-if="!optionsResolved.length" class="ds-select__empty" role="presentation">אין אפשרויות</li>
        </ul>
      </div>
    </Teleport>
    <!-- Keep slot content mounted so option VNodes stay reactive. -->
    <span class="ds-select__slot" hidden aria-hidden="true"><slot /></span>
  </div>
</template>

<script lang="ts">
import {
  computed,
  defineComponent,
  nextTick,
  onBeforeUnmount,
  onMounted,
  PropType,
  ref,
  useSlots,
  watch,
} from "vue";
import {
  nativeChangeEvent,
  parseOptionNodes,
  valuesMatch,
  type DsSelectOption,
  type DsSelectValue,
} from "./dsSelectOptions";

let uid = 0;

export default defineComponent({
  name: "DsSelect",
  props: {
    modelValue: { type: [String, Number, Boolean, Object] as PropType<DsSelectValue>, default: undefined },
    value: { type: [String, Number, Boolean, Object] as PropType<DsSelectValue>, default: undefined },
    options: { type: Array as PropType<DsSelectOption[]>, default: undefined },
    placeholder: { type: String, default: "" },
    disabled: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    id: { type: String, default: undefined },
    name: { type: String, default: undefined },
    ariaLabel: { type: String, default: undefined },
    size: { type: String as PropType<"md" | "sm">, default: "md" },
  },
  emits: ["update:modelValue", "change", "blur", "focus"],
  setup(props, { emit }) {
    const slots = useSlots();
    const rootRef = ref<HTMLElement | null>(null);
    const triggerRef = ref<HTMLButtonElement | null>(null);
    const listRef = ref<HTMLElement | null>(null);
    const open = ref(false);
    const activeIndex = ref(-1);
    const menuStyle = ref<Record<string, string>>({});
    const listId = `ds-select-list-${++uid}`;
    let typeahead = "";
    let typeaheadTimer: number | undefined;

    const currentValue = computed(() => (props.modelValue !== undefined ? props.modelValue : props.value));

    const optionsResolved = computed<DsSelectOption[]>(() => {
      if (props.options?.length) return props.options;
      return parseOptionNodes(slots.default?.() as any);
    });

    const selected = computed(() => optionsResolved.value.find((o) => valuesMatch(o.value, currentValue.value)));

    const placeholderOption = computed(() =>
      optionsResolved.value.find((o) => o.disabled && (o.value === "" || o.value == null))
    );

    const showingPlaceholder = computed(() => !selected.value || (!!placeholderOption.value && valuesMatch(selected.value.value, placeholderOption.value.value)));

    const displayLabel = computed(() => {
      if (selected.value && !(placeholderOption.value && valuesMatch(selected.value.value, placeholderOption.value.value))) {
        return selected.value.label;
      }
      return props.placeholder || placeholderOption.value?.label || selected.value?.label || "";
    });

    const flatItems = computed(() => {
      const items: Array<
        | { kind: "group"; key: string; label: string }
        | { kind: "option"; key: string; option: DsSelectOption; optionIndex: number }
      > = [];
      let lastGroup: string | undefined;
      optionsResolved.value.forEach((option, optionIndex) => {
        if (option.group && option.group !== lastGroup) {
          items.push({ kind: "group", key: `g-${option.group}-${optionIndex}`, label: option.group });
          lastGroup = option.group;
        }
        items.push({ kind: "option", key: `o-${optionIndex}-${String(option.value)}`, option, optionIndex });
      });
      return items;
    });

    function optionId(index: number) {
      return `${listId}-opt-${index}`;
    }

    function enabledIndexes() {
      return optionsResolved.value.map((o, i) => (o.disabled ? -1 : i)).filter((i) => i >= 0);
    }

    function placeMenu() {
      const trigger = rootRef.value || triggerRef.value;
      const menu = listRef.value;
      if (!trigger) return;
      const rect = trigger.getBoundingClientRect();
      const gap = 6;
      const maxH = Math.min(280, window.innerHeight - 16);
      const spaceBelow = window.innerHeight - rect.bottom - gap;
      const spaceAbove = rect.top - gap;
      const openUp = spaceBelow < 160 && spaceAbove > spaceBelow;
      const viewportMax = Math.max(140, window.innerWidth - 16);
      const triggerWidth = Math.max(rect.width, 140);
      const maxWidth = Math.min(viewportMax, Math.max(triggerWidth, 420));
      let contentWidth = triggerWidth;
      if (menu) {
        const previous = menu.style.width;
        menu.style.width = "max-content";
        contentWidth = Math.ceil(menu.getBoundingClientRect().width);
        menu.style.width = previous;
      }
      const width = Math.min(maxWidth, Math.max(triggerWidth, contentWidth));
      const dir = getComputedStyle(trigger).direction || document.documentElement.dir || "rtl";
      let left = dir === "rtl" ? rect.right - width : rect.left;
      if (left + width > window.innerWidth - 8) left = window.innerWidth - width - 8;
      if (left < 8) left = 8;
      const style: Record<string, string> = {
        position: "fixed",
        left: `${left}px`,
        minWidth: `${Math.min(triggerWidth, viewportMax)}px`,
        width: `${width}px`,
        maxWidth: `${viewportMax}px`,
        maxHeight: `${Math.max(120, openUp ? Math.min(maxH, spaceAbove) : Math.min(maxH, spaceBelow))}px`,
        zIndex: "5201",
        direction: dir,
      };
      if (openUp) style.bottom = `${window.innerHeight - rect.top + gap}px`;
      else style.top = `${rect.bottom + gap}px`;
      menuStyle.value = style;
    }

    function openMenu() {
      if (props.disabled) return;
      open.value = true;
      const selectedIndex = optionsResolved.value.findIndex((o) => valuesMatch(o.value, currentValue.value) && !o.disabled);
      activeIndex.value = selectedIndex >= 0 ? selectedIndex : enabledIndexes()[0] ?? -1;
      nextTick(() => {
        placeMenu();
        nextTick(() => {
          placeMenu();
          scrollActiveIntoView();
          listRef.value?.focus({ preventScroll: true });
        });
      });
    }

    function closeMenu(focusTrigger = true) {
      if (!open.value) return;
      open.value = false;
      if (focusTrigger) triggerRef.value?.focus({ preventScroll: true });
    }

    function toggle() {
      if (open.value) closeMenu();
      else openMenu();
    }

    function choose(option: DsSelectOption) {
      if (option.disabled) return;
      emit("update:modelValue", option.value);
      emit("change", nativeChangeEvent(option.value));
      closeMenu();
    }

    function move(delta: number) {
      const enabled = enabledIndexes();
      if (!enabled.length) return;
      const pos = enabled.indexOf(activeIndex.value);
      const next = pos < 0 ? (delta > 0 ? 0 : enabled.length - 1) : (pos + delta + enabled.length) % enabled.length;
      activeIndex.value = enabled[next];
      scrollActiveIntoView();
    }

    function moveHomeEnd(end: boolean) {
      const enabled = enabledIndexes();
      if (!enabled.length) return;
      activeIndex.value = end ? enabled[enabled.length - 1] : enabled[0];
      scrollActiveIntoView();
    }

    function scrollActiveIntoView() {
      nextTick(() => {
        const menu = listRef.value;
        const el = menu?.querySelector(`#${CSS.escape(optionId(activeIndex.value))}`) as HTMLElement | null;
        if (!menu || !el) return;
        const top = el.offsetTop;
        const bottom = top + el.offsetHeight;
        if (top < menu.scrollTop) menu.scrollTop = top;
        else if (bottom > menu.scrollTop + menu.clientHeight) menu.scrollTop = bottom - menu.clientHeight;
      });
    }

    function typeaheadMove(key: string) {
      typeahead += key.toLowerCase();
      window.clearTimeout(typeaheadTimer);
      typeaheadTimer = window.setTimeout(() => {
        typeahead = "";
      }, 600);
      const start = Math.max(activeIndex.value, 0);
      const list = optionsResolved.value;
      for (let i = 1; i <= list.length; i++) {
        const idx = (start + i) % list.length;
        const opt = list[idx];
        if (!opt.disabled && opt.label.toLowerCase().startsWith(typeahead)) {
          activeIndex.value = idx;
          scrollActiveIntoView();
          if (!open.value) choose(opt);
          return;
        }
      }
    }

    function onTriggerKey(e: KeyboardEvent) {
      if (props.disabled) return;
      if (e.key === "ArrowDown" || e.key === "ArrowUp" || e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        if (!open.value) openMenu();
        else if (e.key === "Enter" || e.key === " ") {
          const opt = optionsResolved.value[activeIndex.value];
          if (opt) choose(opt);
        } else move(e.key === "ArrowDown" ? 1 : -1);
      } else if (e.key === "Home" || e.key === "End") {
        e.preventDefault();
        if (!open.value) openMenu();
        moveHomeEnd(e.key === "End");
      } else if (e.key === "Escape") {
        if (open.value) {
          e.preventDefault();
          e.stopPropagation();
          closeMenu();
        }
      } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
        typeaheadMove(e.key);
      }
    }

    function onListKey(e: KeyboardEvent) {
      onTriggerKey(e);
      if (e.key === "Tab") closeMenu(false);
    }

    function onDocPointer(e: MouseEvent) {
      if (!open.value) return;
      const t = e.target as Node;
      if (triggerRef.value?.contains(t) || listRef.value?.contains(t)) return;
      closeMenu(false);
    }

    function onWin() {
      if (open.value) placeMenu();
    }

    function onBlur(e: FocusEvent) {
      emit("blur", e);
    }

    watch(open, (isOpen) => {
      if (isOpen) emit("focus");
    });

    onMounted(() => {
      document.addEventListener("mousedown", onDocPointer);
      window.addEventListener("resize", onWin);
      window.addEventListener("scroll", onWin, true);
    });
    onBeforeUnmount(() => {
      document.removeEventListener("mousedown", onDocPointer);
      window.removeEventListener("resize", onWin);
      window.removeEventListener("scroll", onWin, true);
      window.clearTimeout(typeaheadTimer);
    });

    return {
      rootRef,
      triggerRef,
      listRef,
      open,
      activeIndex,
      menuStyle,
      listId,
      currentValue,
      optionsResolved,
      showingPlaceholder,
      displayLabel,
      flatItems,
      optionId,
      valuesMatch,
      toggle,
      choose,
      onTriggerKey,
      onListKey,
      onBlur,
    };
  },
});
</script>

<style>
.ds-select {
  display: inline-flex;
  width: 100%;
  min-width: 0;
  min-height: 40px;
  vertical-align: middle;
  box-sizing: border-box;
  border: 1px solid rgba(22, 19, 16, 0.16);
  border-radius: 12px;
  background: #fffcfa;
  color: #161310;
  font: inherit;
  font-size: 14px;
}
.ds-select--sm {
  min-height: 34px;
  font-size: 13px;
}
.ds-select__trigger {
  display: inline-flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  width: 100%;
  min-height: inherit;
  height: 100%;
  box-sizing: border-box;
  margin: 0;
  padding: 8px 12px;
  border: 0;
  border-radius: inherit;
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: inherit;
  text-align: start;
  cursor: pointer;
  appearance: none;
}
.ds-select--sm .ds-select__trigger {
  padding: 5px 10px;
}
.ds-select:hover:not(.is-disabled) {
  border-color: rgba(22, 19, 16, 0.4);
}
.ds-select:focus-within,
.ds-select.is-open {
  outline: 2px solid rgba(201, 163, 106, 0.85);
  outline-offset: 1px;
  border-color: #c9a36a;
}
.ds-select.is-invalid,
.ds-select:has([aria-invalid="true"]) {
  border-color: #c94a56;
  box-shadow: 0 0 0 3px rgba(220, 91, 102, 0.22);
  background: rgba(220, 91, 102, 0.06);
}
.ds-select.is-disabled,
.ds-select__trigger:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.ds-select.is-placeholder .ds-select__value {
  color: #5e564e;
}
.ds-select__value {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.ds-select__chevron {
  flex: none;
  display: grid;
  place-items: center;
  color: #5e564e;
}
.ds-select.is-open .ds-select__chevron {
  transform: rotate(180deg);
}
.ds-select__native {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}
.ds-select__slot {
  display: none;
}
.ds-select__menu {
  margin: 0;
  padding: 6px;
  list-style: none;
  overflow: auto;
  background: #fffcfa;
  color: #161310;
  border: 1px solid rgba(22, 19, 16, 0.14);
  border-radius: 12px;
  box-shadow: 0 16px 40px rgba(18, 16, 14, 0.16);
  font-family: var(--font, "Heebo", "Segoe UI", Tahoma, sans-serif);
  box-sizing: border-box;
}
.ds-select__option {
  padding: 8px 10px;
  border-radius: 8px;
  cursor: pointer;
  font-size: 14px;
  line-height: 1.35;
  white-space: nowrap;
}
.ds-select__option.is-active,
.ds-select__option:hover {
  background: #f1e8da;
}
.ds-select__option.is-selected {
  background: #e8e0d4;
  font-weight: 700;
}
.ds-select__option.is-disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.ds-select__group {
  padding: 8px 10px 4px;
  font-size: 12px;
  font-weight: 700;
  color: #5e564e;
}
.ds-select__empty {
  padding: 10px;
  color: #5e564e;
  font-size: 13px;
}
@media (max-width: 640px) {
  .ds-select {
    min-height: 44px;
    font-size: 16px;
  }
  .ds-select__option {
    padding: 12px 10px;
    font-size: 16px;
  }
}
</style>
