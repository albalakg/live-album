<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="etm-backdrop"
      role="dialog"
      aria-modal="true"
      aria-labelledby="etm-title"
      dir="rtl"
      @click.self="$emit('close')"
    >
      <div class="etm-sheet">
        <header class="etm-head">
          <div>
            <h2 id="etm-title">עריכת הכלים בתפריט</h2>
            <p class="etm-sub">
              בחרו אילו כלים להציג בתפריט האירוע. הסרת כלי רק מסתירה אותו מהתפריט ולא מוחקת שום מידע.
            </p>
          </div>
          <button
            type="button"
            class="etm-close"
            aria-label="סגירה"
            @click="$emit('close')"
          >
            ×
          </button>
        </header>

        <div class="etm-quick">
          <button type="button" class="etm-qbtn" @click="applyRecommended">
            ברירת מחדל מומלצת
          </button>
          <button type="button" class="etm-qbtn" @click="selectAll">
            הצג את כל הכלים
          </button>
          <span class="etm-count">{{ draft.length }} מתוך {{ availableTools.length }} כלים מוצגים</span>
        </div>

        <div class="etm-grid">
          <label
            v-for="tool in availableTools"
            :key="tool.id"
            class="etm-item"
            :class="{ 'is-checked': isChecked(tool.id) }"
          >
            <input
              type="checkbox"
              :checked="isChecked(tool.id)"
              @change="toggle(tool.id)"
            />
            <span class="etm-box" aria-hidden="true">
              <svg v-if="isChecked(tool.id)" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                <path d="M5 12l5 5 9-10" />
              </svg>
            </span>
            <span class="etm-body">
              <span class="etm-row">
                <strong>{{ tool.name }}</strong>
                <em v-if="isRecommended(tool.id)" class="etm-reco">מומלץ</em>
              </span>
              <small>{{ tool.desc }}</small>
            </span>
          </label>
        </div>

        <div class="etm-foot">
          <button type="button" class="etm-btn etm-btn--ghost" @click="$emit('close')">
            ביטול
          </button>
          <button type="button" class="etm-btn etm-btn--primary" @click="save">
            שמירת התפריט
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script lang="ts">
import { defineComponent, type PropType } from "vue";
import {
  getAvailableEventTools,
  getRecommendedTools,
  type EventToolDefinition,
  type EventToolId,
} from "@/helpers/eventTools";

export default defineComponent({
  name: "EventToolsModal",

  props: {
    open: { type: Boolean, default: false },
    eventType: { type: String, default: "" },
    selectedTools: {
      type: Array as PropType<EventToolId[] | null>,
      default: null,
    },
  },

  emits: ["close", "save"],

  data() {
    return {
      draft: [] as EventToolId[],
    };
  },

  computed: {
    availableTools(): EventToolDefinition[] {
      return getAvailableEventTools();
    },
    recommendedSet(): Set<EventToolId> {
      return new Set(getRecommendedTools(this.eventType));
    },
  },

  watch: {
    open: {
      immediate: true,
      handler(val: boolean) {
        if (val) {
          this.draft = this.selectedTools
            ? [...this.selectedTools]
            : this.availableTools.map((t) => t.id);
        }
      },
    },
  },

  methods: {
    isChecked(id: EventToolId): boolean {
      return this.draft.includes(id);
    },
    isRecommended(id: EventToolId): boolean {
      return this.recommendedSet.has(id);
    },
    toggle(id: EventToolId) {
      if (this.draft.includes(id)) {
        this.draft = this.draft.filter((item) => item !== id);
      } else {
        this.draft = [...this.draft, id];
      }
    },
    applyRecommended() {
      this.draft = [...getRecommendedTools(this.eventType)];
    },
    selectAll() {
      this.draft = this.availableTools.map((t) => t.id);
    },
    save() {
      this.$emit("save", [...this.draft]);
      this.$emit("close");
    },
  },
});
</script>

