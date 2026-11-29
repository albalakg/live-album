<template>
  <div class="event-hub-public" :class="{ 'is-std': isStd }">
    <LandingLoadingSkeleton v-if="status === 'loading'" />
    <LandingNotFoundState v-else-if="status === 'not_found'" />
    <LandingErrorState v-else-if="status === 'error'" @retry="load" />
    <SaveTheDatePage
      v-else-if="status === 'ready' && stdCfg"
      :cfg="stdCfg"
      :state="stdState"
      :still="stdStill"
    />
    <LandingRenderer
      v-else-if="status === 'ready' && normalized"
      :template-id="normalized.templateId"
      :hub-config="normalized.hubConfig"
      :event-meta="normalized.eventMeta"
      :cover-image="normalized.coverResolved"
      mode="public"
    />
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, onBeforeUnmount, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { getPublicHub } from "@/api/eventHub";
import LandingRenderer from "@/components/landing/LandingRenderer.vue";
import LandingLoadingSkeleton from "@/components/landing/LandingLoadingSkeleton.vue";
import LandingNotFoundState from "@/components/landing/LandingNotFoundState.vue";
import LandingErrorState from "@/components/landing/LandingErrorState.vue";
import SaveTheDatePage from "@/components/save-the-date/SaveTheDatePage.vue";
import { toStdCfg } from "@/components/save-the-date/saveTheDateModel";
import type { StdCfg } from "@/components/save-the-date/saveTheDateCatalog";
import {
  normalizePublicHub,
  type NormalizedPublicHub,
} from "@/components/landing/publicHubNormalize";
import { trackEvent } from "@/helpers/deviceAnalytics";
import {
  useWebMCPTools,
  type WebMCPToolDefinition,
} from "@/composables/useWebMCPTool";

