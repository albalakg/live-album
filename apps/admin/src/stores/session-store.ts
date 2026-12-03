import { computed, reactive } from "vue";
import { defineStore } from "pinia";
import { AdminApiError, adminRequest, type HttpMethod } from "@/api/admin-client";
import { useEnvironmentStore } from "@/stores/environment-store";
import type { AdminEnvironment, AdminMe } from "@/types/admin-api";

interface StoredSession {
  token: string;
  me: AdminMe;
  expiresAt: string | null;
}

interface LoginResponse {
  user: {
    id: number;
    role: string;
    token: string;
    expired_at?: string;
  };
}

const KEY = (env: AdminEnvironment) => `snapshare-admin:session:${env}`;

function load(env: AdminEnvironment): StoredSession | null {
  try {
    const raw = localStorage.getItem(KEY(env));
    if (!raw) return null;
    const parsed = JSON.parse(raw) as StoredSession;
    if (parsed.expiresAt && new Date(parsed.expiresAt).getTime() < Date.now()) {
      localStorage.removeItem(KEY(env));
      return null;
    }
    return parsed.token ? parsed : null;
  } catch {
    return null;
  }
}

/**
 * Sign-in is the regular SnapShare login (POST /api/auth/login). Each environment keeps its own token
 * under its own localStorage key, so a LOCAL token is never sent to PROD and vice versa.
 * The role check here is only for UX; the API enforces the admin role on every /api/admin route.
 */
export const useSessionStore = defineStore("session-store", () => {
  const environment = useEnvironmentStore();
  const sessions = reactive<Record<AdminEnvironment, StoredSession | null>>({
    local: load("local"),
    prod: load("prod"),
  });

  const session = computed(() => sessions[environment.current]);
  const isSignedIn = computed(() => Boolean(session.value));
  const me = computed(() => session.value?.me ?? null);

  function save(env: AdminEnvironment, value: StoredSession | null) {
    sessions[env] = value;
    if (value) localStorage.setItem(KEY(env), JSON.stringify(value));
    else localStorage.removeItem(KEY(env));
  }

  async function login(email: string, password: string) {
    const env = environment.current;
    const result = await adminRequest<LoginResponse>(env, null, "POST", "/auth/login", {
      email,
      password,
    });
    const token = result.user.token;

    if (result.user.role !== "admin") {
      await revoke(env, token);
      throw new AdminApiError("לחשבון הזה אין הרשאת אדמין.", 403);
    }

    let adminMe: AdminMe;
    try {
      adminMe = await adminRequest<AdminMe>(env, token, "GET", "/admin/me");
    } catch (error) {
      await revoke(env, token);
      throw error;
    }

    save(env, { token, me: adminMe, expiresAt: result.user.expired_at ?? null });
  }

  async function revoke(env: AdminEnvironment, token: string) {
    try {
      await adminRequest(env, token, "POST", "/user/logout");
    } catch {
      // the token is dropped locally either way
    }
  }

  async function logout() {
    const env = environment.current;
    const current = sessions[env];
    save(env, null);
    if (current) await revoke(env, current.token);
  }

  /** Authenticated call to the current environment. A 401 drops that environment's session. */
  async function api<T>(method: HttpMethod, path: string, body?: unknown): Promise<T> {
    const env = environment.current;
    const current = sessions[env];
    try {
      return await adminRequest<T>(env, current?.token ?? null, method, path, body);
    } catch (error) {
      if (error instanceof AdminApiError && error.status === 401) save(env, null);
      throw error;
    }
  }

  return { session, isSignedIn, me, login, logout, api };
});
