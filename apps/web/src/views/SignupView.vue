<template>
  <div class="signup">
    <MainCube
      color="pink"
      left="10%"
      top="15%"
      width="large"
      height="xx-large"
    />
    <MainCube left="12%" top="12%" width="xx-large" height="large" />
    <MainCube right="12%" top="12%" width="large" height="large" />
    <MainCube right="15%" top="15%" width="medium" height="medium" />
    <MainCube right="15%" top="55%" width="xx-large" height="medium" />
    <MainCube
      color="pink"
      left="24%"
      top="85%"
      width="large"
      height="xx-large"
    />
    <MainCube
      color="pink"
      left="13%"
      top="88%"
      width="xxxx-large"
      height="medium"
    />
    <MainCube left="12%" top="85%" width="medium" height="medium" />
    <MainCube left="22%" top="82%" width="large" height="large" />
    <MainCube right="0%" top="67%" width="small" height="large" />

    <div class="signup-content">
      <div class="signup-form">
        <h3 class="text--dark title--x-large text--center">
          שמחים שמצטרפים אלינו
        </h3>
        <form
          class="display--flex flex--wrap width--full justify--space-between"
          @submit.prevent="signup()"
        >
          <template v-if="$bp.isMobile">
            <div class="width--full padding--large">
              <MainInput autocomplete="email" v-model="form.email" type="email" title="כתובת מייל" :tab-index="1" />
              <br />
              <MainInput
                v-model="form.password"
                type="password"
                title="סיסמה"
                autocomplete="new-password"
                :tab-index="2"
              />
              <br />
              <MainInput autocomplete="given-name" v-model="form.first_name" title="שם פרטי" :tab-index="3" />
              <br />
              <MainInput autocomplete="family-name" v-model="form.last_name" title="שם משפחה" :tab-index="4" />
              <div class="signup-form-bottom">
                <MainButton type="submit" :loading="isLoading" text="הרשמה" :tab-index="5" />
                <small class="signup-hint">
                  בעת לחיצה על הרשמה, מאשר את <router-link to="/terms-and-conditions"><strong>תנאי השימוש</strong></router-link> של האתר
                </small>
                <div class="auth-divider">
                  <span>— או —</span>
                </div>
                <div class="auth-sso-stack">
                  <GoogleSignInButton :redirect="googleRedirect" />
                  <FacebookSignInButton :redirect="googleRedirect" />
                </div>
              </div>
              <div class="signup-form-bottom">
                <p class="title--medium text--dark text--center">
                  כבר יש חשבון?
                  <br />
                  <router-link to="/login">לחץ כאן</router-link>
                </p>
              </div>
            </div>
          </template>
          <template v-else>
            <div class="signup-desktop-grid padding--large">
              <MainInput
                class="signup-cell-email"
                autocomplete="email"
                v-model="form.email"
                type="email"
                title="כתובת מייל"
                :tab-index="1"
              />
              <MainInput
                class="signup-cell-password"
                autocomplete="new-password"
                v-model="form.password"
                type="password"
                title="סיסמה"
                :tab-index="2"
              />
              <MainInput
                class="signup-cell-first"
                autocomplete="given-name"
                v-model="form.first_name"
                title="שם פרטי"
                :tab-index="3"
              />
              <MainInput
                class="signup-cell-last"
                autocomplete="family-name"
                v-model="form.last_name"
                title="שם משפחה"
                :tab-index="4"
              />
              <div class="signup-cell-submit signup-form-bottom">
                <MainButton type="submit" :loading="isLoading" text="הרשמה" :tab-index="5" />
                <small class="signup-hint">
                  בעת לחיצה על הרשמה, מאשר את <router-link to="/terms-and-conditions"><strong>תנאי השימוש</strong></router-link> של האתר
                </small>
                <div class="auth-divider">
                  <span>— או —</span>
                </div>
                <div class="auth-sso-stack">
                  <GoogleSignInButton :redirect="googleRedirect" />
                  <FacebookSignInButton :redirect="googleRedirect" />
                </div>
              </div>
              <div class="signup-cell-login signup-form-bottom">
                <p class="title--small text--dark text--center">
                  כבר יש חשבון?
                  <br />
                  <router-link to="/login">לחץ כאן</router-link>
                </p>
              </div>
            </div>
          </template>
        </form>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import MainButton from "@/components/library/buttons/MainButton.vue";
import MainCube from "@/components/library/background/MainCube.vue";
import MainInput from "@/components/library/inputs/MainInput.vue";
import GoogleSignInButton from "@/components/auth/GoogleSignInButton.vue";
import FacebookSignInButton from "@/components/auth/FacebookSignInButton.vue";
import { defineComponent } from "vue";
import { ISignupRequest } from "@/helpers/interfaces";