export default defineComponent({
  name: "EventHubPublicView",
  components: {
    LandingRenderer,
    LandingLoadingSkeleton,
    LandingNotFoundState,
    LandingErrorState,
    SaveTheDatePage,
  },
  setup() {
    const route = useRoute();
    const status = ref<"loading" | "ready" | "not_found" | "error">("loading");
    const normalized = ref<NormalizedPublicHub | null>(null);
    const stdCfg = ref<StdCfg | null>(null);

    const slug = computed(() => String(route.params.slug || "").trim());
    const isStd = computed(() => status.value === "ready" && !!stdCfg.value);
    const stdStill = computed(() => String(route.query.shot || "") === "1" || String(route.query.shot || "") === "true");
    const stdState = computed(() => String(route.query.state || ""));
    const agentReady = computed(
      () => status.value === "ready" && Boolean(normalized.value)
    );

    const webmcpTools = computed((): WebMCPToolDefinition[] => {
      const n = normalized.value;
      if (!n) return [];
      const hero = n.hubConfig.blocks.find((b) => b.type === "HERO_COUNTDOWN");
      const enabledSections = n.hubConfig.blocks
        .filter((b) => b.enabled !== false)
        .map((b) => b.type);
      return [
        {
          name: "get_event_landing_info",
          description:
            "Returns public event landing details: title, date, venue, enabled sections, and guest upload/gallery/trivia URLs when available.",
          inputSchema: { type: "object", properties: {} },
          annotations: {
            readOnlyHint: true,
            untrustedContentHint: true,
          },
          execute: async () => ({
            slug: n.eventMeta.slug || slug.value,
            event_name:
              n.eventMeta.event_name ||
              String(hero?.data?.title || ""),
            event_path: n.eventMeta.event_path || null,
            event_date: hero?.data?.event_date ?? null,
            venue: hero?.data?.venue ?? null,
            city: hero?.data?.city ?? null,
            template_id: n.templateId,
            sections: enabledSections,
            upload_url: n.eventMeta.upload_url || null,
            album_url: n.eventMeta.album_url || null,
            trivia_url: n.eventMeta.trivia_url || null,
          }),
        },
      ];
    });

    useWebMCPTools(webmcpTools, agentReady);

    let prevTitle = "";
    let prevLang = "";
    let prevDir = "";
    let metaDescEl: HTMLMetaElement | null = null;
    let createdMeta = false;

    function trimText(s: string, max = 160): string {
      const t = s.replace(/\s+/g, " ").trim();
      if (t.length <= max) return t;
      return `${t.slice(0, max - 1).trim()}…`;
    }

    function applyMeta(n: NormalizedPublicHub) {
      prevTitle = document.title;
      prevLang = document.documentElement.getAttribute("lang") || "";
      prevDir = document.documentElement.getAttribute("dir") || "";

      const title =
        n.eventMeta.event_name ||
        String(n.hubConfig.blocks.find((b) => b.type === "HERO_COUNTDOWN")?.data?.title || "אירוע");
      document.title = `${title} · SnapShare`;
      document.documentElement.setAttribute("lang", "he");
      document.documentElement.setAttribute("dir", "rtl");

      const welcome = String(
        n.hubConfig.blocks.find((b) => b.type === "HERO_COUNTDOWN")?.data?.welcome || ""
      );
      const desc = trimText(welcome || `${title} ב־SnapShare`);
      metaDescEl = document.querySelector('meta[name="description"]');
      if (!metaDescEl) {
        metaDescEl = document.createElement("meta");
        metaDescEl.setAttribute("name", "description");
        document.head.appendChild(metaDescEl);
        createdMeta = true;
      }
      metaDescEl.setAttribute("data-landing-prev", metaDescEl.getAttribute("content") || "");
      metaDescEl.setAttribute("content", desc);
    }

    function restoreMeta() {
      if (prevTitle) document.title = prevTitle;
      if (prevLang) document.documentElement.setAttribute("lang", prevLang);
      else document.documentElement.removeAttribute("lang");
      if (prevDir) document.documentElement.setAttribute("dir", prevDir);
      else document.documentElement.removeAttribute("dir");
      if (metaDescEl) {
        const prev = metaDescEl.getAttribute("data-landing-prev");
        metaDescEl.removeAttribute("data-landing-prev");
        if (createdMeta) {
          metaDescEl.remove();
        } else if (prev != null) {
          metaDescEl.setAttribute("content", prev);
        }
      }
      metaDescEl = null;
      createdMeta = false;
    }

    async function load() {
      restoreMeta();
      const s = slug.value;
      status.value = "loading";
      normalized.value = null;
      stdCfg.value = null;
      if (!s) {
        status.value = "not_found";
        return;
      }
      const result = await getPublicHub(s);
      if (!result.ok) {
        if (result.kind === "not_found") {
          status.value = "not_found";
          return;
        }
        console.error("[EventHubPublicView] public hub fetch failed", result.error);
        status.value = "error";
        return;
      }
      try {
        if (result.data.presentation === "save_the_date" && result.data.save_the_date) {
          stdCfg.value = toStdCfg(result.data.save_the_date, s);
          status.value = "ready";
          return;
        }
        const n = normalizePublicHub(result.data, s);
        normalized.value = n;
        status.value = "ready";
        applyMeta(n);
        const eventPath =
          result.data.event_path ||
          result.data.integrations?.gallery_path ||
          n.eventMeta.event_path ||
          "";
        if (eventPath) {
          trackEvent(String(eventPath), "landing_view");
        }
      } catch (err) {
        console.error("[EventHubPublicView] normalize failed", err);
        status.value = "error";
      }
    }

    watch(slug, () => load(), { immediate: true });

    onBeforeUnmount(() => {
      restoreMeta();
    });

    return { status, normalized, stdCfg, isStd, stdState, stdStill, load };
  },
});
</script>

<style scoped>
.event-hub-public {
  min-height: 100vh;
  width: 100%;
  overflow-x: clip;
}
.event-hub-public.is-std {
  min-height: 0;
  height: 100%;
  height: 100dvh;
  overflow: hidden;
  position: fixed;
  inset: 0;
}
</style>
