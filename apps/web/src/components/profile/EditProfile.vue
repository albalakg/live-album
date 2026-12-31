<template>
  <section class="card postcard" id="details">
    <div class="card-h">
      <span class="ic" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="8" r="4" />
          <path d="M4 21a8 8 0 0 1 16 0" />
        </svg>
      </span>
      <div>
        <h2>עריכת פרטי משתמש</h2>
        <p>השם שמופיע בחשבון ובפניות שלכם אלינו</p>
      </div>
      <span class="card-tag" aria-hidden="true">01</span>
    </div>

    <form novalidate @submit.prevent="submit()">
      <div class="fields">
        <div class="fld full">
          <label for="profile-email">כתובת מייל</label>
          <div class="inp">
            <input id="profile-email" v-model="email" type="email" readonly class="ltr" />
            <span class="lock" aria-hidden="true">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <rect x="5" y="11" width="14" height="9" rx="2" />
                <path d="M8 11V8a4 4 0 0 1 8 0v3" />
              </svg>
            </span>
          </div>
          <span class="hint">לא ניתן להחליף כתובת מייל</span>
        </div>

        <div class="fld" :class="{ err: errors.first_name }">
          <label for="profile-first-name">שם פרטי</label>
          <div class="inp">
            <input
              id="profile-first-name"
              v-model="form.first_name"
              type="text"
              maxlength="100"
              autocomplete="given-name"
              :aria-invalid="Boolean(errors.first_name)"
              :aria-describedby="errors.first_name ? 'profile-first-error' : undefined"
            />
          </div>
          <span v-if="errors.first_name" id="profile-first-error" class="msg">{{ errors.first_name }}</span>
        </div>

        <div class="fld" :class="{ err: errors.last_name }">
          <label for="profile-last-name">שם משפחה</label>
          <div class="inp">
            <input
              id="profile-last-name"
              v-model="form.last_name"
              type="text"
              maxlength="100"
              autocomplete="family-name"
              :aria-invalid="Boolean(errors.last_name)"
              :aria-describedby="errors.last_name ? 'profile-last-error' : undefined"
            />
          </div>
          <span v-if="errors.last_name" id="profile-last-error" class="msg">{{ errors.last_name }}</span>
        </div>
      </div>

      <div class="form-foot">
        <span v-if="dirty" class="dirty">יש שינויים שלא נשמרו</span>
        <span class="spacer"></span>
        <button class="btn fun" type="submit" :disabled="loading">
          {{ loading ? "טוען..." : "עדכן משתמש" }}
        </button>
      </div>
    </form>
  </section>
</template>

<script lang="ts">
import { defineComponent } from "vue";
import { IUpdateUserRequest } from "@/helpers/interfaces";
import { burstProfileConfetti } from "@/helpers/profileConfetti";

export default defineComponent({
  name: "EditProfile",

  props: {
    user: {
      type: Object,
      required: true,
    },
  },

  data() {
    return {
      email: "" as string,
      form: {
        first_name: "" as string,
        last_name: "" as string,
      } as IUpdateUserRequest,
      saved: {
        first_name: "" as string,
        last_name: "" as string,
      },
      errors: {
        first_name: "",
        last_name: "",
      },
      loading: false as boolean,
    };
  },

  computed: {
    dirty(): boolean {
      return (
        this.form.first_name !== this.saved.first_name ||
        this.form.last_name !== this.saved.last_name
      );
    },
  },

  watch: {
    user: {
      handler() {
        this.setUser();
      },
      deep: true,
    },
  },

  created() {
    this.setUser();
  },

  methods: {
    setUser() {
      this.form.first_name = this.user.first_name;
      this.form.last_name = this.user.last_name;
      this.email = this.user.email;
      this.saved.first_name = this.user.first_name;
      this.saved.last_name = this.user.last_name;
    },

    validateForm() {
      this.errors = {
        first_name: "",
        last_name: "",
      };

      if (!this.form.first_name) {
        this.errors.first_name = "שם פרטי הינו שדה חובה";
      } else if (!/^.{0,100}$/.test(this.form.first_name)) {
        this.errors.first_name = "השם פרטי הוא עד 100 תווים";
      }

      if (!this.form.last_name) {
        this.errors.last_name = "שם משפחה הינו שדה חובה";
      } else if (!/^.{0,100}$/.test(this.form.last_name)) {
        this.errors.last_name = "השם משפחה הוא עד 100 תווים";
      }

      return this.errors;
    },

    async submit() {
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

      this.loading = true;
      const res = await this.$store.dispatch("user/updateProfile", this.form);
      this.loading = false;
      if (!res) return;

      this.saved.first_name = this.form.first_name;
      this.saved.last_name = this.form.last_name;
      const btn = this.$el.querySelector(".btn.fun") as HTMLElement | null;
      const rect = btn?.getBoundingClientRect();
      burstProfileConfetti(
        rect
          ? { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 }
          : undefined
      );
    },
  },
});
</script>

