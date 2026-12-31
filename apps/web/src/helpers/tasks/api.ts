import axios from "axios";
import type { AiSuggestion, EventTask, TasksStateResponse, TaskVendorSummary } from "./types";

function unwrap<T>(res: { data: { data?: T; status?: boolean } }): T {
  return (res.data?.data ?? res.data) as T;
}

const base = (eventId: number) => "events/" + eventId + "/tasks";

export const tasksApi = {
  list: (eventId: number) =>
    axios.get(base(eventId)).then((r) => unwrap<TasksStateResponse>(r)),
  create: (eventId: number, payload: Record<string, unknown>) =>
    axios.post(base(eventId), payload).then((r) => unwrap<EventTask>(r)),
  update: (eventId: number, taskId: number, payload: Record<string, unknown>) =>
    axios.put(base(eventId) + "/" + taskId, payload).then((r) => unwrap<EventTask>(r)),
  destroy: (eventId: number, taskId: number) =>
    axios.delete(base(eventId) + "/" + taskId).then((r) => unwrap<{ deleted: boolean }>(r)),
  setStatus: (eventId: number, taskId: number, status: string) =>
    axios
      .post(base(eventId) + "/" + taskId + "/status", { status })
      .then((r) => unwrap<EventTask>(r)),
  applyTemplate: (eventId: number) =>
    axios.post(base(eventId) + "/apply-template").then((r) => unwrap(r)),
  restore: (eventId: number, templateItemId: number) =>
    axios
      .post(base(eventId) + "/restore", { template_item_id: templateItemId })
      .then((r) => unwrap(r)),
  vendorSummary: (eventId: number) =>
    axios.get(base(eventId) + "/vendor-summary").then((r) => unwrap<TaskVendorSummary>(r)),
  aiSuggest: (eventId: number, rescue = false) =>
    axios
      .post(base(eventId) + "/ai/suggest", { rescue })
      .then((r) => unwrap<{ suggestions: AiSuggestion[]; rescue: boolean }>(r)),
  aiAdd: (eventId: number, suggestion: AiSuggestion) =>
    axios
      .post(base(eventId) + "/ai/add", { suggestion })
      .then((r) => unwrap<EventTask>(r)),
};
