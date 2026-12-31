<template>
  <details class="danger-row">
    <summary>
      <span class="d-ic" aria-hidden="true">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" />
        </svg>
      </span>
      <span class="d-title">מחיקת משתמש</span>
      <span class="d-sub">פעולה שלא ניתן לבטל</span>
      <svg class="d-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M6 9l6 6 6-6" />
      </svg>
    </summary>
    <div class="d-body">
      <div class="txt">
        <strong>שימו לב:</strong> מחיקת המשתמש תמחק את כל פרטי המשתמש והאירוע כולל קבצי האלבום, לא יהיה ניתן לשחזור.
        <small>הפעילו את המתג כדי לשחרר את החסימה</small>
      </div>
      <div class="switch-row">
        <label class="switch">
          <input v-model="canDelete" type="checkbox" />
          <span class="tr" aria-hidden="true"></span>
          <span>לחצו בשביל לאפשר מחיקה</span>
        </label>
        <button class="btn danger" type="button" :disabled="!canDelete || loading" @click="openConfirm">
          {{ loading ? "טוען..." : "מחיקת משתמש" }}
        </button>
      </div>
    </div>
  </details>

  <teleport to="body">
    <div
      v-if="confirmOpen"
      class="overlay"
      @click.self="closeConfirm"
    >
      <div
        ref="dialog"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="profile-delete-title"
        aria-describedby="profile-delete-copy"
        tabindex="-1"
      >
        <h3 id="profile-delete-title">למחוק את המשתמש?</h3>
        <p id="profile-delete-copy">כל פרטי המשתמש והאירוע, כולל קבצי האלבום, יימחקו ולא יהיה ניתן לשחזר אותם.</p>
        <div class="acts">
          <button class="btn danger" type="button" :disabled="loading" @click="submit">
            {{ loading ? "טוען..." : "כן, למחוק" }}
          </button>
          <button ref="cancelBtn" class="btn line" type="button" @click="closeConfirm">ביטול</button>
        </div>
      </div>
    </div>
  </teleport>
</template>

<script lang="ts">
import { defineComponent } from "vue";

export default defineComponent({
  name: "DeleteUser",

  data() {
    return {
      loading: false as boolean,
      canDelete: false as boolean,
      confirmOpen: false as boolean,
      lastFocus: null as HTMLElement | null,
    };
  },

  watch: {
    confirmOpen(open: boolean) {
      if (open) {
        this.$nextTick(() => {
          (this.$refs.cancelBtn as HTMLButtonElement | undefined)?.focus();
        });
      }
    },
  },

  mounted() {
    window.addEventListener("keydown", this.onKeydown);
  },

  beforeUnmount() {
    window.removeEventListener("keydown", this.onKeydown);
    document.body.style.overflow = "";
  },

  methods: {
    openConfirm() {
      if (!this.canDelete) return;
      this.lastFocus = document.activeElement as HTMLElement | null;
      this.confirmOpen = true;
      document.body.style.overflow = "hidden";
    },

    closeConfirm() {
      if (this.loading) return;
      this.confirmOpen = false;
      document.body.style.overflow = "";
      this.lastFocus?.focus();
    },

    onKeydown(event: KeyboardEvent) {
      if (!this.confirmOpen) return;
      if (event.key === "Escape") {
        event.preventDefault();
        this.closeConfirm();
        return;
      }
      if (event.key !== "Tab") return;
      const dialog = this.$refs.dialog as HTMLElement | undefined;
      if (!dialog) return;
      const focusable = Array.from(
        dialog.querySelectorAll<HTMLElement>("button:not([disabled])")
      );
      if (!focusable.length) return;
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    },

    async submit() {
      this.loading = true;
      await this.$store.dispatch("user/delete");
      this.$router.push("/logout");
      this.loading = false;
    },
  },
});
</script>