<style lang="scss" scoped>
.card {
  position: relative;
  display: flex;
  flex-direction: column;
  min-width: 0;
  overflow: hidden;
  border-radius: 24px;
  border: 1px solid rgba(22, 19, 16, 0.08);
  background: var(--paper, #fffcfa);
  box-shadow: 0 12px 28px rgba(18, 16, 14, 0.07);
}

.card-h {
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 0;
  padding: 20px 26px 18px;
  overflow: hidden;
  background:
    radial-gradient(circle at 17% 50%, transparent 0 43px, rgba(18, 111, 104, 0.16) 44px 46px, transparent 47px 57px, rgba(18, 111, 104, 0.12) 58px 60px, transparent 61px),
    linear-gradient(100deg, #9fddd0 0%, #c8eee3 100%);
  border-bottom: 1px dashed rgba(18, 111, 104, 0.35);
}

.card-h::before {
  content: "";
  position: absolute;
  top: 0;
  right: 0;
  left: 0;
  height: 6px;
  background: repeating-linear-gradient(-45deg, #e0646e 0 12px, #fff8ec 12px 22px, #147f78 22px 34px, #fff8ec 34px 44px);
}

.card-h h2 {
  margin: 0;
  font-size: 21px;
  font-weight: 900;
}

.card-h p {
  margin: 0;
  color: #3d3834;
  font-size: 13.5px;
}

.ic {
  width: 46px;
  height: 46px;
  display: grid;
  place-items: center;
  border-radius: 15px;
  background: #126f68;
  color: #fff;
  transform: rotate(-7deg);
  box-shadow: 0 5px 0 rgba(22, 19, 16, 0.1);
  flex: none;
}

.card-tag {
  position: absolute;
  left: 18px;
  top: 50%;
  transform: translateY(-50%) rotate(9deg);
  width: 48px;
  height: 48px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #fffaf3;
  font-family: var(--brand, "Outfit", "Heebo", sans-serif);
  font-weight: 800;
  font-size: 17px;
  color: #126f68;
  border: 2px solid rgba(22, 19, 16, 0.85);
}

.card-h > div {
  padding-left: 36px;
  min-width: 0;
}

form {
  padding: 22px 26px 24px;
  display: flex;
  flex-direction: column;
  flex: 1;
}

.fields {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
  margin-bottom: 18px;
}

.fld {
  display: flex;
  flex-direction: column;
  gap: 7px;
  min-width: 0;
}

.fld.full {
  grid-column: 1 / -1;
}

.fld label {
  font-weight: 700;
  font-size: 14px;
}

.hint {
  color: var(--muted, #5e564e);
  font-size: 12.5px;
}

.inp {
  position: relative;
}

.inp input {
  width: 100%;
  border: 1.5px solid rgba(22, 19, 16, 0.16);
  background: #fff;
  border-radius: 13px;
  padding: 12px 14px;
  font: inherit;
  color: var(--ink, #161310);
}

.inp input:focus {
  outline: none;
  border-color: #126f68;
  box-shadow: 0 0 0 4px rgba(18, 111, 104, 0.15);
}

.inp input[readonly] {
  background: #f4efe7;
  color: var(--muted, #5e564e);
  cursor: not-allowed;
  padding-left: 42px;
}

.ltr {
  direction: ltr;
  text-align: right;
}

.lock {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--muted, #5e564e);
}

.fld.err .inp input {
  border-color: #c74350;
  box-shadow: 0 0 0 3px rgba(199, 67, 80, 0.12);
}

.msg {
  color: #b3444d;
  font-size: 12.5px;
  font-weight: 700;
}

.form-foot {
  margin-top: auto;
  padding-top: 16px;
  border-top: 1px dashed rgba(22, 19, 16, 0.12);
  display: flex;
  align-items: center;
  gap: 12px;
}

.dirty {
  color: #8a7040;
  font-size: 13px;
  font-weight: 700;
}

.spacer {
  flex: 1;
}

.btn.fun {
  border: 0;
  border-radius: 999px;
  padding: 10px 22px;
  background: linear-gradient(120deg, #c44b5c 0%, #b5523c 100%);
  color: #fff;
  font: inherit;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 6px 14px rgba(184, 67, 78, 0.22);
}

.btn.fun:disabled {
  opacity: 0.7;
  cursor: wait;
}

.btn.fun:focus-visible {
  outline: 3px solid #126f68;
  outline-offset: 2px;
}

@media (max-width: 760px) {
  .card {
    border-radius: 20px;
  }
  .card-h {
    padding: 17px 16px 15px;
  }
  .card-h h2 {
    font-size: 19px;
  }
  .card-tag {
    width: 36px;
    height: 36px;
    left: 12px;
    font-size: 13px;
  }
  form {
    padding: 18px 16px;
  }
}

@media (min-width: 360px) and (max-width: 760px) {
  .fields {
    grid-template-columns: 1fr 1fr;
  }
}

@media (max-width: 359px) {
  .fields {
    grid-template-columns: 1fr;
  }
}
</style>