export default defineComponent({
  name: "SignupView",

  components: {
    MainInput,
    MainCube,
    MainButton,
    GoogleSignInButton,
    FacebookSignInButton,
  },

  data() {
    return {
      form: {
        email: "",
        password: "",
        first_name: "",
        last_name: "",
      } as ISignupRequest,
      errors: {
        email: "",
        password: "",
        first_name: "",
        last_name: "",
      },
      isLoading: false as boolean,
    };
  },

  computed: {
    googleRedirect(): string {
      const redirect = this.$route.query.redirect;
      return typeof redirect === "string" && redirect ? redirect : "/event/setup";
    },
  },

  methods: {
    async signup() {
      const errors = this.validateForm();
      if (Object.values(errors).some((error) => error !== "")) {
        Object.values(errors).forEach((error) => {
          if (error) {
            this.$notify({
              text: error,
              type: "error",
              duration: 5000,
            });
          }
        });
        return;
      }

      this.isLoading = true;
      const signupResult = await this.$store.dispatch("user/signup", this.form);
      this.isLoading = false;

      if (!signupResult) {
        return;
      }

      if (signupResult === "authenticated") {
        await this.$store.dispatch("user/getProfile").catch(() => null);
        this.$router.push(this.googleRedirect || "/event/setup");
        return;
      }

      this.$router.push({
        path: "/login",
        query: { redirect: this.googleRedirect || "/event/setup" },
      });
    },

    validateForm() {
      this.errors = {
        email: "",
        password: "",
        first_name: "",
        last_name: "",
      };

      // Email validation
      if (!this.form.email) {
        this.errors.email = "מייל הינו שדה חובה";
      } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.form.email)) {
        this.errors.email = "כתובת אימייל לא תקינה";
      }

      // Password validation
      if (!this.form.password) {
        this.errors.password = "סיסמה הינה שדה חובה";
      } else if (
        !/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)[A-Za-z\d#$@!%&*^?]{8,40}$/.test(
          this.form.password
        )
      ) {
        this.errors.password =
          "הסיסמה חייבת להכיל 8-40 תווים, אות גדולה, אות קטנה ומספר";
      }

      // First Name validation
      if (!this.form.first_name) {
        this.errors.first_name = "שם פרטי הינו שדה חובה";
      } else if (!/^.{0,100}$/.test(this.form.first_name)) {
        this.errors.first_name = "השם פרטי הוא עד 100 תווים";
      }

      // Last Name validation
      if (!this.form.last_name) {
        this.errors.last_name = "שם משפחה הינו שדה חובה";
      } else if (!/^.{0,100}$/.test(this.form.last_name)) {
        this.errors.last_name = "השם משפחה הוא עד 100 תווים";
      }

      return this.errors;
    },
  },
});
</script>

<style lang="scss" scoped>
.signup {
  min-height: 0;
}

.signup-content {
  position: relative;
  z-index: 2;
  width: min(960px, calc(100% - 48px));
  min-height: 0;
  height: auto;
  margin: 40px auto 64px;
  background: #fff;
  border-radius: 28px;
  overflow: hidden;
  box-shadow: 0 8px 24px rgba(18, 16, 14, 0.08);

  @media only screen and (max-width: 800px) {
    width: min(440px, calc(100% - 32px));
  }

  .signup-form {
    padding: 36px 32px;
    height: auto;
    width: auto;
    min-height: 0;

    h3 {
      margin-bottom: 16px;
    }

    p a {
      font-weight: 700;
      text-decoration: underline;
    }

    .signup-desktop-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      grid-template-areas:
        "email first"
        "password last"
        "submit login";
      column-gap: 8%;
      width: 100%;
      align-items: start;
    }

    .signup-cell-email {
      grid-area: email;
    }

    .signup-cell-password {
      grid-area: password;
    }

    .signup-cell-first {
      grid-area: first;
    }

    .signup-cell-last {
      grid-area: last;
    }

    .signup-cell-submit {
      grid-area: submit;
    }

    .signup-cell-login {
      grid-area: login;
    }

    .signup-form-bottom {
      margin-top: 20%;
      text-align: center;
    }
  }

  :deep(.inner-input) {
    box-shadow: none;
    border: 1.5px solid rgba(22, 19, 16, 0.14);
    border-radius: 14px;
    background: #fff;
    min-height: 52px;
    padding-top: 0;
    padding-bottom: 0;
    display: flex;
    align-items: center;
  }

  :deep(input) {
    font-size: 1.05rem;
    min-height: 52px;
    height: 52px;
    width: 100%;
    background: transparent;
  }
}

.signup-hint {
  text-align: center;
  position: relative;
  top: 5px;
}

.auth-divider {
  margin: 16px 0;
  text-align: center;
  color: #5e564e;
  font-size: 14px;
}

.auth-sso-stack {
  display: flex;
  flex-direction: column;
  gap: 10px;
  width: 100%;
}
</style>
