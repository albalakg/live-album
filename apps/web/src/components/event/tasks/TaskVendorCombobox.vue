<template>
  <div ref="rootRef" class="tv-combo-wrap">
    <div class="tv-combo-box">
      <svg class="tv-search-ic" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
      <input
        :id="inputId"
        ref="inputRef"
        :value="displayInput"
        class="tv-combo-input"
        type="text"
        role="combobox"
        aria-autocomplete="list"
        :aria-expanded="open"
        aria-controls="tv-vendor-listbox"
        :aria-activedescendant="activeId"
        autocomplete="off"
        maxlength="160"
        :readonly="readonly"
        placeholder="בחירה מספקי האירוע או כתיבת שם ספק"
        @focus="onFocus"
        @input="onInput"
        @keydown="onKeydown"
      />
      <button
        v-if="!readonly"
        type="button"
        class="tv-combo-toggle"
        aria-label="הצגת רשימת הספקים"
        @click="toggleList"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
      </button>
    </div>

    <div v-if="open && !readonly" id="tv-vendor-listbox" class="tv-combo-list" role="listbox" aria-label="ספקי האירוע">
      <div class="tv-combo-label">הספקים של האירוע ({{ filteredVendors.length }})</div>
      <button
        v-for="(v, idx) in filteredVendors"
        :id="'tv-opt-' + v.id"
        :key="v.id"
        type="button"
        role="option"
        :aria-selected="eventVendorId === v.id"
        class="tv-combo-opt"
        :class="{ chosen: eventVendorId === v.id, active: idx === activeIndex }"
        @mousedown.prevent="pickVendor(v)"
      >
        <span class="tv-dot" :style="{ backgroundColor: v.vendor?.category?.color || '#3d2f2a' }" />
        <span class="tv-opt-main">
          <b>{{ vendorLabel(v) }}</b>
          <small>
            {{ v.vendor?.category?.name || (v.is_private ? "ספק פרטי" : "ספק") }}
            <template v-if="v.vendor?.city"> · {{ v.vendor.city }}</template>
          </small>
        </span>
        <span class="tv-pill" :class="'s-' + v.status">{{ statusLabel(v.status) }}</span>
      </button>
      <p v-if="!filteredVendors.length" class="tv-none">לא נמצא ספק מתאים באירוע.</p>

      <div v-if="searching && trimmedQuery" class="tv-combo-footer">
        <button type="button" role="option" class="tv-combo-opt" @mousedown.prevent="useFreeText">
          <span>שימוש ב״{{ trimmedQuery }}״ כטקסט חופשי</span>
        </button>
        <button
          v-if="!exactMatch"
          type="button"
          role="option"
          class="tv-combo-opt add"
          data-testid="combo-add-custom"
          @mousedown.prevent="requestCustom"
        >
          <span>+ הוספת ״{{ trimmedQuery }}״ כספק לאירוע</span>
        </button>
      </div>
    </div>

    <!-- Selected linked vendor chip -->
    <div v-if="selectedVendor" class="tv-selected">
      <span class="tv-dot" :style="{ backgroundColor: selectedVendor.vendor?.category?.color || '#3d2f2a' }" />
      <div class="tv-sel-main">
        <b>{{ vendorLabel(selectedVendor) }}</b>
        <span>
          {{ selectedVendor.vendor?.category?.name || (selectedVendor.is_private ? "ספק פרטי" : "ספק") }}
          · {{ statusLabel(selectedVendor.status) }}
        </span>
      </div>
      <div class="tv-sel-actions">
        <button type="button" class="gs-btn gs-btn-sm" @click="$emit('open-vendor', selectedVendor)">לעמוד הספק</button>
        <button v-if="!readonly" type="button" class="gs-btn gs-btn-sm" @click="unlinkVendor">ניתוק</button>
      </div>
    </div>

    <!-- Free text state -->
    <div v-else-if="trimmedName" class="tv-free">
      <div>
        <b>
          {{
            linkState === "removed"
              ? "הספק הוסר מהאירוע"
              : linkState === "unlinked"
                ? "המשימה נותקה מהספק"
                : "יישמר כטקסט חופשי"
          }}
        </b>
        <p>השם נשמר במשימה בלבד.</p>
      </div>
      <div class="tv-sel-actions">
        <button
          v-if="exactMatch"
          type="button"
          class="gs-btn gs-btn-sm gs-btn-deep"
          @click="pickVendor(exactMatch)"
        >
          קישור ל״{{ vendorLabel(exactMatch) }}״
        </button>
        <button
          v-else
          type="button"
          class="gs-btn gs-btn-sm gs-btn-deep"
          data-testid="free-add-custom"
          @click="requestCustom"
        >
          + הוספה כספק לאירוע
        </button>
        <button type="button" class="gs-btn gs-btn-sm" @click="clearAll">ניקוי</button>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, onBeforeUnmount, onMounted, PropType, ref } from "vue";
