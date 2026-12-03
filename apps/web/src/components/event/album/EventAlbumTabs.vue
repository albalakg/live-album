<template>
  <div class="event-album-tabs">
  <header class="album-head">
    <p class="album-kicker">אלבום האירוע</p>
    <h1>{{ current.title }}</h1>
    <p class="album-lede">{{ current.lede }}</p>
  </header>
  <nav class="album-tabs" role="tablist" aria-label="חלקי אלבום האירוע">
    <router-link
      v-for="tab in tabs"
      :key="tab.key"
      :to="tab.path"
      class="album-tab"
      :class="{ on: tab.key === current.key }"
      role="tab"
      :aria-selected="tab.key === current.key"
      :aria-current="tab.key === current.key ? 'page' : undefined"
    >
      <span class="tab-label-full">{{ tab.label }}</span>
      <span class="tab-label-short">{{ tab.short }}</span>
      <span
        v-if="tab.key === 'files' && pendingCount > 0"
        class="tab-badge"
        :aria-label="`${pendingCount} ממתינים לבדיקה`"
        >{{ pendingCount }}</span
      >
    </router-link>
  </nav>
  </div>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import { ALBUM_TABS, albumTabForPath, type AlbumTab } from "@/helpers/eventAlbum";

export default defineComponent({
  name: "EventAlbumTabs",

  computed: {
    tabs(): AlbumTab[] {
      return ALBUM_TABS;
    },
    current(): AlbumTab {
      return albumTabForPath(this.$route.path) || ALBUM_TABS[0];
    },
    pendingCount(): number {
      return (this.$store.getters["event/getPendingAssets"] || []).length;
    },
  },
});
</script>

<style lang="scss" scoped>
/* The app ships a global `* { color }` reset; let descendants inherit unless a rule below sets a color. */
.event-album-tabs * {
  color: inherit;
}

.album-head {
  margin-bottom: 14px;
}

.album-kicker {
  /* rose darkened for small text on cream */
  color: var(--rose-ink, #b23e4b);
  font-weight: 800;
  margin: 0;
}

.album-head h1 {
  margin: 4px 0 0;
  font-weight: 900;
  font-size: clamp(1.35rem, 2.4vw, 2rem);
  letter-spacing: -0.03em;
  line-height: 1.15;
}

.album-lede {
  margin: 8px 0 0;
  color: var(--muted, #5e564e);
  font-size: 0.98rem;
  line-height: 1.5;
  max-width: 52ch;
  font-weight: 500;
}

.album-tabs {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: nowrap;
  overflow-x: auto;
  padding: 4px 0 16px;
  margin: 0 0 16px;
  border-bottom: 1px solid var(--line, rgba(22, 19, 16, 0.11));
  scrollbar-width: none;

  &::-webkit-scrollbar {
    display: none;
  }
}

.album-tab {
  flex: 0 0 auto;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 16px;
  border-radius: 999px;
  font-weight: 700;
  font-size: 0.92rem;
  color: var(--muted, #5e564e);
  background: transparent;
  border: 1.5px solid transparent;
  white-space: nowrap;
  text-decoration: none;
  transition: background 0.15s ease, color 0.15s ease;

  &:hover {
    color: var(--ink, #161310);
    background: rgba(22, 19, 16, 0.06);
  }

  &:focus-visible {
    outline: 2px solid var(--ink, #161310);
    outline-offset: 2px;
  }

  &.on {
    background: var(--deep, #12100e);
    color: #fff;
  }

  &.on:hover {
    background: #2a2521;
    color: #fff;
  }
}

/* the app has a global `* { color }` reset, so tab labels must inherit explicitly */
.album-tab .tab-label-full,
.album-tab .tab-label-short {
  color: inherit;
}

.tab-badge {
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 999px;
  background: #9a3036;
  color: #fff;
  font-size: 10px;
  font-weight: 800;
  display: grid;
  place-items: center;
}

.album-tab.on .tab-badge {
  background: #fff;
  color: #9a3036;
}

.tab-label-short {
  display: none;
}

@media (max-width: 900px) {
  .album-head {
    margin-bottom: 8px;
  }

  .album-head h1 {
    font-size: 1.35rem;
  }

  .album-lede {
    font-size: 0.88rem;
    margin-top: 4px;
  }

  .album-tabs {
    flex-wrap: wrap;
    overflow: visible;
    gap: 6px;
    padding: 2px 0 10px;
    margin-bottom: 12px;
  }

  .album-tab {
    padding: 7px 12px;
    font-size: 0.86rem;
  }

  .tab-label-full {
    display: none;
  }

  .tab-label-short {
    display: inline;
  }
}
</style>
