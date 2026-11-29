import { onBeforeUnmount, unref, watch, type Ref } from "vue";

export interface WebMCPToolAnnotations {
  readOnlyHint?: boolean;
  untrustedContentHint?: boolean;
  consequentialHint?: boolean;
  debugging?: boolean;
}

export interface WebMCPJsonSchema {
  type?: string;
  properties?: Record<string, unknown>;
  required?: string[];
  [key: string]: unknown;
}

export interface WebMCPToolDefinition {
  name: string;
  description: string;
  inputSchema: WebMCPJsonSchema;
  outputSchema?: WebMCPJsonSchema | null;
  annotations?: WebMCPToolAnnotations;
  execute: (
    args: Record<string, unknown>,
    options?: { signal?: AbortSignal }
  ) => unknown | Promise<unknown>;
}

type Source<T> = T | Ref<T> | (() => T);

function resolve<T>(source: Source<T>): T {
  if (typeof source === "function") return (source as () => T)();
  return unref(source as T | Ref<T>);
}

function getModelContext(): ModelContext | undefined {
  if (typeof document === "undefined") return undefined;
  return document.modelContext;
}

/**
 * Register one or more WebMCP tools while `enabled` is true.
 * Unregisters via AbortController when disabled or on unmount (SPA-safe).
 */
export function useWebMCPTools(
  tools: Source<WebMCPToolDefinition[] | null | undefined>,
  enabled: Source<boolean> = true
): void {
  let controller: AbortController | null = null;

  async function register(
    list: WebMCPToolDefinition[] | null | undefined,
    on: boolean
  ) {
    controller?.abort();
    controller = null;
    if (!on || !list?.length) return;

    const ctx = getModelContext();
    if (!ctx?.registerTool) return;

    const next = new AbortController();
    controller = next;
    for (const tool of list) {
      if (next.signal.aborted) return;
      try {
        await ctx.registerTool(tool, { signal: next.signal });
      } catch (err) {
        if (next.signal.aborted) return;
        if (typeof console !== "undefined") {
          console.warn("[WebMCP] registerTool failed:", tool.name, err);
        }
      }
    }
  }

  watch(
    () => [resolve(tools), resolve(enabled)] as const,
    ([list, on]) => {
      void register(list, on);
    },
    { immediate: true, deep: true }
  );

  onBeforeUnmount(() => {
    controller?.abort();
    controller = null;
  });
}

/** Convenience: single tool with a reactive factory. */
export function useWebMCPTool(
  tool: Source<WebMCPToolDefinition | null | undefined>,
  enabled: Source<boolean> = true
): void {
  useWebMCPTools(() => {
    const t = resolve(tool);
    return t ? [t] : [];
  }, enabled);
}

/** True when the browser exposes the WebMCP imperative API. */
export function hasWebMCP(): boolean {
  return Boolean(getModelContext()?.registerTool);
}
