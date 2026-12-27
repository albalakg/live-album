<template>
  <div class="gs-ui tasks-page">
    <header class="page-top">
      <div>
        <h1>משימות</h1>
        <p class="lede">
          {{ state?.event?.name || "האירוע" }}
          <span v-if="eventDateLabel"> · {{ eventDateLabel }}</span>
        </p>
      </div>
      <div class="top-actions">
        <button class="gs-btn" type="button" @click="openDate = true">שינוי תאריך</button>
        <button class="gs-btn" type="button" :disabled="aiLoading" @click="openAi(false)">הצעות חכמות</button>
        <button class="gs-btn" type="button" @click="applyTemplate">טען תבנית</button>
        <button class="gs-btn gs-btn-deep" type="button" @click="openDrawer(null)">+ משימה</button>
      </div>
    </header>

    <section v-if="stats" class="stats" aria-label="סיכום">
      <div class="stat gs-card"><strong>{{ stats.done }}/{{ stats.total }}</strong><span>הושלמו</span></div>
      <div class="stat gs-card"><strong>{{ stats.open }}</strong><span>פתוחות</span></div>
      <div class="stat gs-card"><strong class="warn">{{ stats.late }}</strong><span>באיחור</span></div>
      <div class="stat gs-card"><strong>{{ stats.next_7_days }}</strong><span>ב־7 הימים</span></div>
      <div class="stat gs-card"><strong>₪{{ (stats.est_cost_open || 0).toLocaleString("he-IL") }}</strong><span>עלות פתוחה</span></div>
    </section>

    <div v-if="removed.length" class="tplbar gs-card">
      <span>{{ removed.length }} משימות מתבנית הוסרו</span>
      <button class="gs-btn gs-btn-sm" type="button" @click="restoreOne">שחזור אחרונה</button>
    </div>

    <section class="toolbar" aria-label="תצוגה וסינון">
      <div class="seg" role="tablist">
        <button
          v-for="v in views"
          :key="v.id"
          type="button"
          role="tab"
          :aria-selected="view === v.id"
          :class="{ on: view === v.id }"
          @click="view = v.id"
        >
          {{ v.label }}
        </button>
      </div>
      <input v-model="query" class="gs-input search" type="search" placeholder="חיפוש משימה" aria-label="חיפוש" />
      <select v-model="catFilter" class="gs-select" aria-label="קטגוריה">
        <option value="">כל הקטגוריות</option>
        <option v-for="c in categories" :key="c" :value="c">{{ categoryLabel(c) }}</option>
      </select>
      <select v-model="stFilter" class="gs-select" aria-label="סטטוס">
        <option value="all">הכל</option>
        <option value="open">פתוחות</option>
        <option value="late">באיחור</option>
        <option value="done">הושלמו</option>
      </select>
    </section>

    <div v-if="loading" class="loading">טוען משימות…</div>
    <template v-else>
      <TaskTimeline
        v-if="view === 'timeline'"
        :tasks="filtered"
        :event-date="eventDate"
        @open="openDrawer"
        @toggle="toggleDone"
      />
      <TaskList
        v-else-if="view === 'list'"
        :tasks="filtered"
        @open="openDrawer"
        @toggle="toggleDone"
        @status="setStatus"
      />
      <TaskKanban
        v-else-if="view === 'kanban'"
        :tasks="filtered"
        @open="openDrawer"
        @status="setStatus"
      />
      <TaskCalendar
        v-else
        :tasks="filtered"
        :event-date="eventDate"
        @open="openDrawer"
      />
    </template>

    <TaskDrawer
      :open="drawerOpen"
      :task="editing"
      :event-date="eventDate"
      :categories="categories"
      @close="drawerOpen = false"
      @save="saveTask"
      @delete="deleteTask"
    />
    <TaskAiPanel
      :open="aiOpen"
      :rescue="aiRescue"
      :loading="aiLoading"
      :suggestions="aiSuggestions"
      :added="aiAdded"
      @close="aiOpen = false"
      @add="addAi"
    />
    <TaskDateChangeDialog
      :open="openDate"
      :current-date="eventDate"
      :tasks="tasks"
      @close="openDate = false"
      @apply="applyDate"
    />
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, onBeforeUnmount, onMounted, ref } from "vue";
import { useStore } from "vuex";
import { useRoute } from "vue-router";
import TaskTimeline from "@/components/event/tasks/TaskTimeline.vue";
import TaskList from "@/components/event/tasks/TaskList.vue";
import TaskKanban from "@/components/event/tasks/TaskKanban.vue";
import TaskCalendar from "@/components/event/tasks/TaskCalendar.vue";
import TaskDrawer from "@/components/event/tasks/TaskDrawer.vue";
import TaskAiPanel from "@/components/event/tasks/TaskAiPanel.vue";
import TaskDateChangeDialog from "@/components/event/tasks/TaskDateChangeDialog.vue";
import { tasksApi } from "@/helpers/tasks/api";
import {
  AiSuggestion,
  CATEGORY_LABELS,
  EventTask,
  TaskStats,
  TaskView,
  TasksStateResponse,
} from "@/helpers/tasks/types";
import { notify } from "@/helpers/notify";
import { ASSISTANT_DATA_EVENT } from "@/helpers/assistant/effects";