import type { MyVendorItem, VendorEventStatus } from "@/helpers/vendors/types";
import type { VendorLinkState } from "@/helpers/tasks/types";
import { STATUS_META } from "@/helpers/vendors/format";

const ORDER: VendorEventStatus[] = ["booked", "quote", "sent", "saved", "declined"];

function norm(s: string): string {
  return s
    .trim()
    .replace(/s+/g, " ")
    .replace(/[״“”]/g, '"')
    .replace(/[׳’‘]/g, "'")
    .toLowerCase();
}

export default defineComponent({
  name: "TaskVendorCombobox",
  props: {
    vendors: { type: Array as PropType<MyVendorItem[]>, default: () => [] },
    eventVendorId: { type: Number as PropType<number | null>, default: null },
    vendorName: { type: String, default: "" },
    linkState: { type: String as PropType<VendorLinkState | null>, default: null },
    readonly: { type: Boolean, default: false },
    inputId: { type: String, default: "task-vendor-combo" },
  },
  emits: ["update:eventVendorId", "update:vendorName", "update:linkState", "create-custom", "open-vendor"],
  setup(props, { emit }) {
    const rootRef = ref<HTMLElement | null>(null);
    const inputRef = ref<HTMLInputElement | null>(null);
    const open = ref(false);
    const searching = ref(false);
    const activeIndex = ref(-1);

    function vendorLabel(v: MyVendorItem): string {
      return v.vendor?.name || v.name || "ספק";
    }

    function statusLabel(st: VendorEventStatus): string {
      return STATUS_META[st]?.label || st;
    }

    const selectedVendor = computed(() =>
      props.eventVendorId ? props.vendors.find((v) => v.id === props.eventVendorId) || null : null
    );

    const displayInput = computed(() => (selectedVendor.value ? vendorLabel(selectedVendor.value) : props.vendorName));
    const trimmedName = computed(() => props.vendorName.trim());
    const trimmedQuery = computed(() => (searching.value ? props.vendorName.trim() : ""));

    const filteredVendors = computed(() => {
      const q = searching.value ? norm(props.vendorName) : "";
      return [...props.vendors]
        .filter((v) => {
          if (!q) return true;
          const hay = norm(vendorLabel(v) + " " + (v.vendor?.category?.name || "") + " " + (v.vendor?.city || ""));
          return hay.includes(q);
        })
        .sort((a, b) => ORDER.indexOf(a.status) - ORDER.indexOf(b.status));
    });

    const exactMatch = computed(() => {
      const q = norm(props.vendorName);
      if (!q) return null;
      return props.vendors.find((v) => norm(vendorLabel(v)) === q) || null;
    });

    const activeId = computed(() => {
      if (activeIndex.value < 0 || activeIndex.value >= filteredVendors.value.length) return undefined;
      return "tv-opt-" + filteredVendors.value[activeIndex.value].id;
    });

    function onFocus() {
      if (props.readonly) return;
      open.value = true;
      activeIndex.value = -1;
    }

    function toggleList() {
      searching.value = false;
      open.value = !open.value;
      activeIndex.value = -1;
      if (open.value) inputRef.value?.focus();
    }

    function onInput(e: Event) {
      const val = (e.target as HTMLInputElement).value;
      if (props.eventVendorId) {
        emit("update:eventVendorId", null);
      }
      emit("update:vendorName", val);
      emit("update:linkState", val.trim() ? "free" : null);
      searching.value = true;
      open.value = true;
      activeIndex.value = -1;
    }

    function pickVendor(v: MyVendorItem) {
      emit("update:eventVendorId", v.id);
      emit("update:vendorName", vendorLabel(v));
      emit("update:linkState", "linked");
      searching.value = false;
      open.value = false;
      activeIndex.value = -1;
    }

    function useFreeText() {
      emit("update:eventVendorId", null);
      emit("update:linkState", "free");
      searching.value = false;
      open.value = false;
    }

    function unlinkVendor() {
      const name = selectedVendor.value ? vendorLabel(selectedVendor.value) : props.vendorName;
      emit("update:eventVendorId", null);
      emit("update:vendorName", name);
      emit("update:linkState", "unlinked");
      searching.value = false;
      open.value = false;
    }

    function clearAll() {
      emit("update:eventVendorId", null);
      emit("update:vendorName", "");
      emit("update:linkState", null);
      searching.value = false;
      open.value = false;
    }

    function requestCustom() {
      open.value = false;
      searching.value = false;
      emit("create-custom", props.vendorName.trim());
    }

    function onKeydown(e: KeyboardEvent) {
      if (props.readonly) return;
      if (e.key === "ArrowDown") {
        e.preventDefault();
        open.value = true;
        activeIndex.value = Math.min(filteredVendors.value.length - 1, activeIndex.value + 1);
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        activeIndex.value = Math.max(0, activeIndex.value - 1);
      } else if (e.key === "Enter" && open.value) {
        e.preventDefault();
        if (activeIndex.value >= 0 && filteredVendors.value[activeIndex.value]) {
          pickVendor(filteredVendors.value[activeIndex.value]);
        } else {
          open.value = false;
          searching.value = false;
        }
      } else if (e.key === "Escape" && open.value) {
        e.preventDefault();
        e.stopPropagation();
        open.value = false;
      }
    }

    function onDocClick(e: MouseEvent) {
      if (open.value && rootRef.value && !rootRef.value.contains(e.target as Node)) {
        open.value = false;
      }
    }

    onMounted(() => document.addEventListener("mousedown", onDocClick));
    onBeforeUnmount(() => document.removeEventListener("mousedown", onDocClick));

    return {
      rootRef,
      inputRef,
      open,
      searching,
      activeIndex,
      activeId,
      selectedVendor,
      displayInput,
      trimmedName,
      trimmedQuery,
      filteredVendors,
      exactMatch,
      vendorLabel,
      statusLabel,
      onFocus,
      toggleList,
      onInput,
      pickVendor,
      useFreeText,
      unlinkVendor,
      clearAll,
      requestCustom,
      onKeydown,
    };
  },
});
</script>

