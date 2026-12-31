<template>
  <div class="vendors-ui vendor-apply">
    <header class="page-head">
      <p class="kicker">לספקים</p>
      <h1>הצטרפות לקטלוג הספקים</h1>
      <p class="lede">
        שלחו בקשה להצטרף לקטלוג של SnapShare. הצוות בודק כל בקשה, ורק אחרי אישור הפרופיל יופיע
        למארגני אירועים. השירות בשלב הזה בלי תשלום.
      </p>
    </header>

    <div v-if="!isLoggedIn" class="card pad apply-gate">
      <p>צריך חשבון SnapShare (אותו חשבון של מארגני אירועים). אחרי ההתחברות תחזרו לכאן למלא את הבקשה.</p>
      <div class="row wrap mt16">
        <router-link class="btn btn-primary" :to="{ path: '/login', query: { redirect: APPLY_PATH } }">התחברות</router-link>
        <router-link class="btn btn-line" :to="{ path: '/signup', query: { redirect: APPLY_PATH } }">הרשמה</router-link>
      </div>
    </div>

    <template v-else>
      <div v-if="loading" class="loading" aria-busy="true">טוען…</div>
      <p v-else-if="loadError" class="form-err" role="alert">{{ loadError }}</p>
      <template v-else-if="dash">
        <section v-if="dash.items.length" class="card pad">
          <h2>הבקשות שלכם</h2>
          <ul class="apply-list">
            <li v-for="it in dash.items" :key="it.id">
              <div>
                <span class="b">{{ it.name }}</span>
                <span v-if="it.category" class="small muted"> · {{ it.category }}</span>
              </div>
              <span :class="['pill', statusPill(it.status)]">{{ statusLabel(it.status) }}</span>
              <p v-if="it.rejection_reason" class="small">סיבה: {{ it.rejection_reason }}</p>
            </li>
          </ul>
        </section>

        <p v-if="!dash.signup_enabled" class="hint warn">
          כרגע לא מקבלים בקשות חדשות.
          <router-link class="link-btn" to="/contact-us">כתבו לנו בצור קשר</router-link>
        </p>
        <p v-else-if="atLimit" class="hint warn">יש כבר {{ openCount }} בקשות פתוחות (המקסימום הוא 3). אפשר לחכות לאישור או לעדכון מהצוות.</p>

        <form v-else-if="dash.signup_enabled" class="card pad apply-form" @submit.prevent="submit">
          <h2>בקשה חדשה</h2>
          <p class="small muted">השדות עם כוכבית הם חובה. אפשר להוסיף חבילות ותאריכים אחרי האישור.</p>
          <div class="two">
            <div class="field">
              <label for="va-name">שם העסק או הספק *</label>
              <input id="va-name" v-model="form.name" class="inp" required maxlength="160" />
            </div>
            <div class="field">
              <label for="va-cat">קטגוריה *</label>
              <DsSelect id="va-cat" v-model="form.category" class="sel" required>
                <option disabled value="">בחירת קטגוריה</option>
                <option v-for="c in dash.categories" :key="c.key" :value="c.key">{{ c.name }}</option>
              </DsSelect>
            </div>
          </div>
          <div class="two">
            <div class="field">
              <label for="va-city">עיר *</label>
              <DsCombobox id="va-city" v-model="form.city" input-class="inp" required maxlength="80" :suggestions="cities" />
            </div>
            <div class="field">
              <label for="va-region">אזור (ריק = לפי העיר)</label>
              <DsSelect id="va-region" v-model="form.region" class="sel">
                <option value="">לפי העיר</option>
                <option v-for="r in dash.regions" :key="r.key" :value="r.key">{{ r.name }}</option>
              </DsSelect>
            </div>
          </div>
          <div class="field">
            <label for="va-tagline">שורת תיאור</label>
            <input id="va-tagline" v-model="form.tagline" class="inp" maxlength="200" placeholder="למשל: צילום טבעי לחתונות בשרון" />
          </div>
          <div class="field">
            <label for="va-bio">על הספק</label>
            <textarea id="va-bio" v-model="form.bio" class="txt" rows="4" maxlength="4000" />
          </div>
          <div class="two">
            <div class="field">
              <label for="va-phone">טלפון</label>
              <input id="va-phone" v-model="form.phone" class="inp" type="tel" dir="ltr" maxlength="32" />
            </div>
            <div class="field">
              <label for="va-email">אימייל</label>
              <input id="va-email" v-model="form.email" class="inp" type="email" dir="ltr" maxlength="190" />
            </div>
          </div>
          <div class="two">
            <div class="field">
              <label for="va-price">מחיר התחלתי (₪)</label>
              <input id="va-price" v-model.number="form.price_from" class="inp" type="number" min="0" dir="ltr" :disabled="form.price_on_request" />
            </div>
            <label class="check">
              <input v-model="form.price_on_request" type="checkbox" />
              <span>מחיר לפי הצעה (בלי מחיר מפורסם)</span>
            </label>
          </div>
          <fieldset class="field">
            <legend class="lbl">אזורי שירות</legend>
            <div class="chips">
              <button
                v-for="r in dash.regions"
                :key="r.key"
                type="button"
                class="chip"
                :class="{ on: form.areas.includes(r.key) }"
                :aria-pressed="form.areas.includes(r.key)"
                @click="toggle('areas', r.key, 6)"
              >
                {{ r.name }}
              </button>
            </div>
          </fieldset>
          <fieldset class="field">
            <legend class="lbl">סגנונות</legend>
            <div class="chips">
              <button
                v-for="st in dash.styles"
                :key="st.key"
                type="button"
                class="chip"
                :class="{ on: form.styles.includes(st.key) }"
                :aria-pressed="form.styles.includes(st.key)"
                @click="toggle('styles', st.key, 6)"
              >
                {{ st.name }}
              </button>
            </div>
          </fieldset>
          <fieldset class="field">
            <legend class="lbl">סוגי אירועים</legend>
            <div class="chips">
              <button
                v-for="t in dash.event_types"
                :key="t.key"
                type="button"
                class="chip"
                :class="{ on: form.event_types.includes(t.key) }"
                :aria-pressed="form.event_types.includes(t.key)"
                @click="toggle('event_types', t.key, 6)"
              >
                {{ t.name }}
              </button>
            </div>
          </fieldset>
          <p v-if="formError" class="form-err" role="alert">{{ formError }}</p>
          <button type="submit" class="btn btn-grad" :disabled="busy">{{ busy ? "שולח…" : "שליחת הבקשה" }}</button>
        </form>
      </template>
    </template>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, reactive, ref, watch } from "vue";