<style lang="scss" scoped>
.danger-row {
  margin-top: 26px;
  border: 1px solid rgba(22, 19, 16, 0.13);
  border-radius: 16px;
  background: rgba(255, 252, 250, 0.55);
}

.danger-row[open] {
  background: #fffaf8;
  border-color: rgba(184, 67, 78, 0.3);
}

.danger-row summary {
  list-style: none;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px 18px;
  color: var(--muted, #5e564e);
  border-radius: 16px;
}

.danger-row summary::-webkit-details-marker {
  display: none;
}

.danger-row summary:hover {
  color: var(--ink, #161310);
}

.danger-row summary:focus-visible {
  outline: 3px solid var(--gold, #c9a36a);
  outline-offset: 2px;
}

.d-ic {
  display: grid;
  place-items: center;
}

.d-title {
  font-weight: 700;
  font-size: 14px;
}

.d-sub {
  font-size: 13px;
}

.d-chev {
  margin-inline-start: auto;
  flex: none;
  transition: transform 0.2s;
}

.danger-row[open] .d-chev {
  transform: rotate(180deg);
}

.d-body {
  padding: 2px 18px 18px;
  font-size: 14px;
}

.txt {
  color: #4a4038;
  font-size: 14.5px;
}

.txt small {
  display: block;
  color: var(--muted, #5e564e);
  margin-top: 4px;
}

.switch-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 14px;
}

.switch {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  cursor: pointer;
  font-weight: 700;
  font-size: 14px;
}

.switch input {
  position: absolute;
  opacity: 0;
  width: 42px;
  height: 24px;
  margin: 0;
  cursor: pointer;
}

.tr {
  width: 42px;
  height: 24px;
  border-radius: 999px;
  background: rgba(22, 19, 16, 0.16);
  position: relative;
  flex: none;
  pointer-events: none;
}

.tr::after {
  content: "";
  position: absolute;
  top: 3px;
  inset-inline-start: 3px;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  background: #fff;
  transition: transform 0.2s;
}

.switch input:checked + .tr {
  background: #b8434e;
}

.switch input:checked + .tr::after {
  transform: translateX(-18px);
}

.switch input:focus-visible + .tr {
  outline: 3px solid var(--gold, #c9a36a);
  outline-offset: 2px;
}

.btn {
  border: 0;
  border-radius: 999px;
  padding: 10px 16px;
  font: inherit;
  font-weight: 800;
  cursor: pointer;
}

.btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.btn.danger {
  background: #b8434e;
  color: #fff;
}

.btn.line {
  background: transparent;
  color: var(--ink, #161310);
  border: 1px solid rgba(22, 19, 16, 0.18);
}

.btn:focus-visible {
  outline: 3px solid var(--gold, #c9a36a);
  outline-offset: 2px;
}

.overlay {
  position: fixed;
  inset: 0;
  background: rgba(18, 16, 14, 0.5);
  z-index: 80;
  display: grid;
  place-items: center;
  padding: 16px;
}

.modal {
  background: var(--paper, #fffcfa);
  border-radius: 22px;
  max-width: 440px;
  width: 100%;
  padding: 26px;
  box-shadow: 0 24px 60px rgba(18, 16, 14, 0.16);
}

.modal h3 {
  margin: 0 0 8px;
  font-size: 21px;
  font-weight: 900;
}

.modal p {
  margin: 0 0 18px;
  color: #4a4038;
}

.acts {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}

@media (min-width: 981px) {
  .d-body {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
  }
  .switch-row {
    margin-top: 0;
  }
}

@media (max-width: 760px) {
  .danger-row {
    margin-top: 20px;
  }
  .danger-row summary {
    padding: 12px 14px;
    gap: 8px;
  }
  .d-sub {
    font-size: 12px;
  }
}

@media (max-width: 350px) {
  .danger-row summary {
    flex-wrap: wrap;
  }
  .d-sub {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .d-chev,
  .tr::after {
    transition: none;
  }
}
</style>
