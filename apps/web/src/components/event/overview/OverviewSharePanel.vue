<template>
  <section class="ov2-card" aria-labelledby="ov2-share-title">
    <div class="ov2-card__head"><h2 id="ov2-share-title">קישורי שיתוף</h2></div>
    <div class="ov2-share">
      <div v-for="link in links" :key="link.path" class="ov2-share__row">
        <div class="ov2-share__meta">
          <strong>{{ link.label }}</strong>
          <small dir="ltr">{{ origin }}{{ link.path }}</small>
        </div>
        <CopyLinkButton :text="origin + link.path" />
      </div>
    </div>
  </section>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import CopyLinkButton from "@/components/ui/CopyLinkButton.vue";

export default defineComponent({
  name: "OverviewSharePanel",
  components: { CopyLinkButton },
  props: {
    origin: { type: String, required: true },
    links: {
      type: Array as PropType<Array<{ label: string; path: string }>>,
      required: true,
    },
  },
});
</script>

<style lang="scss" scoped>
.ov2-card {
  background: #fffcfa;
  border: 1px solid rgba(22, 19, 16, 0.05);
  border-radius: 22px;
  box-shadow: 0 6px 20px rgba(18, 16, 14, 0.06);
  padding: 20px 22px;
  min-width: 0;
}
.ov2-card__head {
  margin-bottom: 14px;
}
.ov2-card__head h2 {
  margin: 0;
  font-size: 1.08rem;
  font-weight: 900;
  color: #161310;
}
.ov2-share {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.ov2-share__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 10px 12px;
  border-radius: 14px;
  background: #f8f3eb;
  min-width: 0;
}
.ov2-share__meta {
  min-width: 0;
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.ov2-share__meta strong {
  font-size: 0.88rem;
  color: #161310;
  white-space: nowrap;
}
.ov2-share__meta small {
  color: #5e564e;
  font-size: 0.76rem;
  direction: ltr;
  text-align: left;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  min-width: 0;
}
.ov2-share__row :deep(.copy-link-btn) {
  color: #161310;
}
@media (max-width: 600px) {
  .ov2-card {
    padding: 16px 14px;
    border-radius: 18px;
  }
  .ov2-share__meta {
    flex-direction: column;
    align-items: stretch;
    gap: 2px;
  }
  .ov2-share__meta small {
    text-align: right;
  }
}
</style>