import { useStore } from "vuex";
import { vendorApplicationsApi, type VendorApplicationStatus, type VendorApplyMeta } from "@/helpers/vendors/applications";
import { notify } from "@/helpers/notify";
import DsSelect from "@snapshare/design/components/DsSelect.vue";
import DsCombobox from "@snapshare/design/components/DsCombobox.vue";

const APPLY_PATH = "/vendors/apply";

const STATUS_LABEL: Record<VendorApplicationStatus, string> = {
  draft: "טיוטה",
  pending: "ממתינה לאישור",
  active: "אושרה ופורסמה",
  suspended: "מושהית",
  rejected: "נדחתה",
};
const STATUS_PILL: Record<VendorApplicationStatus, string> = {
  draft: "pill-mute",
  pending: "pill-warn",
  active: "pill-ok",
  suspended: "pill-mute",
  rejected: "pill-err",
};

function errMsg(e: unknown, fallback: string): string {
  const err = e as { response?: { data?: { message?: string } }; message?: string };
  return err?.response?.data?.message || fallback;
}

export default defineComponent({
  components: { DsSelect, DsCombobox },
  name: "VendorApplyView",
  setup() {
    const store = useStore();
    const isLoggedIn = computed(() => Boolean(store.getters["user/isLoggedIn"]));
    const dash = ref<VendorApplyMeta | null>(null);
    const loading = ref(false);
    const loadError = ref("");
    const busy = ref(false);
    const formError = ref("");
    const form = reactive({
      name: "",
      category: "",
      city: "",
      region: "",
      tagline: "",
      bio: "",
      phone: "",
      email: "",
      price_from: null as number | null,
      price_on_request: false,
      areas: [] as string[],
      styles: [] as string[],
      event_types: [] as string[],
    });

    const cities = computed(() => dash.value?.regions.flatMap((r) => r.cities) ?? []);

    const openCount = computed(
      () => dash.value?.items.filter((i) => i.status === "pending" || i.status === "draft").length ?? 0
    );
    const atLimit = computed(() => openCount.value >= 3);

    function statusLabel(s: VendorApplicationStatus) {
      return STATUS_LABEL[s] || s;
    }
    function statusPill(s: VendorApplicationStatus) {
      return STATUS_PILL[s] || "pill-mute";
    }

    function toggle(key: "areas" | "styles" | "event_types", value: string, max: number) {
      const i = form[key].indexOf(value);
      if (i >= 0) form[key].splice(i, 1);
      else if (form[key].length < max) form[key].push(value);
    }

    const blank = (v: string) => (v.trim() === "" ? null : v.trim());

    async function load() {
      if (!isLoggedIn.value) return;
      loading.value = true;
      loadError.value = "";
      try {
        dash.value = await vendorApplicationsApi.dashboard();
      } catch (e) {
        loadError.value = errMsg(e, "לא הצלחנו לטעון את הבקשות");
      } finally {
        loading.value = false;
      }
    }

    async function submit() {
      formError.value = "";
      busy.value = true;
      try {
        await vendorApplicationsApi.apply({
          name: form.name.trim(),
          category: form.category,
          city: form.city.trim(),
          region: form.region || null,
          tagline: blank(form.tagline),
          bio: blank(form.bio),
          phone: blank(form.phone),
          email: blank(form.email),
          price_from: form.price_on_request ? null : form.price_from,
          price_on_request: form.price_on_request,
          areas: form.areas,
          styles: form.styles,
          event_types: form.event_types,
        });
        notify({ type: "success", text: "הבקשה נשלחה וממתינה לאישור" });
        form.name = "";
        form.tagline = "";
        form.bio = "";
        await load();
      } catch (e) {
        formError.value = errMsg(e, "לא הצלחנו לשלוח את הבקשה");
      } finally {
        busy.value = false;
      }
    }

    watch(isLoggedIn, load, { immediate: true });

    return {
      APPLY_PATH,
      isLoggedIn,
      dash,
      loading,
      loadError,
      busy,
      formError,
      form,
      cities,
      openCount,
      atLimit,
      statusLabel,
      statusPill,
      toggle,
      submit,
    };
  },
});
</script>

<style lang="scss">
@import "@/styles/vendors.scss";
.vendors-ui.vendor-apply {
  .apply-gate p,
  .apply-form h2,
  .apply-list {
    margin-bottom: 8px;
  }
  .apply-list {
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }
  .apply-list li {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 12px;
    padding: 8px 0;
    border-top: 1px solid var(--line);
  }
  .apply-list li:first-child {
    border-top: 0;
  }
  .apply-form fieldset.field {
    margin-top: 4px;
  }
}
</style>
