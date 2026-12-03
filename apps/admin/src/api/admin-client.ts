import { ENVIRONMENTS } from "@/config/environments";
import type { AdminEnvironment, ApiEnvelope } from "@/types/admin-api";

export class AdminApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly fieldErrors: Record<string, string[]> = {}
  ) {
    super(message);
    this.name = "AdminApiError";
  }
}

export type HttpMethod = "GET" | "POST" | "PATCH" | "PUT" | "DELETE";

const HEBREW_BY_STATUS: Record<number, string> = {
  401: "החיבור פג. צריך להתחבר מחדש.",
  403: "אין לחשבון הזה הרשאת אדמין בסביבה הזו.",
  404: "לא נמצא.",
  409: "הפעולה כבר בוצעה.",
  423: "האירוע הזה מוגן ולא ניתן לשנות אותו מממשק הניהול.",
  429: "יותר מדי בקשות. כדאי לחכות דקה.",
};

/** One HTTP call to the SnapShare API of the given environment. Never logs tokens. */
export async function adminRequest<T>(
  env: AdminEnvironment,
  token: string | null,
  method: HttpMethod,
  path: string,
  body?: unknown
): Promise<T> {
  const headers: Record<string, string> = {
    Accept: "application/json",
    "X-Admin-Environment": env,
  };
  if (body !== undefined) headers["Content-Type"] = "application/json";
  if (token) headers.Authorization = `Bearer ${token}`;

  let response: Response;
  try {
    response = await fetch(`${ENVIRONMENTS[env].apiUrl}/api${path}`, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    });
  } catch {
    throw new AdminApiError(`אין חיבור לשרת ${ENVIRONMENTS[env].label} (${ENVIRONMENTS[env].apiUrl}).`, 0);
  }

  let payload: Partial<ApiEnvelope<T>> & { errors?: Record<string, string[]> } = {};
  try {
    payload = await response.json();
  } catch {
    payload = {};
  }

  if (!response.ok || payload.status === false) {
    const status = response.ok ? 400 : response.status;
    const fallback = HEBREW_BY_STATUS[status] ?? "השרת החזיר שגיאה.";
    const message = status === 422 || status === 400 ? payload.message || fallback : fallback;
    throw new AdminApiError(message, status, payload.errors ?? {});
  }

  return payload.data as T;
}
