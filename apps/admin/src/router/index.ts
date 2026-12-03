import { createRouter, createWebHistory } from "vue-router";
import DashboardView from "@/views/DashboardView.vue";
import EventDetailView from "@/views/EventDetailView.vue";
import EventsListView from "@/views/EventsListView.vue";
import UserDetailView from "@/views/UserDetailView.vue";
import UsersListView from "@/views/UsersListView.vue";

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: "/", name: "dashboard", component: DashboardView },
    { path: "/users", name: "users", component: UsersListView },
    { path: "/users/:id", name: "user-detail", component: UserDetailView, props: true },
    { path: "/events", name: "events", component: EventsListView },
    {
      path: "/events/:id",
      name: "event-detail",
      component: EventDetailView,
      props: true,
    },
  ],
  scrollBehavior() {
    return { top: 0 };
  },
});

export default router;