<style lang="scss" scoped>
.etm-backdrop {
  position: fixed;
  inset: 0;
  z-index: 1200;
  background: rgba(18, 16, 14, 0.56);
  display: grid;
  place-items: center;
  padding: 18px;
}

.etm-sheet {
  width: min(720px, 100%);
  max-height: min(86vh, 760px);
  background: #fffcfa;
  color: #161310;
  border-radius: 26px;
  box-shadow: 0 24px 60px rgba(18, 16, 14, 0.28);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.etm-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 22px 24px 14px;
  border-bottom: 1px solid rgba(22, 19, 16, 0.1);
}

.etm-head h2 {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 900;
  color: #161310;
}

.etm-sub {
  margin: 6px 0 0;
  font-size: 0.9rem;
  color: #5b534b;
}

.etm-close {
  border: 1px solid rgba(22, 19, 16, 0.16);
  background: #f3eee6;
  color: #161310;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  font-size: 1.3rem;
  line-height: 1;
  cursor: pointer;
  flex: none;
}

.etm-close:hover {
  background: #161310;
  color: #f7f1e8;
}

.etm-quick {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  padding: 12px 24px;
  background: #f7f3ec;
  border-bottom: 1px solid rgba(22, 19, 16, 0.08);
}

.etm-qbtn {
  border: 1px solid rgba(22, 19, 16, 0.18);
  background: #fff;
  color: #161310;
  border-radius: 999px;
  padding: 6px 13px;
  font-size: 0.83rem;
  font-weight: 700;
  cursor: pointer;
}

.etm-qbtn:hover {
  background: #161310;
  color: #f7f1e8;
}

.etm-count {
  margin-inline-start: auto;
  font-size: 0.83rem;
  font-weight: 700;
  color: #5b534b;
}

.etm-grid {
  padding: 16px 24px;
  overflow-y: auto;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.etm-item {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border-radius: 16px;
  border: 1.5px solid rgba(22, 19, 16, 0.14);
  background: #fff;
  cursor: pointer;
  transition: border-color 0.15s ease, background 0.15s ease;
}

.etm-item input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}

.etm-item.is-checked {
  border-color: #161310;
  background: #faf6ef;
}

.etm-box {
  width: 22px;
  height: 22px;
  border-radius: 7px;
  border: 1.8px solid rgba(22, 19, 16, 0.35);
  background: #fff;
  color: #fff;
  display: grid;
  place-items: center;
  flex: none;
  margin-top: 2px;
}

.etm-item.is-checked .etm-box {
  background: #161310;
  border-color: #161310;
  color: #f7f1e8;
}

.etm-item.is-checked .etm-box svg {
  color: #f7f1e8;
}

.etm-body {
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
}

.etm-row {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.etm-row strong {
  font-size: 0.94rem;
  color: #161310;
}

.etm-reco {
  font-style: normal;
  font-size: 0.72rem;
  font-weight: 800;
  background: #f1e4cc;
  color: #5b3e11;
  padding: 2px 8px;
  border-radius: 999px;
}

.etm-body small {
  font-size: 0.81rem;
  color: #5b534b;
  line-height: 1.4;
}

.etm-foot {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  padding: 14px 24px 18px;
  border-top: 1px solid rgba(22, 19, 16, 0.1);
}

.etm-btn {
  border-radius: 999px;
  padding: 10px 20px;
  font-weight: 800;
  font-size: 0.92rem;
  cursor: pointer;
  border: 1px solid transparent;
}

.etm-btn--ghost {
  background: #f3eee6;
  color: #161310;
}

.etm-btn--ghost:hover {
  background: #e6dfd4;
}

.etm-btn--primary {
  background: #161310;
  color: #f7f1e8;
}

.etm-btn--primary:hover {
  background: #2c2621;
}

@media (max-width: 640px) {
  .etm-grid {
    grid-template-columns: 1fr;
  }
}
</style>
