export type AdminEnvironment = "local" | "prod";

export type UserStatus = "active" | "disabled";

export type EventStatus = "active" | "upcoming" | "ended" | "archived";

export type EventType =
  | "wedding"
  | "brit"
  | "barmitzvah"
  | "birthday"
  | "corporate"
  | "party"
  | "festival";

export type PlanSlug = "demo" | "classic" | "premium";

export interface AdminUser {
  id: number;
  firstName: string;
  lastName: string;
  email: string;
  signedUpAt: string;
  plan: PlanSlug;
  status: UserStatus;
  phone: string;
}

export interface AdminEvent {
  id: number;
  name: string;
  type: EventType;
  status: EventStatus;
  ownerUserId: number;
  plan: PlanSlug;
  startsAt: string;
  expiresAt: string;
  fileCount: number;
  fileLimit: number;
  storageMb: number;
  seatingEnabled: boolean;
  messagingEnabled: boolean;
}

export interface EnvironmentMeta {
  id: AdminEnvironment;
  label: string;
  apiUrl: string;
}
