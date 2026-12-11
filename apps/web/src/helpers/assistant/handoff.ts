/**
 * Assistant → messaging screen hand-off of a confirmed message DRAFT. Memory only (no localStorage / sessionStorage):
 * the draft lives until the messaging screen takes it once, or until a refresh. Nothing is ever sent from here.
 */
export type ComposerAudience = "all" | "pending" | "coming" | "declined";

export interface AssistantDraft {
  eventId: number;
  text: string;
  audience: ComposerAudience;
  at: number;
}

let draft: AssistantDraft | null = null;
const MAX_AGE_MS = 10 * 60 * 1000;

const AUDIENCES: ComposerAudience[] = ["all", "pending", "coming", "declined"];

export function normalizeAudience(a: string | undefined | null): ComposerAudience {
  return (AUDIENCES as string[]).includes(String(a)) ? (a as ComposerAudience) : "pending";
}

export function setAssistantDraft(eventId: number, text: string, audience: string): void {
  draft = { eventId, text, audience: normalizeAudience(audience), at: Date.now() };
}

/** One-time read for this event (a stale or foreign draft is dropped). */
export function takeAssistantDraft(eventId: number): AssistantDraft | null {
  const d = draft;
  draft = null;
  if (!d || d.eventId !== eventId || Date.now() - d.at > MAX_AGE_MS) return null;
  return d;
}

/** Route that opens the free-message composer with the draft. */
export const ASSISTANT_COMPOSE_ROUTE = { path: "/event/messages/plan", query: { sheet: "compose", key: "custom_manual", from: "assistant" } };
