<template>
  <span
    class="face-avatar-crop"
    :class="{ 'is-loaded': loaded, 'is-empty': !src }"
    :aria-label="alt || undefined"
    :role="alt ? 'img' : undefined"
  >
    <img
      v-if="src"
      :src="src"
      alt=""
      :class="{ 'is-cropped': Boolean(cropStyle) }"
      :style="cropStyle || undefined"
      loading="lazy"
      decoding="async"
      @load="onLoad"
      @error="loaded = true"
    />
    <svg
      v-else
      class="face-avatar-crop__placeholder"
      viewBox="0 0 24 24"
      aria-hidden="true"
    >
      <circle cx="12" cy="9" r="4" />
      <path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7" />
    </svg>
  </span>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import { faceCropStyle, type FaceBox } from "@/helpers/facePeople";

export default defineComponent({
  name: "FaceAvatarCrop",
  props: {
    src: { type: String as PropType<string | null>, default: null },
    box: { type: Object as PropType<FaceBox | null>, default: null },
    alt: { type: String, default: "" },
  },
  data() {
    return {
      loaded: false,
      natural: null as { w: number; h: number } | null,
    };
  },
  computed: {
    cropStyle(): Record<string, string> | null {
      if (!this.box || !this.natural) return null;
      return faceCropStyle(this.box, this.natural.w, this.natural.h);
    },
  },
  watch: {
    src() {
      this.loaded = false;
      this.natural = null;
    },
  },
  methods: {
    onLoad(ev: Event) {
      const img = ev.target as HTMLImageElement;
      if (img.naturalWidth && img.naturalHeight) {
        this.natural = { w: img.naturalWidth, h: img.naturalHeight };
      }
      this.loaded = true;
    },
  },
});
</script>

<style scoped lang="scss">
.face-avatar-crop {
  position: relative;
  display: block;
  overflow: hidden;
  border-radius: 50%;
  aspect-ratio: 1;
  background: linear-gradient(135deg, #e9e4dc, #d9d2c7);
  isolation: isolate;
}
.face-avatar-crop img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  max-width: none;
  object-fit: cover;
  opacity: 0;
  transition: opacity 0.25s ease;
}
.face-avatar-crop img.is-cropped {
  inset: auto;
  object-fit: fill;
}
.face-avatar-crop.is-loaded img {
  opacity: 1;
}
.face-avatar-crop__placeholder {
  position: absolute;
  inset: 22%;
  fill: none;
  stroke: #6b6157;
  stroke-width: 1.6;
  stroke-linecap: round;
}
</style>
