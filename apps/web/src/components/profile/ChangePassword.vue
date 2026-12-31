<template>
  <section class="card vault" id="password">
    <div class="card-h">
      <span class="ic" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="8" cy="14" r="4" />
          <path d="M11 11l9-9M17 5l2 2M14 8l2 2" />
        </svg>
      </span>
      <div>
        <h2>החלפת סיסמה</h2>
        <p>בחרו סיסמה חזקה שלא השתמשתם בה כאן</p>
      </div>
      <span class="card-tag" aria-hidden="true">02</span>
    </div>

    <form novalidate @submit.prevent="submit()">
      <div class="fields">
        <div class="fld" :class="{ err: errors.current_password }">
          <label for="profile-current-password">סיסמה נוכחית</label>
          <div class="inp pw">
            <input
              id="profile-current-password"
              v-model="form.current_password"
              :type="showCurrent ? 'text' : 'password'"
              autocomplete="current-password"
              :aria-invalid="Boolean(errors.current_password)"
              :aria-describedby="errors.current_password ? 'profile-current-error' : undefined"
            />
            <button
              class="eye"
              type="button"
              :aria-label="showCurrent ? 'הסתרת סיסמה' : 'הצגת סיסמה'"
              @click="showCurrent = !showCurrent"
            >
              <svg v-if="!showCurrent" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
                <circle cx="12" cy="12" r="3" />
              </svg>
              <svg v-else width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 3l18 18" />
                <path d="M10.6 5.1A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.7 8.5 2 12 2 12s3.5 7 10 7a10.6 10.6 0 0 0 5.4-1.6" />
                <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" />
              </svg>
            </button>
          </div>
          <span v-if="errors.current_password" id="profile-current-error" class="msg">{{ errors.current_password }}</span>
        </div>

        <div class="fld" :class="{ err: errors.new_password }">
          <label for="profile-new-password">סיסמה חדשה</label>
          <div class="inp pw">
            <input
              id="profile-new-password"
              v-model="form.new_password"
              :type="showNew ? 'text' : 'password'"
              autocomplete="new-password"
              :aria-invalid="Boolean(errors.new_password)"
              :aria-describedby="errors.new_password ? 'profile-new-error' : 'profile-password-rules'"
            />
            <button
              class="eye"
              type="button"
              :aria-label="showNew ? 'הסתרת סיסמה' : 'הצגת סיסמה'"
              @click="showNew = !showNew"
            >
              <svg v-if="!showNew" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
                <circle cx="12" cy="12" r="3" />
              </svg>
              <svg v-else width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 3l18 18" />
                <path d="M10.6 5.1A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.7 8.5 2 12 2 12s3.5 7 10 7a10.6 10.6 0 0 0 5.4-1.6" />
                <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" />
              </svg>
            </button>
          </div>
          <div class="meter" :class="meterClass" aria-hidden="true">
            <i></i><i></i><i></i><i></i>
          </div>
          <ul id="profile-password-rules" class="rules">
            <li :class="{ ok: rules.len }">8-40 תווים</li>
            <li :class="{ ok: rules.up }">אות גדולה</li>
            <li :class="{ ok: rules.low }">אות קטנה</li>
            <li :class="{ ok: rules.num }">מספר</li>
          </ul>
          <span v-if="errors.new_password" id="profile-new-error" class="msg">{{ errors.new_password }}</span>
        </div>
      </div>

      <div class="form-foot">
        <span class="spacer"></span>
        <button class="btn dark" type="submit" :disabled="loading">
          {{ loading ? "טוען..." : "איפוס סיסמה" }}
        </button>
      </div>
    </form>
  </section>
</template>

<script lang="ts">
import { defineComponent } from "vue";

