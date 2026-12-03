import { computed, ref, watch } from "vue";
import { defineStore, storeToRefs } from "pinia";
import {
  FILE_LIMIT_BY_PLAN,
  createCatalog,
  fullName,
} from "@/mock/sample-data";
import type { AdminEvent, AdminUser, PlanSlug } from "@/mock/types";
import { useEnvironmentStore } from "@/stores/environment-store";

function cloneCatalog(environment: "local" | "prod") {
  return createCatalog(environment);
}

export const useCatalogStore = defineStore("catalog-store", () => {
  const environmentStore = useEnvironmentStore();
  const { current } = storeToRefs(environmentStore);

  const localCatalog = ref(cloneCatalog("local"));
  const prodCatalog = ref(cloneCatalog("prod"));
  const toastMessage = ref("");
  let toastTimer: ReturnType<typeof setTimeout> | undefined;

  const catalog = computed(() =>
    current.value === "prod" ? prodCatalog.value : localCatalog.value
  );

  const users = computed(() => catalog.value.users);
  const events = computed(() => catalog.value.events);

  const userById = computed(() => {
    const map = new Map<number, AdminUser>();
    for (const user of users.value) map.set(user.id, user);
    return map;
  });

  function showToast(message: string) {
    toastMessage.value = message;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toastMessage.value = "";
    }, 3200);
  }

  function clearToast() {
    toastMessage.value = "";
    if (toastTimer) clearTimeout(toastTimer);
  }

  function guardWrite(): boolean {
    if (environmentStore.isReadOnly) {
      showToast("פעולות שינוי כבויות בסביבת הייצור עד לאישור");
      return false;
    }
    return true;
  }

  function eventsForUser(userId: number): AdminEvent[] {
    return events.value
      .filter((event) => event.ownerUserId === userId)
      .slice()
      .sort((a, b) => b.startsAt.localeCompare(a.startsAt));
  }

  function ownerName(event: AdminEvent): string {
    const owner = userById.value.get(event.ownerUserId);
    return owner ? fullName(owner) : "משתמש לא נמצא";
  }

  const dashboardStats = computed(() => {
    const activeEvents = events.value.filter((event) => event.status === "active").length;
    const storageMb = events.value.reduce((sum, event) => sum + event.storageMb, 0);
    const files = events.value.reduce((sum, event) => sum + event.fileCount, 0);
    return {
      users: users.value.length,
      events: events.value.length,
      activeEvents,
      storageMb,
      files,
    };
  });

  function updateUser(
    userId: number,
    patch: Pick<AdminUser, "firstName" | "lastName" | "email">
  ) {
    if (!guardWrite()) return false;
    const user = users.value.find((item) => item.id === userId);
    if (!user) return false;
    user.firstName = patch.firstName.trim();
    user.lastName = patch.lastName.trim();
    user.email = patch.email.trim();
    showToast("פרטי המשתמש עודכנו בהדגמה בלבד — אין שמירה בשרת");
    return true;
  }

  function setUserStatus(userId: number, status: AdminUser["status"]) {
    if (!guardWrite()) return false;
    const user = users.value.find((item) => item.id === userId);
    if (!user) return false;
    user.status = status;
    showToast(
      status === "disabled"
        ? "המשתמש הושבת בהדגמה בלבד"
        : "המשתמש הופעל מחדש בהדגמה בלבד"
    );
    return true;
  }

  function setEventPlan(eventId: number, plan: PlanSlug) {
    if (!guardWrite()) return false;
    const event = events.value.find((item) => item.id === eventId);
    if (!event) return false;
    event.plan = plan;
    event.fileLimit = FILE_LIMIT_BY_PLAN[plan];
    const owner = userById.value.get(event.ownerUserId);
    if (owner) owner.plan = plan;
    showToast("החבילה עודכנה בהדגמה בלבד — אין שמירה בשרת");
    return true;
  }

  function extendEventExpiry(eventId: number, isoDate: string) {
    if (!guardWrite()) return false;
    const event = events.value.find((item) => item.id === eventId);
    if (!event) return false;
    event.expiresAt = isoDate;
    showToast("תוקף האירוע הוארך בהדגמה בלבד");
    return true;
  }

  function setEventFeature(
    eventId: number,
    feature: "seatingEnabled" | "messagingEnabled",
    value: boolean
  ) {
    if (!guardWrite()) return false;
    const event = events.value.find((item) => item.id === eventId);
    if (!event) return false;
    event[feature] = value;
    showToast("הפיצ’ר עודכן בהדגמה בלבד");
    return true;
  }

  function archiveEvent(eventId: number) {
    if (!guardWrite()) return false;
    const event = events.value.find((item) => item.id === eventId);
    if (!event) return false;
    event.status = "archived";
    showToast("האירוע הועבר לארכיון בהדגמה בלבד");
    return true;
  }

  watch(current, () => {
    clearToast();
  });

  return {
    users,
    events,
    userById,
    toastMessage,
    dashboardStats,
    showToast,
    clearToast,
    eventsForUser,
    ownerName,
    updateUser,
    setUserStatus,
    setEventPlan,
    extendEventExpiry,
    setEventFeature,
    archiveEvent,
  };
});
