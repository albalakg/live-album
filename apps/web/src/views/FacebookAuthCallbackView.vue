<template>
  <div class="facebook-auth-callback display--flex align--center justify--center">
    <div v-if="mode === 'loading'" class="facebook-auth-callback__card">
      <svg
        class="facebook-auth-callback__icon"
        viewBox="0 0 24 24"
        aria-hidden="true"
      >
        <path
          fill="#1877F2"
          d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.7 4.53-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.51c-1.49 0-1.96.93-1.96 1.89v2.26h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07z"
        />
      </svg>
      <p class="title--medium text--dark text--center">
        {{ loadingText }}
      </p>
    </div>

    <div v-else-if="mode === 'email_required'" class="facebook-auth-callback__card">
      <svg
        class="facebook-auth-callback__icon"
        viewBox="0 0 24 24"
        aria-hidden="true"
      >
        <path
          fill="#1877F2"
          d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.7 4.53-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.51c-1.49 0-1.96.93-1.96 1.89v2.26h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07z"
        />
      </svg>
      <h3 class="facebook-auth-callback__title">עוד צעד אחד</h3>
      <div class="facebook-auth-callback__notice facebook-auth-callback__notice--warn">
        <strong>פייסבוק לא העבירה כתובת מייל</strong>
        <p>כדי לפתוח או לחבר חשבון ב-SnapShare יש להזין כתובת מייל לאימות.</p>
      </div>

      <form class="facebook-auth-callback__form" @submit.prevent="submitEmail()">
        <MainInput
          v-model="email"
          type="email"
          autocomplete="email"
          title="כתובת מייל"
          :error="emailError"
          :tab-index="1"
        />
        <MainButton
          type="submit"
          :loading="isSubmitting"
          text="שלחו לי קישור אימות"
          :tab-index="2"
        />
      </form>

      <p class="facebook-auth-callback__back">
        אפשר גם
        <router-link to="/login">להתחבר עם מייל או עם Google</router-link>
      </p>
    </div>

    <div v-else-if="mode === 'email_sent'" class="facebook-auth-callback__card">
      <div class="facebook-auth-callback__notice facebook-auth-callback__notice--info">
        <strong>שלחנו קישור אימות למייל</strong>
        <p>
          שלחנו קישור אל {{ email }}. החשבון ייווצר או יחובר ל-Facebook מיד לאחר לחיצה על הקישור.
        </p>
      </div>
      <router-link class="facebook-auth-callback__link-btn" to="/login">
        חזרה למסך ההתחברות
      </router-link>
    </div>
  </div>
</template>

<script lang="ts">
import Auth from "@/helpers/Auth";
import MainButton from "@/components/library/buttons/MainButton.vue";
import MainInput from "@/components/library/inputs/MainInput.vue";
import { defineComponent } from "vue";
import { resolvePostLoginRoute } from "@/helpers/postLoginRedirect";

type CallbackMode = "loading" | "email_required" | "email_sent";
type OAuthLoginUser = {
  email?: string;
  subscription_name?: string;
  order?: { subscription?: { name?: string } };
};