const PASSWORD_RULE = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)[A-Za-z\d#$@!%&*^?]{8,40}$/;

export default defineComponent({
  name: "ChangePassword",

  data() {
    return {
      form: {
        current_password: "" as string,
        new_password: "" as string,
      },
      errors: {
        current_password: "",
        new_password: "",
      },
      loading: false as boolean,
      showCurrent: false,
      showNew: false,
    };
  },

  computed: {
    rules(): { len: boolean; up: boolean; low: boolean; num: boolean } {
      const value = this.form.new_password;
      return {
        len: value.length >= 8 && value.length <= 40,
        up: /[A-Z]/.test(value),
        low: /[a-z]/.test(value),
        num: /\d/.test(value),
      };
    },

    meterClass(): string {
      if (!this.form.new_password) return "";
      const score = [this.rules.len, this.rules.up, this.rules.low, this.rules.num].filter(Boolean).length;
      return `s${score}`;
    },
  },

  methods: {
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
      const res = await this.$store.dispatch("user/updatePassword", this.form);
      if (res) {
        this.form.current_password = "";
        this.form.new_password = "";
        this.showCurrent = false;
        this.showNew = false;
      }
      this.loading = false;
    },

    validateForm() {
      this.errors = {
        current_password: "",
        new_password: "",
      };

      if (!this.form.current_password) {
        this.errors.current_password = "סיסמה נוכחית הינה שדה חובה";
      } else if (!PASSWORD_RULE.test(this.form.current_password)) {
        this.errors.current_password = "הסיסמה הנוכחית חייבת להכיל 8-40 תווים, אות גדולה, אות קטנה ומספר";
      }

      if (!this.form.new_password) {
        this.errors.new_password = "סיסמה חדשה הינו שדה חובה";
      } else if (this.form.new_password === this.form.current_password) {
        this.errors.new_password = "הסיסמאות לא יכולות להיות זהות";
      } else if (!PASSWORD_RULE.test(this.form.new_password)) {
        this.errors.new_password = "הסיסמה החדשה חייבת להכיל 8-40 תווים, אות גדולה, אות קטנה ומספר";
      }

      return this.errors;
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
    radial-gradient(circle at 17% 50%, transparent 0 43px, rgba(101, 81, 199, 0.16) 44px 46px, transparent 47px 57px, rgba(101, 81, 199, 0.12) 58px 60px, transparent 61px),
    linear-gradient(100deg, #c5b9fa 0%, #e2dcff 100%);
  border-bottom: 1px dashed rgba(101, 81, 199, 0.35);
}

.card-h::before {
  content: "";
  position: absolute;
  top: 0;
  right: 0;
  left: 0;
  height: 6px;
  background: repeating-linear-gradient(-45deg, #6551c7 0 12px, #fff8ec 12px 22px, #d9a35a 22px 34px, #fff8ec 34px 44px);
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
  background: #6551c7;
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
  color: #6551c7;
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
  grid-template-columns: 1fr;
  gap: 16px;
  margin-bottom: 18px;
}

.fld {
  display: flex;
  flex-direction: column;
  gap: 7px;
  min-width: 0;
}

.fld label {
  font-weight: 700;
  font-size: 14px;
}

.inp {
  position: relative;
}

.inp input {
  width: 100%;
  border: 1.5px solid rgba(22, 19, 16, 0.16);
  background: #fff;
  border-radius: 13px;
  padding: 12px 44px 12px 14px;
  font: inherit;
  color: var(--ink, #161310);
}

.inp input:focus {
  outline: none;
  border-color: #6551c7;
  box-shadow: 0 0 0 4px rgba(101, 81, 199, 0.15);
}

.eye {
  position: absolute;
  left: 8px;
  top: 50%;
  transform: translateY(-50%);
  width: 34px;
  height: 34px;
  display: grid;
  place-items: center;
  border: 0;
  background: transparent;
  color: var(--muted, #5e564e);
  cursor: pointer;
}

.eye:focus-visible {
  outline: 3px solid #6551c7;
  outline-offset: 1px;
  border-radius: 8px;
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

.meter {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 6px;
}

.meter i {
  height: 6px;
  border-radius: 999px;
  background: rgba(22, 19, 16, 0.1);
}

.meter.s1 i:nth-child(1),
.meter.s2 i:nth-child(-n + 2),
.meter.s3 i:nth-child(-n + 3),
.meter.s4 i {
  background: #c9a36a;
}

.meter.s4 i {
  background: #2fbe6a;
}

.rules {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rules li {
  border-radius: 999px;
  padding: 3px 9px;
  background: rgba(22, 19, 16, 0.06);
  color: var(--muted, #5e564e);
  font-size: 12px;
  font-weight: 700;
}

.rules li.ok {
  background: rgba(47, 190, 106, 0.14);
  color: #1f8a4c;
}

.form-foot {
  margin-top: auto;
  padding-top: 16px;
  border-top: 1px dashed rgba(22, 19, 16, 0.12);
  display: flex;
  align-items: center;
}

.spacer {
  flex: 1;
}

.btn.dark {
  border: 0;
  border-radius: 999px;
  padding: 10px 22px;
  background: #161310;
  color: #fff;
  font: inherit;
  font-weight: 800;
  cursor: pointer;
}

.btn.dark:disabled {
  opacity: 0.7;
  cursor: wait;
}

.btn.dark:focus-visible {
  outline: 3px solid #6551c7;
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
</style>
