/**
 * Event AI assistant state. Memory only (nothing in localStorage / sessionStorage): a refresh opens a fresh chat
 * with the insight cards, and earlier chats come back from the server through the history list.
 */
import type { ActionContext } from "vuex";
import { assistantApi, assistantError } from "@/helpers/assistant/api";
import type {
  ActionBlock,
  AssistantInsight,
  AssistantMessage,
  AssistantQuota,
  AssistantThread,
  BootstrapResponse,
} from "@/helpers/assistant/types";

export interface AssistantState {
  open: boolean;
  eventId: number;
  page: string;
  booted: boolean;
  booting: boolean;
  enabled: boolean;
  insights: AssistantInsight[];
  suggestions: string[];
  recent: AssistantThread[];
  quota: AssistantQuota | null;
  threadId: number | null;
  threadTitle: string;
  messages: AssistantMessage[];
  sending: boolean;
  loadingThread: boolean;
  error: string | null;
  /** 429 from the server: the quota card replaces the composer hint */
  limit: { message: string; resets_at?: string; limit?: string } | null;
  view: "chat" | "history";
}

type Ctx = ActionContext<AssistantState, unknown>;

let seq = 0;
const clientId = () => `c${Date.now().toString(36)}${(seq++).toString(36)}${Math.random().toString(36).slice(2, 6)}`;

const fresh = (): AssistantState => ({
  open: false,
  eventId: 0,
  page: "overview",
  booted: false,
  booting: false,
  enabled: true,
  insights: [],
  suggestions: [],
  recent: [],
  quota: null,
  threadId: null,
  threadTitle: "",
  messages: [],
  sending: false,
  loadingThread: false,
  error: null,
  limit: null,
  view: "chat",
});