export default defineComponent({
  name: "EventTasksView",
  components: {
    TaskTimeline,
    TaskList,
    TaskKanban,
    TaskCalendar,
    TaskDrawer,
    TaskAiPanel,
    TaskDateChangeDialog,
  },
  setup() {
    const store = useStore();
    const route = useRoute();
    const loading = ref(true);
    const state = ref<TasksStateResponse | null>(null);
    const view = ref<TaskView>("timeline");
    const query = ref("");
    const catFilter = ref("");
    const stFilter = ref("all");
    const drawerOpen = ref(false);
    const editing = ref<EventTask | null>(null);
    const openDate = ref(false);
    const aiOpen = ref(false);
    const aiRescue = ref(false);
    const aiLoading = ref(false);
    const aiSuggestions = ref<AiSuggestion[]>([]);
    const aiAdded = ref(new Set<string>());

    const eventId = computed(() => store.getters["event/getEvent"]?.id as number | undefined);
    const tasks = computed(() => state.value?.tasks || []);
    const stats = computed(() => state.value?.stats as TaskStats | undefined);
    const removed = computed(() => state.value?.removed || []);
    const categories = computed(() => state.value?.categories || Object.keys(CATEGORY_LABELS));
    const eventDate = computed(() => (state.value?.event?.starts_at || "").slice(0, 10) || null);
    const eventDateLabel = computed(() => {
      if (!eventDate.value) return "";
      return new Date(eventDate.value + "T12:00:00").toLocaleDateString("he-IL", {
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric",
      });
    });

    const filtered = computed(() => {
      const q = query.value.trim();
      return tasks.value.filter((t) => {
        if (q && !(t.title.includes(q) || (t.notes || "").includes(q))) return false;
        if (catFilter.value && t.category !== catFilter.value) return false;
        if (stFilter.value === "open" && t.status === "done") return false;
        if (stFilter.value === "late" && !t.is_late) return false;
        if (stFilter.value === "done" && t.status !== "done") return false;
        return true;
      });
    });

    function recomputeStats(taskList: EventTask[]): TaskStats {
      const today = new Date();
      today.setHours(12, 0, 0, 0);
      const week = new Date(today);
      week.setDate(week.getDate() + 7);
      const open = taskList.filter((t) => t.status !== "done");
      return {
        total: taskList.length,
        done: taskList.filter((t) => t.status === "done").length,
        open: open.length,
        late: taskList.filter((t) => t.is_late).length,
        next_7_days: open.filter((t) => {
          if (!t.due_date || t.is_late) return false;
          const d = new Date(t.due_date + "T12:00:00");
          return d >= today && d <= week;
        }).length,
        est_cost_open: open.reduce((sum, t) => sum + (t.est_cost || 0), 0),
      };
    }

    function patchLocalTask(updated: EventTask) {
      if (!state.value) return;
      const tasks = state.value.tasks.map((t) => {
        if (t.id === updated.id) return { ...t, ...updated };
        if (t.depends_on?.some((d) => d.id === updated.id)) {
          return {
            ...t,
            depends_on: t.depends_on.map((d) =>
              d.id === updated.id ? { ...d, status: updated.status, title: updated.title } : d,
            ),
          };
        }
        return t;
      });
      state.value = {
        ...state.value,
        tasks,
        stats: recomputeStats(tasks),
      };
      if (editing.value?.id === updated.id) {
        editing.value = tasks.find((x) => x.id === updated.id) || editing.value;
      }
    }

    function removeLocalTask(taskId: number) {
      if (!state.value) return;
      const tasks = state.value.tasks
        .filter((t) => t.id !== taskId)
        .map((t) => ({
          ...t,
          depends_on: (t.depends_on || []).filter((d) => d.id !== taskId),
        }));
      state.value = {
        ...state.value,
        tasks,
        stats: recomputeStats(tasks),
      };
    }

    async function load() {
      if (!eventId.value) return;
      const initial = !state.value;
      if (initial) loading.value = true;
      try {
        state.value = await tasksApi.list(eventId.value);
      } catch (e: unknown) {
        notify({ type: "error", text: "לא הצלחנו לטעון משימות", duration: 4000 });
      } finally {
        if (initial) loading.value = false;
      }
    }

    function openDrawer(t: EventTask | null) {
      editing.value = t;
      drawerOpen.value = true;
    }

    async function saveTask(payload: Record<string, unknown>) {
      if (!eventId.value) return;
      try {
        if (editing.value?.id) {
          const updated = await tasksApi.update(eventId.value, editing.value.id, payload);
          patchLocalTask(updated);
        } else {
          const created = await tasksApi.create(eventId.value, payload);
          if (state.value) {
            const tasks = [...state.value.tasks, created];
            state.value = {
              ...state.value,
              tasks,
              stats: recomputeStats(tasks),
            };
          }
        }
        drawerOpen.value = false;
        notify({ type: "success", text: "המשימה נשמרה", duration: 2500 });
      } catch {
        notify({ type: "error", text: "שמירת המשימה נכשלה", duration: 4000 });
      }
    }

    async function deleteTask() {
      if (!eventId.value || !editing.value?.id) return;
      if (!window.confirm("למחוק את המשימה?")) return;
      const id = editing.value.id;
      try {
        await tasksApi.destroy(eventId.value, id);
        drawerOpen.value = false;
        editing.value = null;
        removeLocalTask(id);
      } catch {
        notify({ type: "error", text: "מחיקה נכשלה", duration: 4000 });
      }
    }

    async function setStatus(t: EventTask, status: string) {
      if (!eventId.value || t.status === status) return;
      const prev = { ...t };
      const optimistic: EventTask = {
        ...t,
        status: status as EventTask["status"],
        is_late: status === "done" ? false : t.is_late,
        completed_at: status === "done" ? t.completed_at || new Date().toISOString() : null,
      };
      patchLocalTask(optimistic);
      try {
        const updated = await tasksApi.setStatus(eventId.value, t.id, status);
        patchLocalTask(updated);
      } catch {
        patchLocalTask(prev);
        notify({ type: "error", text: "עדכון סטטוס נכשל", duration: 4000 });
      }
    }

    async function toggleDone(t: EventTask) {
      await setStatus(t, t.status === "done" ? "todo" : "done");
    }

    async function applyTemplate() {
      if (!eventId.value) return;
      try {
        await tasksApi.applyTemplate(eventId.value);
        await load();
        notify({ type: "success", text: "התבנית עודכנה", duration: 2500 });
      } catch {
        notify({ type: "error", text: "טעינת תבנית נכשלה", duration: 4000 });
      }
    }

    async function restoreOne() {
      const item = removed.value[0];
      if (!eventId.value || !item) return;
      try {
        await tasksApi.restore(eventId.value, item.template_item_id);
        await load();
      } catch {
        notify({ type: "error", text: "שחזור נכשל", duration: 4000 });
      }
    }

    async function openAi(rescue: boolean) {
      if (!eventId.value) return;
      aiRescue.value = rescue;
      aiOpen.value = true;
      aiLoading.value = true;
      aiSuggestions.value = [];
      try {
        const res = await tasksApi.aiSuggest(eventId.value, rescue);
        aiSuggestions.value = res.suggestions || [];
      } catch {
        notify({ type: "error", text: "הצעות AI לא זמינות כרגע", duration: 4000 });
        aiOpen.value = false;
      } finally {
        aiLoading.value = false;
      }
    }

    async function addAi(s: AiSuggestion) {
      if (!eventId.value) return;
      try {
        await tasksApi.aiAdd(eventId.value, s);
        const next = new Set(Array.from(aiAdded.value));
        next.add(s.title);
        aiAdded.value = next;
        await load();
      } catch {
        notify({ type: "error", text: "הוספת ההצעה נכשלה", duration: 4000 });
      }
    }

    async function applyDate(ymd: string) {
      if (!eventId.value) return;
      try {
        const res = await store.dispatch("event/update", {
          starts_at: ymd + "T18:00:00",
          name: store.getters["event/getEvent"]?.name,
        });
        if (!res) {
          notify({
            type: "error",
            text: "שינוי תאריך אפשרי כשהאירוע עדיין בהכנה, או נסו מפרטי האירוע",
            duration: 5000,
          });
          return;
        }
        openDate.value = false;
        await load();
        const late = (state.value?.stats?.late || 0) > 0;
        if (late) openAi(true);
      } catch {
        notify({
          type: "error",
          text: "שינוי תאריך נכשל",
          duration: 5000,
        });
      }
    }

    /** Deep link from the overview (?task=ID): open that task once the list is loaded. */
    async function openFromQuery() {
      const id = Number(route.query.task || 0);
      if (!id) return;
      const t = (state.value?.tasks || []).find((x) => x.id === id);
      if (t) openDrawer(t);
    }

    onMounted(async () => {
      await load();
      await openFromQuery();
    });

    /** A task confirmed in the AI assistant: reload quietly (tasks are not in the shared cache). */
    function onAssistantData(e: Event) {
      const d = (e as CustomEvent<{ resource?: string; eventId?: number }>).detail || {};
      if (d.resource === "tasks" && (!d.eventId || d.eventId === eventId.value)) load();
    }
    onMounted(() => window.addEventListener(ASSISTANT_DATA_EVENT, onAssistantData));
    onBeforeUnmount(() => window.removeEventListener(ASSISTANT_DATA_EVENT, onAssistantData));

    return {
      loading,
      state,
      view,
      views: [
        { id: "timeline" as TaskView, label: "ציר זמן" },
        { id: "list" as TaskView, label: "רשימה" },
        { id: "kanban" as TaskView, label: "קנבן" },
        { id: "calendar" as TaskView, label: "יומן" },
      ],
      query,
      catFilter,
      stFilter,
      filtered,
      tasks,
      stats,
      removed,
      categories,
      eventDate,
      eventDateLabel,
      drawerOpen,
      editing,
      openDate,
      aiOpen,
      aiRescue,
      aiLoading,
      aiSuggestions,
      aiAdded,
      categoryLabel: (c: string) => CATEGORY_LABELS[c] || c,
      openDrawer,
      saveTask,
      deleteTask,
      setStatus,
      toggleDone,
      applyTemplate,
      restoreOne,
      openAi,
      addAi,
      applyDate,
    };
  },
});
</script>

