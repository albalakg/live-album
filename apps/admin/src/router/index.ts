import { createRouter, createWebHistory } from "vue-router";
import DashboardView from "@/views/DashboardView.vue";
import EventDetailView from "@/views/EventDetailView.vue";
import EventsListView from "@/views/EventsListView.vue";
import LoginView from "@/views/LoginView.vue";
import UserDetailView from "@/views/UserDetailView.vue";
import UsersListView from "@/views/UsersListView.vue";
import VendorClaimsView from "@/views/VendorClaimsView.vue";
import VendorDetailView from "@/views/VendorDetailView.vue";
import VendorsListView from "@/views/VendorsListView.vue";
import { useSessionStore } from "@/stores/session-store";

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: "/login", name: "login", component: LoginView, meta: { public: true } },
    { path: "/", name: "dashboard", component: DashboardView },
    { path: "/users", name: "users", component: UsersListView },
    { path: "/users/:id", name: "user-detail", component: UserDetailView, props: true },
    { path: "/events", name: "events", component: EventsListView },
    { path: "/events/:id", name: "event-detail", component: EventDetailView, props: true },
    { path: "/vendors", name: "vendors", component: VendorsListView },
    { path: "/vendor-claims", name: "vendor-claims", component: VendorClaimsView },
    { path: "/vendors/new", name: "vendor-new", component: VendorDetailView, props: { id: "new" } },
    { path: "/vendors/:id(\\d+)", name: "vendor-detail", component: VendorDetailView, props: true },
    { path: "/:pathMatch(.*)*", redirect: "/" },
  ],
  scrollBehavior() {
    return { top: 0 };
  },
});

// UX only: the API refuses every /api/admin call without an admin token anyway.
router.beforeEach((to) => {
  const session = useSessionStore();
  if (!to.meta.public && !session.isSignedIn) {
    return { name: "login", query: { redirect: to.fullPath } };
  }
  if (to.name === "login" && session.isSignedIn) {
    const redirect = typeof to.query.redirect === "string" ? to.query.redirect : "/";
    return redirect.startsWith("/") && !redirect.startsWith("//") ? redirect : "/";
  }
  return true;
});

export default router;