const AssistantModule = {
  namespaced: true,

  state: fresh,

  getters: {
    isFresh: (s: AssistantState): boolean => s.messages.length === 0,
  },

  mutations: {
    SET_OPEN(s: AssistantState, open: boolean) {
      s.open = open;
    },
    SET_PAGE(s: AssistantState, page: string) {
      s.page = page;
    },
    SET_VIEW(s: AssistantState, view: "chat" | "history") {
      s.view = view;
    },
    RESET_EVENT(s: AssistantState, eventId: number) {
      Object.assign(s, fresh(), { eventId, open: s.open, page: s.page });
    },
    BOOTING(s: AssistantState, v: boolean) {
      s.booting = v;
    },
    BOOTED(s: AssistantState, b: BootstrapResponse) {
      s.booted = true;
      s.enabled = b.enabled;
      s.insights = b.insights;
      s.suggestions = b.suggestions;
      s.recent = b.threads;
      s.quota = b.quota;
    },
    DISABLED(s: AssistantState) {
      s.booted = true;
      s.enabled = false;
    },
    SET_ERROR(s: AssistantState, e: string | null) {
      s.error = e;
    },
    SET_LIMIT(s: AssistantState, l: AssistantState["limit"]) {
      s.limit = l;
    },
    NEW_CHAT(s: AssistantState) {
      s.threadId = null;
      s.threadTitle = "";
      s.messages = [];
      s.error = null;
      s.view = "chat";
    },
    SET_THREAD(s: AssistantState, p: { thread: AssistantThread; messages: AssistantMessage[] }) {
      s.threadId = p.thread.id;
      s.threadTitle = p.thread.title;
      s.messages = p.messages;
      s.view = "chat";
    },
    LOADING_THREAD(s: AssistantState, v: boolean) {
      s.loadingThread = v;
    },
    PUSH(s: AssistantState, m: AssistantMessage) {
      s.messages.push(m);
    },
    REPLACE_PENDING(s: AssistantState, p: { tempId: number; messages: AssistantMessage[] }) {
      const i = s.messages.findIndex((m) => m.id === p.tempId);
      if (i >= 0) s.messages.splice(i, 1, ...p.messages);
      else s.messages.push(...p.messages);
    },
    DROP(s: AssistantState, id: number) {
      s.messages = s.messages.filter((m) => m.id !== id);
    },
    SENDING(s: AssistantState, v: boolean) {
      s.sending = v;
    },
    QUOTA(s: AssistantState, q: AssistantQuota) {
      s.quota = q;
    },
    UPSERT_RECENT(s: AssistantState, t: AssistantThread) {
      s.recent = [t, ...s.recent.filter((x) => x.id !== t.id)].slice(0, 5);
      if (s.threadId === t.id) s.threadTitle = t.title;
    },
    REMOVE_RECENT(s: AssistantState, id: number) {
      s.recent = s.recent.filter((x) => x.id !== id);
    },
    UPDATE_ACTION(s: AssistantState, a: ActionBlock) {
      s.messages.forEach((m) => {
        m.blocks = m.blocks.map((b) => (b.type === "action" && b.action_id === a.action_id ? a : b));
      });
    },
    DISMISS_INSIGHT(s: AssistantState, key: string) {
      s.insights = s.insights.filter((i) => i.key !== key);
    },
  },

  actions: {
    async boot({ state, commit }: Ctx, p: { eventId: number; page: string; force?: boolean }) {
      if (state.eventId !== p.eventId) commit("RESET_EVENT", p.eventId);
      commit("SET_PAGE", p.page);
      if ((state.booted && !p.force) || state.booting) return;
      commit("BOOTING", true);
      try {
        commit("BOOTED", await assistantApi.bootstrap(p.eventId, p.page));
        commit("SET_ERROR", null);
      } catch (err) {
        const e = assistantError(err, "לא הצלחנו לטעון את ליאור");
        if (e.status === 503 || e.status === 404) commit("DISABLED");
        else commit("SET_ERROR", e.message);
      } finally {
        commit("BOOTING", false);
      }
    },

    newChat({ commit, dispatch, state }: Ctx) {
      commit("NEW_CHAT");
      commit("SET_LIMIT", null);
      // fresh insights for the new chat (numbers may have changed since the drawer opened)
      return dispatch("boot", { eventId: state.eventId, page: state.page, force: true });
    },

    async openThread({ state, commit }: Ctx, threadId: number) {
      commit("LOADING_THREAD", true);
      try {
        commit("SET_THREAD", await assistantApi.thread(state.eventId, threadId));
        commit("SET_ERROR", null);
      } catch (err) {
        commit("SET_ERROR", assistantError(err, "לא הצלחנו לפתוח את השיחה").message);
      } finally {
        commit("LOADING_THREAD", false);
      }
    },

    async send({ state, commit }: Ctx, text: string): Promise<boolean> {
      const t = text.trim();
      if (!t || state.sending) return false;
      commit("SENDING", true);
      commit("SET_ERROR", null);
      const tempId = -Date.now();
      commit("PUSH", { id: tempId, role: "user", content: t, blocks: [], free: false, created_at: null, pending: true });
      try {
        let threadId = state.threadId;
        if (!threadId) {
          const created = await assistantApi.createThread(state.eventId, state.page);
          threadId = created.thread.id;
          commit("SET_THREAD", { thread: created.thread, messages: state.messages });
        }
        const res = await assistantApi.send(state.eventId, threadId, t, state.page, clientId());
        commit("REPLACE_PENDING", { tempId, messages: res.messages });
        commit("QUOTA", res.quota);
        commit("UPSERT_RECENT", res.thread);
        commit("SET_LIMIT", null);
        return true;
      } catch (err) {
        commit("DROP", tempId);
        const e = assistantError(err, "סליחה, לא הצלחתי לענות כרגע. נסו שוב בעוד רגע");
        if (e.status === 429) {
          commit("SET_LIMIT", { message: e.message, resets_at: e.data.resets_at as string | undefined, limit: e.data.limit as string | undefined });
        } else {
          commit("SET_ERROR", e.message);
        }
        return false;
      } finally {
        commit("SENDING", false);
      }
    },

    async rename({ state, commit }: Ctx, p: { id: number; title: string }) {
      const res = await assistantApi.rename(state.eventId, p.id, p.title);
      commit("UPSERT_RECENT", res.thread);
      return res.thread;
    },

    async remove({ state, commit }: Ctx, id: number) {
      await assistantApi.remove(state.eventId, id);
      commit("REMOVE_RECENT", id);
      if (state.threadId === id) commit("NEW_CHAT");
    },

    async dismissInsight({ state, commit }: Ctx, key: string) {
      commit("DISMISS_INSIGHT", key);
      try {
        await assistantApi.dismissInsight(state.eventId, key);
      } catch {
        /* already hidden locally; it comes back on the next refresh if the server did not store it */
      }
    },
  },
};

export default AssistantModule;
