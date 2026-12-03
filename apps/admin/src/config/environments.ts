import type { AdminEnvironment } from "@/types/admin-api";

export interface EnvironmentMeta {
  id: AdminEnvironment;
  label: string;
  apiUrl: string;
}

function clean(url: string | undefined, fallback: string): string {
  const value = (url ?? "").trim() || fallback;
  return value.replace(/\/+$/, "");
}

/**
 * API base URL per environment. Set VITE_API_URL_LOCAL / VITE_API_URL_PROD in apps/admin/.env.local
 * (never committed). Each environment keeps its own sign-in token.
 */
export const ENVIRONMENTS: Record<AdminEnvironment, EnvironmentMeta> = {
  local: {
    id: "local",
    label: "LOCAL",
    apiUrl: clean(import.meta.env.VITE_API_URL_LOCAL, "http://127.0.0.1:8000"),
  },
  prod: {
    id: "prod",
    label: "PROD",
    apiUrl: clean(import.meta.env.VITE_API_URL_PROD, "https://server.snapshare-live.com"),
  },
};