<style scoped lang="scss">
.tv-combo-wrap {
  position: relative;
}
.tv-combo-box {
  display: flex;
  align-items: center;
  gap: 6px;
  border: 1px solid rgba(22, 19, 16, 0.22);
  border-radius: 12px;
  background: #fffcfa;
  padding-inline-start: 10px;
  padding-inline-end: 4px;
  &:focus-within {
    outline: 2px solid rgba(201, 163, 106, 0.7);
    border-color: #c9a36a;
  }
}
.tv-search-ic {
  color: #5e564e;
  flex: none;
}
.tv-combo-box .tv-combo-input {
  /* Parent drawer styles every input; keep this one borderless inside the box. */
  border: 0 !important;
  border-radius: 0 !important;
  box-shadow: none !important;
  padding: 0 !important;
  margin: 0 !important;
  background: transparent !important;
  width: 100%;
  min-width: 0;
  height: 38px;
  font: inherit;
  font-size: 14px;
  color: #161310;
  outline: none;
}
.tv-combo-toggle {
  border: 0;
  background: transparent;
  color: #3f352b;
  width: 30px;
  height: 30px;
  border-radius: 7px;
  display: grid;
  place-items: center;
  cursor: pointer;
  &:hover { background: #eee5d8; }
}
.tv-combo-list {
  position: absolute;
  z-index: 25;
  top: calc(100% + 4px);
  inset-inline: 0;
  background: #fff;
  border: 1px solid rgba(22, 19, 16, 0.18);
  border-radius: 12px;
  box-shadow: 0 14px 36px rgba(18, 16, 14, 0.18);
  max-height: 290px;
  overflow: auto;
  padding: 5px;
}
.tv-combo-label {
  padding: 5px 8px;
  font-size: 12px;
  color: #5e564e;
  font-weight: 600;
}
.tv-combo-opt {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  text-align: start;
  border: 0;
  background: #fff;
  color: #161310;
  padding: 7px 8px;
  border-radius: 8px;
  font: inherit;
  font-size: 13px;
  cursor: pointer;
  &:hover, &.active { background: #f1e8da; }
  &.chosen { background: #e8e0d4; }
  &.add { font-weight: 700; color: #16472e; }
}
.tv-dot {
  width: 12px;
  height: 12px;
  border-radius: 4px;
  flex: none;
}
.tv-opt-main {
  flex: 1;
  min-width: 0;
  b, small { display: block; }
  small { font-size: 11.5px; color: #5e564e; }
}
.tv-pill {
  border-radius: 999px;
  padding: 1px 8px;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  &.s-saved { background: #e8e0d4; color: #30271f; }
  &.s-sent { background: #e2eaf5; color: #24436b; }
  &.s-quote { background: #f6ecd2; color: #5c4210; }
  &.s-booked { background: #dff1e5; color: #14502f; }
  &.s-declined { background: #f8e2e2; color: #8a1c28; }
}
.tv-none {
  padding: 8px;
  margin: 0;
  font-size: 12.5px;
  color: #5e564e;
}
.tv-combo-footer {
  border-top: 1px solid rgba(22, 19, 16, 0.1);
  margin-top: 4px;
  padding-top: 4px;
}
.tv-selected,
.tv-free {
  background: #f1e8da;
  border-radius: 10px;
  padding: 8px 10px;
  margin-top: 6px;
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.tv-sel-main {
  flex: 1;
  min-width: 120px;
  b, span { display: block; }
  span { font-size: 12px; color: #5e564e; }
}
.tv-free {
  flex-direction: column;
  align-items: stretch;
  p { margin: 2px 0 0; font-size: 12px; color: #5e564e; }
}
.tv-sel-actions {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}
</style>
