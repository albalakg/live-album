<template>
  <span
    class="person-face-avatar"
    :class="[`is-${size}`, { 'is-unnamed': unnamed, 'is-hit': hit }]"
    aria-hidden="true"
  >
    <FaceAvatarCrop
      v-if="person.avatar"
      class="person-face-avatar__crop"
      :src="person.avatar"
      :box="person.avatar_box || null"
    />
    <span v-else-if="!unnamed" class="person-face-avatar__initial" :style="pastelStyle">{{
      initial
    }}</span>
    <svg v-else class="person-face-avatar__ghost" viewBox="0 0 24 24">
      <circle cx="12" cy="8.5" r="4" />
      <path d="M4 21c.7-4.4 4-6.5 8-6.5s7.3 2.1 8 6.5z" />
    </svg>
  </span>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import FaceAvatarCrop from "@/components/event/FaceAvatarCrop.vue";
import { isUnnamed, pastelFor, type FilterPerson } from "@/helpers/peopleFilter";

export default defineComponent({
  name: "PersonFaceAvatar",
  components: { FaceAvatarCrop },
  props: {
    person: { type: Object as PropType<FilterPerson>, required: true },
    size: { type: String as PropType<"xs" | "sm" | "md" | "lg" | "xl">, default: "md" },
    hit: { type: Boolean, default: false },
  },
  computed: {
    unnamed(): boolean {
      return isUnnamed(this.person);
    },
    initial(): string {
      return String(this.person.name || "").trim().charAt(0) || "?";
    },
    pastelStyle(): Record<string, string> {
      const [bg, fg] = pastelFor(this.person.id);
      return { background: bg, color: fg };
    },
  },
});
</script>

<style lang="scss" scoped>
/* The app ships a global `* { color }` reset; let descendants inherit unless a rule below sets a color. */
.person-face-avatar * {
  color: inherit;
}

.person-face-avatar {
  --s: 52px;
  position: relative;
  display: block;
  flex: none;
  width: var(--s);
  height: var(--s);
  border-radius: 50%;
  border: 2px solid #fff;
  box-shadow: 0 0 0 1.5px rgba(22, 19, 16, 0.14);
  background: #e9e4dc;
  overflow: hidden;
}

.is-xs {
  --s: 24px;
  border-width: 1.5px;
  box-shadow: none;
}
.is-sm {
  --s: 34px;
}
.is-md {
  --s: 44px;
}
.is-lg {
  --s: 52px;
}
.is-xl {
  --s: 76px;
}

.person-face-avatar__crop {
  width: 100%;
  height: 100%;
}

.person-face-avatar__initial {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  font-weight: 900;
  font-size: calc(var(--s) * 0.4);
  line-height: 1;
}

.is-unnamed {
  background: #fff;
  border: 2px dashed #6b6157;
  box-shadow: none;
}

.person-face-avatar__ghost {
  position: absolute;
  inset: 20%;
  fill: #161310;
}

.is-hit {
  box-shadow: 0 0 0 2px #c9a36a;
  z-index: 2;
}
</style>
