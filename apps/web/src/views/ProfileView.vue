<template>
  <div class="profile-page" v-if="user">
    <div class="profile-wrap">
      <ProfileTicket />

      <div class="section-title">
        <h2>החשבון שלי</h2>
        <span class="title-line"></span>
        <svg class="title-star" viewBox="0 0 40 40" aria-hidden="true">
          <path d="M20 0c2.2 12.4 7.6 17.8 20 20-12.4 2.2-17.8 7.6-20 20-2.2-12.4-7.6-17.8-20-20C12.4 17.8 17.8 12.4 20 0z" fill="currentColor" />
        </svg>
      </div>

      <div class="profile-grid">
        <EditProfile :user="user" />
        <ChangePassword />
      </div>

      <DeleteUser />
    </div>
  </div>
</template>

<script lang="ts">
import ChangePassword from "@/components/profile/ChangePassword.vue";
import DeleteUser from "@/components/profile/DeleteUser.vue";
import EditProfile from "@/components/profile/EditProfile.vue";
import ProfileTicket from "@/components/profile/ProfileTicket.vue";
import { IUserInfo } from "@/helpers/interfaces";
import { defineComponent } from "vue";

export default defineComponent({
  name: "ProfileView",

  components: {
    DeleteUser,
    ProfileTicket,
    EditProfile,
    ChangePassword,
  },

  computed: {
    user(): IUserInfo {
      return this.$store.getters["user/getUser"];
    },
  },
});
</script>

<style lang="scss" scoped>
.profile-page {
  min-height: calc(100vh - 72px);
  position: relative;
  background:
    radial-gradient(600px 380px at 100% 0%, rgba(224, 100, 110, 0.16), transparent 70%),
    radial-gradient(520px 420px at 0% 18%, rgba(111, 91, 209, 0.13), transparent 70%),
    radial-gradient(600px 420px at 85% 75%, rgba(73, 174, 158, 0.12), transparent 70%),
    var(--ivory, #f3eee6);
  color: var(--ink, #161310);
  overflow-x: clip;
}

.profile-wrap {
  width: min(1160px, calc(100% - 32px));
  margin: 0 auto;
  padding: 30px 0 48px;
}

.section-title {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 32px 0 22px;
}

.section-title h2 {
  margin: 0;
  font-size: 25px;
  font-weight: 900;
  letter-spacing: -0.02em;
}

.title-line {
  flex: 1;
  border-top: 2px dashed rgba(22, 19, 16, 0.16);
}

.title-star {
  width: 22px;
  height: 22px;
  color: #e0646e;
  flex: none;
}

.profile-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 24px;
  align-items: stretch;
}

#details,
#password {
  scroll-margin-top: 100px;
}

@media (max-width: 980px) {
  .profile-grid {
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
  }
}

@media (max-width: 760px) {
  .profile-wrap {
    width: min(1160px, calc(100% - 24px));
    padding: 14px 0 36px;
  }
  .section-title {
    margin: 24px 0 14px;
  }
  .section-title h2 {
    font-size: 21px;
  }
}
</style>
