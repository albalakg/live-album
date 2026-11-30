<template>
  <section class="guest-batch" aria-label="התמונות שהעליתם">
    <header class="guest-batch-head">
      <strong class="guest-batch-title">{{ title }}</strong>
      <button
        type="button"
        class="guest-batch-close"
        :disabled="busy"
        aria-label="סגירת הרשימה"
        @click="$emit('close')"
      >
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d="M6 6l12 12M18 6L6 18" />
        </svg>
      </button>
    </header>
    <p v-if="canEdit" class="guest-batch-hint">
      רוצים לשפר תמונה? לחצו «ערוך», והגרסה הערוכה תעלה לאלבום.
    </p>
    <ul class="guest-batch-list">
      <li v-for="item in items" :key="item.id" class="guest-batch-item">
        <span class="guest-batch-thumb">
          <img v-if="item.kind === 'image'" :src="item.url" alt="" />
          <span v-else class="guest-batch-video" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M8 5.5v13l10-6.5z" /></svg>
          </span>
          <span
            v-if="item.status === 'uploading' || item.status === 'queued'"
            class="guest-batch-progress"
            :style="{ height: `${100 - item.progress}%` }"
          ></span>
        </span>
        <span class="guest-batch-state">{{ stateLabel(item) }}</span>
        <button
          v-if="canEdit && item.kind === 'image' && item.status === 'done'"
          type="button"
          class="guest-batch-edit"
          :disabled="busy"
          @click="$emit('edit', item.id)"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M4 20h4L19 9l-4-4L4 16z" />
          </svg>
          ערוך
        </button>
      </li>
    </ul>
  </section>
</template>

<script lang="ts">
import { computed, defineComponent, type PropType } from "vue";

export interface GuestBatchItem {
  id: number;
  file: File;
  url: string;
  kind: "image" | "video";
  status: "queued" | "uploading" | "done" | "error";
  progress: number;
  edited: boolean;
}

export default defineComponent({
  name: "GuestUploadBatch",

  props: {
    items: { type: Array as PropType<GuestBatchItem[]>, required: true },
    busy: { type: Boolean, default: false },
    canEdit: { type: Boolean, default: true },
  },

  emits: ["edit", "close"],

  setup(props) {
    const title = computed(() => {
      const done = props.items.filter((i) => i.status === "done").length;
      const total = props.items.length;
      if (done < total && props.busy) return `מעלה ${done + 1} מתוך ${total}…`;
      return done === 1 ? "עלה קובץ אחד לאלבום" : `עלו ${done} קבצים לאלבום`;
    });
    const stateLabel = (item: GuestBatchItem) => {
      if (item.status === "error") return "נכשל";
      if (item.status === "queued") return "ממתין";
      if (item.status === "uploading") return `${item.progress}%`;
      return item.edited ? "נערכה ✓" : "עלה ✓";
    };
    return { title, stateLabel };
  },
});
</script>

<style lang="scss" scoped>
.guest-batch {
  width: 100%;
  padding: 12px 12px 10px;
  border-radius: 20px;
  background: rgba(18, 16, 14, 0.82);
  border: 1px solid rgba(255, 255, 255, 0.14);
  backdrop-filter: blur(8px);
  color: #fff;
  text-align: start;
  box-sizing: border-box;
}
.guest-batch-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.guest-batch-title {
  color: #fff;
  font-weight: 800;
  font-size: 0.98rem;
}
.guest-batch-close {
  width: 36px;
  height: 36px;
  border: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
  display: grid;
  place-items: center;
  cursor: pointer;
}
.guest-batch-close:disabled {
  opacity: 0.4;
  cursor: default;
}
.guest-batch-close svg {
  width: 18px;
  height: 18px;
  fill: none;
  stroke: #fff;
  stroke-width: 2;
  stroke-linecap: round;
}
.guest-batch-hint {
  margin: 4px 0 8px;
  color: rgba(255, 255, 255, 0.82);
  font-size: 0.82rem;
  line-height: 1.4;
}
.guest-batch-list {
  list-style: none;
  margin: 0;
  padding: 2px 0 4px;
  display: flex;
  gap: 10px;
  overflow-x: auto;
  scroll-snap-type: x mandatory;
  scrollbar-width: none;
}
.guest-batch-list::-webkit-scrollbar {
  display: none;
}
.guest-batch-item {
  flex: 0 0 92px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  scroll-snap-align: start;
}
.guest-batch-thumb {
  position: relative;
  width: 92px;
  height: 92px;
  border-radius: 14px;
  overflow: hidden;
  background: #2c2824;
}
.guest-batch-thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}
.guest-batch-video {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
}
.guest-batch-video svg {
  width: 30px;
  height: 30px;
  fill: #fff;
}
.guest-batch-progress {
  position: absolute;
  inset-inline: 0;
  top: 0;
  background: rgba(18, 16, 14, 0.6);
  transition: height 0.2s ease;
}
.guest-batch-state {
  color: rgba(255, 255, 255, 0.85);
  font-size: 0.75rem;
  font-weight: 600;
}
.guest-batch-edit {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  width: 100%;
  min-height: 36px;
  border: 0;
  border-radius: 999px;
  background: #fff;
  color: #161310;
  font: inherit;
  font-weight: 800;
  font-size: 0.85rem;
  cursor: pointer;
}
.guest-batch-edit svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: #161310;
  stroke-width: 2;
  stroke-linejoin: round;
}
.guest-batch-edit:hover:enabled {
  background: #f3eee6;
}
.guest-batch-edit:disabled {
  opacity: 0.5;
  cursor: default;
}
</style>
