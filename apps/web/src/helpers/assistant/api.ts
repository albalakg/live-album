import axios from "axios";
import type { BootstrapResponse, ConfirmResponse, ThreadResponse, TurnResponse, ActionBlock, AssistantThread } from "./types";

function unwrap<T>(res: { data: { data?: T; status?: boolean } }): T {
  return (res.data?.data ?? res.data) as T;
}

const base = (eventId: number) => `events/${eventId}/assistant`;

export const assistantApi = {
  bootstrap: (eventId: number, page: string) =>
    axios.get(`${base(eventId)}/bootstrap`, { params: { page } }).then((r) => unwrap<BootstrapResponse>(r)),

  threads: (eventId: number, q?: string) =>
    axios.get(`${base(eventId)}/threads`, { params: q ? { q } : {} }).then((r) => unwrap<{ threads: AssistantThread[] }>(r)),

  createThread: (eventId: number, page: string) =>
    axios.post(`${base(eventId)}/threads`, { page }).then((r) => unwrap<ThreadResponse>(r)),

  thread: (eventId: number, threadId: number) =>
    axios.get(`${base(eventId)}/threads/${threadId}`).then((r) => unwrap<ThreadResponse>(r)),

  rename: (eventId: number, threadId: number, title: string) =>
    axios.patch(`${base(eventId)}/threads/${threadId}`, { title }).then((r) => unwrap<{ thread: AssistantThread }>(r)),

  remove: (eventId: number, threadId: number) =>
    axios.delete(`${base(eventId)}/threads/${threadId}`).then((r) => unwrap<{ deleted: number }>(r)),

  send: (eventId: number, threadId: number, text: string, page: string, clientMsgId: string) =>
    axios
      .post(`${base(eventId)}/threads/${threadId}/messages`, { text, page, client_msg_id: clientMsgId })
      .then((r) => unwrap<TurnResponse>(r)),

  confirm: (eventId: number, actionId: string, edits: Record<string, unknown>) =>
    axios.post(`${base(eventId)}/actions/${actionId}/confirm`, { edits }).then((r) => unwrap<ConfirmResponse>(r)),

  reject: (eventId: number, actionId: string) =>
    axios.post(`${base(eventId)}/actions/${actionId}/reject`).then((r) => unwrap<{ action: ActionBlock }>(r)),

  dismissInsight: (eventId: number, key: string) =>
    axios.post(`${base(eventId)}/insights/${key}/dismiss`).then((r) => unwrap<{ dismissed: string }>(r)),
};

/** Server message for a failed request (Hebrew from the API), or a generic fallback. */
export function assistantError(err: unknown, fallback = "משהו השתבש. נסו שוב"): { message: string; status: number; data: Record<string, unknown> } {
  const e = err as { response?: { status?: number; data?: { message?: string; data?: Record<string, unknown> } } };
  const status = e?.response?.status || 0;
  const msg = e?.response?.data?.message;
  const hebrew = typeof msg === "string" && /[\u0590-\u05FF]/.test(msg);
  return { message: hebrew ? (msg as string) : fallback, status, data: e?.response?.data?.data || {} };
}