<!-- The tasks UI is built on the shared .gs-ui kit (gs-btn, gs-card, gs-input, gs-select…). That kit is a global
     stylesheet: every view that uses it MUST import it itself, otherwise a direct load / refresh of this route renders
     unstyled (it used to be bundled only into the Guests/Seating route chunks). scripts/audit-global-styles.mjs enforces this. -->
<style lang="scss">
@import "@/styles/guests-seating.scss";
</style>

<style scoped lang="scss">
.tasks-page {
  padding: 18px 20px 40px;
  max-width: var(--event-content-max, 1440px);
  margin: 0 auto;
  direction: rtl;
  background:
    radial-gradient(1200px 400px at 100% 0%, #f3ebe0 0%, transparent 60%),
    #f7f3ec;
  min-height: 100%;
}
.page-top {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 16px;
}
.page-top h1 {
  margin: 0;
  font-size: 1.6rem;
}
.lede {
  margin: 4px 0 0;
  color: #666;
}
.top-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 10px;
  margin-bottom: 14px;
}
.stat {
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.stat strong {
  font-size: 1.25rem;
}
.stat .warn {
  color: #a33;
}
.stat span {
  font-size: 0.8rem;
  color: #666;
}
.tplbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 10px 14px;
  margin-bottom: 12px;
}
.toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 14px;
  align-items: center;
}
.seg {
  display: inline-flex;
  background: #fff;
  border-radius: 10px;
  border: 1px solid rgba(0, 0, 0, 0.08);
  overflow: hidden;
}
.seg button {
  border: 0;
  background: transparent;
  padding: 8px 12px;
  cursor: pointer;
  font: inherit;
}
.seg button.on {
  background: #2c241c;
  color: #fff;
}
.search {
  width: auto; // .gs-input is width:100%; keep it flexible inside the toolbar row
  min-width: 160px;
  flex: 1;
}
.toolbar .gs-select {
  width: auto;
  min-width: 150px;
}
.loading {
  text-align: center;
  padding: 48px;
  color: #777;
}
@media (max-width: 700px) {
  .tasks-page {
    padding: 12px 12px 32px;
  }
  .top-actions {
    width: 100%;
  }
}
</style>
