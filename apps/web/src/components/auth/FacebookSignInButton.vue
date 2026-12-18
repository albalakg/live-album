<template>
  <button
    type="button"
    class="facebook-sign-in-button pointer display--flex align--center justify--center"
    :disabled="disabled"
    @click="signInWithFacebook()"
  >
    <svg
      class="facebook-sign-in-button__icon"
      viewBox="0 0 24 24"
      aria-hidden="true"
    >
      <path
        d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.7 4.53-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.51c-1.49 0-1.96.93-1.96 1.89v2.26h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07z"
      />
    </svg>
    <span class="facebook-sign-in-button__label title--medium">המשך עם Facebook</span>
  </button>
</template>

<script lang="ts">
import { defineComponent } from "vue";

export default defineComponent({
  name: "FacebookSignInButton",

  props: {
    redirect: {
      type: String,
      default: "",
    },
    disabled: {
      type: Boolean,
      default: false,
    },
  },

  methods: {
    signInWithFacebook() {
      if (this.disabled) {
        return;
      }

      const params = new URLSearchParams();
      params.set(
        "redirect",
        `${process.env.VUE_APP_BASE_URL}/auth/facebook/callback/`
      );

      if (this.redirect) {
        params.set("post_login_redirect", this.redirect);
      }

      window.location.href = `${process.env.VUE_APP_SERVER_BASE_URL}/api/auth/facebook/redirect?${params.toString()}`;
    },
  },
});
</script>

<style lang="scss" scoped>
.facebook-sign-in-button {
  width: 100%;
  min-height: 50px;
  gap: 10px;
  padding: 14px 18px;
  background: #fff;
  color: #161310;
  border: 1.5px solid rgba(22, 19, 16, 0.16);
  border-radius: 999px;
  box-shadow: none;
  transition: border-color 0.2s ease, background 0.2s ease;

  &:hover:not(:disabled) {
    background: #f3eee6;
    border-color: #161310;
    box-shadow: none;
  }

  &:active:not(:disabled) {
    background: #e8e0d4;
    border-color: #161310;
  }

  &:focus-visible {
    outline: 3px solid #dc5b66;
    outline-offset: 3px;
  }

  &:disabled {
    background: #e8e0d4;
    border-color: rgba(22, 19, 16, 0.24);
    cursor: not-allowed;

    .facebook-sign-in-button__icon path {
      fill: #3b5998;
    }
  }

  &__icon {
    width: 20px;
    height: 20px;
    flex-shrink: 0;

    path {
      fill: #1877f2;
    }
  }

  &__label {
    color: #161310;
  }
}
</style>