export default defineComponent({
  name: "FacebookAuthCallbackView",

  components: {
    MainButton,
    MainInput,
  },

  data() {
    return {
      mode: "loading" as CallbackMode,
      loadingText: "מתחבר עם Facebook..." as string,
      pendingToken: "" as string,
      email: "" as string,
      emailError: "" as string,
      isSubmitting: false as boolean,
    };
  },

  async created() {
    const verifyToken = this.$route.query.verify_token;
    if (typeof verifyToken === "string" && verifyToken) {
      this.loadingText = "מאמת כתובת מייל ומתחבר עם Facebook...";
      Auth.clearSession();
      const user = await this.$store.dispatch("user/verifyFacebookEmail", {
        verify_token: verifyToken,
      });
      await this.finishLogin(user);
      return;
    }

    const error = this.$route.query.error;
    const pendingToken = this.$route.query.pending_token;

    if (
      error === "email_required" &&
      typeof pendingToken === "string" &&
      pendingToken
    ) {
      this.pendingToken = pendingToken;
      this.mode = "email_required";
      return;
    }

    if (error) {
      const errorText =
        error === "account_blocked"
          ? "אי אפשר להתחבר לחשבון הזה."
          : error === "account_conflict"
          ? "כתובת המייל כבר מחוברת לחשבון Facebook אחר."
          : "ההתחברות עם Facebook בוטלה או נכשלה. נסה שוב.";

      this.$notify({
        text: errorText,
        type: "error",
        duration: 5000,
      });
      this.$router.replace("/login");
      return;
    }

    const code = this.$route.query.code;
    if (typeof code !== "string" || !code) {
      this.$notify({
        text: "קישור ההתחברות אינו תקין. נסה שוב.",
        type: "error",
        duration: 5000,
      });
      this.$router.replace("/login");
      return;
    }

    Auth.clearSession();
    const user = await this.$store.dispatch("user/exchangeFacebookOAuthCode", {
      code,
    });
    await this.finishLogin(user);
  },

  methods: {
    async finishLogin(user: OAuthLoginUser | null) {
      if (!user?.email) {
        this.$router.replace("/login");
        return;
      }

      try {
        await this.$store.dispatch("user/getProfile");
      } catch {
        // OAuth login succeeded; keep session even if profile fetch fails transiently.
      }

      this.$router.replace(
        resolvePostLoginRoute(user, this.$route.query, this.$store)
      );
    },

    async submitEmail() {
      this.emailError = "";
      const trimmed = this.email.trim();

      if (!trimmed) {
        this.emailError = "מייל הינו שדה חובה";
        return;
      }

      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
        this.emailError = "כתובת אימייל לא תקינה";
        return;
      }

      this.isSubmitting = true;
      const ok = await this.$store.dispatch("user/completeFacebookEmail", {
        pending_token: this.pendingToken,
        email: trimmed,
      });
      this.isSubmitting = false;

      if (ok) {
        this.email = trimmed;
        this.mode = "email_sent";
      }
    },
  },
});
</script>

<style lang="scss" scoped>
.facebook-auth-callback {
  width: 100%;
  min-height: 75vh;
  padding: 40px 16px;
  box-sizing: border-box;
  background: #f3eee6;
  display: flex;
  align-items: center;
  justify-content: center;

  &__card {
    width: min(500px, 100%);
    margin: 0 auto;
    background: #fff;
    border-radius: 28px;
    padding: 36px 30px;
    box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 14px;
  }

  &__icon {
    width: 32px;
    height: 32px;
  }

  &__title {
    margin: 0;
    color: #161310;
    font-size: 1.5rem;
    font-weight: 800;
  }

  &__notice {
    width: 100%;
    border-radius: 16px;
    padding: 14px 16px;
    text-align: right;
    box-sizing: border-box;

    strong {
      display: block;
      margin-bottom: 4px;
      font-weight: 800;
    }

    p {
      margin: 0;
      line-height: 1.5;
    }

    &--warn {
      background: #fbf0dc;
      border: 1px solid #7d4a00;

      &,
      strong,
      p {
        color: #7d4a00;
      }
    }

    &--info {
      background: #e9eefc;
      border: 1px solid #1f3a8a;

      &,
      strong,
      p {
        color: #1f3a8a;
      }
    }
  }

  &__form {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 14px;
    text-align: right;
  }

  &__back {
    margin: 4px 0 0;
    color: #5e564e;
    font-size: 0.9rem;

    a {
      color: #161310;
      font-weight: 700;
      text-decoration: underline;
    }
  }

  &__link-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 12px 24px;
    border-radius: 999px;
    background: #12100e;
    color: #f7f2eb;
    font-weight: 700;
    text-decoration: none;
  }
}
</style>
