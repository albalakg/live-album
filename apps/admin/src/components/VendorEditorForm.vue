<script setup lang="ts">
import { reactive, watch } from "vue";
import type { AdminVendorFull, AdminVendorMeta, AdminVendorPackage, VendorListingSource, VendorPriceUnit } from "@/types/admin-vendors";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

const props = defineProps<{
  meta: AdminVendorMeta;
  vendor: AdminVendorFull | null;
  busy: boolean;
  errors: Record<string, string[]>;
  creating: boolean;
}>();

const emit = defineEmits<{
  (e: "submit", payload: Record<string, unknown>): void;
  (e: "cancel"): void;
}>();

type PackageForm = AdminVendorPackage & { featuresText: string };

const form = reactive({
  name: "",
  category: "",
  tagline: "",
  bio: "",
  phone: "",
  whatsapp: "",
  email: "",
  website: "",
  instagram: "",
  city: "",
  region: "",
  price_from: null as number | null,
  price_on_request: false,
  price_unit: "event" as VendorPriceUnit,
  capacity_min: null as number | null,
  capacity_max: null as number | null,
  years_active: null as number | null,
  response_hours: null as number | null,
  areas: [] as string[],
  styles: [] as string[],
  event_types: [] as string[],
  packages: [] as PackageForm[],
  blockedText: "",
  verified: false,
  status: "active",
  listing_source: "self_registered" as VendorListingSource,
  public_source_note: "",
});

function fill(v: AdminVendorFull | null) {
  form.name = v?.name ?? "";
  form.category = v?.category?.key ?? props.meta.categories[0]?.key ?? "";
  form.tagline = v?.tagline ?? "";
  form.bio = v?.bio ?? "";
  form.phone = v?.phone ?? "";
  form.whatsapp = v?.whatsapp ?? "";
  form.email = v?.email ?? "";
  form.website = v?.website ?? "";
  form.instagram = v?.instagram ?? "";
  form.city = v?.city ?? "";
  form.region = v?.region ?? "";
  form.price_from = v?.price_from ?? null;
  form.price_on_request = v?.price_on_request ?? false;
  form.price_unit = v?.price_unit ?? "event";
  form.capacity_min = v?.capacity_min ?? null;
  form.capacity_max = v?.capacity_max ?? null;
  form.years_active = v?.years_active ?? null;
  form.response_hours = v?.response_hours ?? null;
  form.areas = [...(v?.areas ?? [])];
  form.styles = [...(v?.styles ?? [])];
  form.event_types = [...(v?.event_types ?? [])];
  form.packages = (v?.packages ?? []).map((p) => ({ ...p, featuresText: p.features.join("\n") }));
  form.blockedText = (v?.blocked_dates ?? []).join("\n");
  form.verified = v?.verified ?? false;
  form.status = "active";
  form.listing_source = v?.listing_source ?? "self_registered";
  form.public_source_note = v?.public_source_note ?? "";
}

watch(() => props.vendor, fill, { immediate: true });

function addPackage() {
  if (form.packages.length >= 6) return;
  form.packages.push({ name: "", price: null, price_on_request: false, unit: form.price_unit, features: [], featuresText: "" });
}

function removePackage(index: number) {
  form.packages.splice(index, 1);
}

function err(key: string): string {
  return props.errors[key]?.[0] ?? "";
}

const blank = (v: string) => (v.trim() === "" ? null : v.trim());
const num = (v: number | null | string) => (v === null || v === "" || Number.isNaN(Number(v)) ? null : Number(v));

function submit() {
  const payload: Record<string, unknown> = {
    name: form.name.trim(),
    category: form.category,
    tagline: blank(form.tagline),
    bio: blank(form.bio),
    phone: blank(form.phone),
    whatsapp: blank(form.whatsapp),
    email: blank(form.email),
    website: blank(form.website),
    instagram: blank(form.instagram),
    city: form.city.trim(),
    region: form.region || null,
    price_from: form.price_on_request ? null : num(form.price_from),
    price_on_request: form.price_on_request,
    price_unit: form.price_unit,
    capacity_min: num(form.capacity_min),
    capacity_max: num(form.capacity_max),
    years_active: num(form.years_active),
    response_hours: num(form.response_hours),
    areas: form.areas,
    styles: form.styles,
    event_types: form.event_types,
    packages: form.packages
      .filter((p) => p.name.trim())
      .map((p) => ({
        ...(p.id ? { id: p.id } : {}),
        name: p.name.trim(),
        price: p.price_on_request ? null : num(p.price),
        price_on_request: p.price_on_request,
        unit: p.unit,
        features: p.featuresText
          .split("\n")
          .map((f) => f.trim())
          .filter(Boolean)
          .slice(0, 3),
      })),
    blocked_dates: form.blockedText
      .split(/[\s,]+/)
      .map((d) => d.trim())
      .filter((d) => /^\d{4}-\d{2}-\d{2}$/.test(d)),
    verified: form.verified,
    listing_source: form.listing_source,
    public_source_note: blank(form.public_source_note),
  };
  if (props.creating) payload.status = form.status;
  emit("submit", payload);
}
</script>

<template>
  <form class="vendor-form" @submit.prevent="submit">
    <label>
      <span class="field-label">שם הספק</span>
      <input v-model="form.name" class="field-control" required maxlength="160" />
      <span v-if="err('name')" class="field-error">{{ err("name") }}</span>
    </label>
    <label>
      <span class="field-label">קטגוריה</span>
      <DsSelect v-model="form.category" class="field-control" required>
        <option v-for="c in meta.categories" :key="c.key" :value="c.key">{{ c.name }}</option>
      </DsSelect>
      <span v-if="err('category')" class="field-error">{{ err("category") }}</span>
    </label>
    <label class="span-2">
      <span class="field-label">שורת תיאור</span>
      <input v-model="form.tagline" class="field-control" maxlength="200" />
    </label>
    <label class="span-2">
      <span class="field-label">על הספק</span>
      <textarea v-model="form.bio" class="field-control" rows="4" maxlength="4000" />
    </label>
    <label>
      <span class="field-label">עיר</span>
      <input v-model="form.city" class="field-control" required maxlength="80" />
      <span v-if="err('city')" class="field-error">{{ err("city") }}</span>
    </label>
    <label>
      <span class="field-label">אזור (ריק = לפי העיר)</span>
      <DsSelect v-model="form.region" class="field-control">
        <option value="">לפי העיר</option>
        <option v-for="r in meta.regions" :key="r.key" :value="r.key">{{ r.name }}</option>
      </DsSelect>
    </label>
    <label>
      <span class="field-label">טלפון</span>
      <input v-model="form.phone" class="field-control" dir="ltr" maxlength="32" />
      <span v-if="err('phone')" class="field-error">{{ err("phone") }}</span>
    </label>
    <label>
      <span class="field-label">וואטסאפ</span>
      <input v-model="form.whatsapp" class="field-control" dir="ltr" maxlength="32" />
      <span v-if="err('whatsapp')" class="field-error">{{ err("whatsapp") }}</span>
    </label>
    <label>
      <span class="field-label">אימייל</span>
      <input v-model="form.email" class="field-control" type="email" dir="ltr" maxlength="190" />
      <span v-if="err('email')" class="field-error">{{ err("email") }}</span>
    </label>
    <label>
      <span class="field-label">אתר</span>
      <input v-model="form.website" class="field-control" type="url" dir="ltr" maxlength="255" />
      <span v-if="err('website')" class="field-error">{{ err("website") }}</span>
    </label>
    <label>
      <span class="field-label">אינסטגרם</span>
      <input v-model="form.instagram" class="field-control" dir="ltr" maxlength="120" />
    </label>
    <label>
      <span class="field-label">יחידת מחיר</span>
      <DsSelect v-model="form.price_unit" class="field-control">
        <option value="event">לאירוע</option>
        <option value="head">לסועד</option>
      </DsSelect>
    </label>
    <label>
      <span class="field-label">מחיר התחלתי (₪)</span>
      <input v-model.number="form.price_from" class="field-control" type="number" min="0" dir="ltr" :disabled="form.price_on_request" />
      <span v-if="err('price_from')" class="field-error">{{ err("price_from") }}</span>
    </label>
    <label class="check-row">
      <input v-model="form.price_on_request" type="checkbox" />
      <span>מחיר לפי הצעה (בלי מחיר מפורסם)</span>
    </label>
    <label>
      <span class="field-label">קיבולת מינימלית</span>
      <input v-model.number="form.capacity_min" class="field-control" type="number" min="0" dir="ltr" />
    </label>
    <label>
      <span class="field-label">קיבולת מקסימלית</span>
      <input v-model.number="form.capacity_max" class="field-control" type="number" min="0" dir="ltr" />
      <span v-if="err('capacity_max')" class="field-error">{{ err("capacity_max") }}</span>
    </label>
    <label>
      <span class="field-label">שנות ניסיון</span>
      <input v-model.number="form.years_active" class="field-control" type="number" min="0" dir="ltr" />
    </label>
    <label>
      <span class="field-label">זמן תגובה (שעות)</span>
      <input v-model.number="form.response_hours" class="field-control" type="number" min="0" dir="ltr" />
    </label>

    <fieldset class="span-2">
      <legend>אזורי שירות</legend>
      <div class="check-grid">
        <label v-for="r in meta.regions" :key="r.key">
          <input v-model="form.areas" type="checkbox" :value="r.key" />{{ r.name }}
        </label>
      </div>
    </fieldset>
    <fieldset class="span-2">
      <legend>סגנונות</legend>
      <div class="check-grid">
        <label v-for="s in meta.styles" :key="s.key">
          <input v-model="form.styles" type="checkbox" :value="s.key" />{{ s.name }}
        </label>
      </div>
    </fieldset>
    <fieldset class="span-2">
      <legend>סוגי אירועים</legend>
      <div class="check-grid">
        <label v-for="t in meta.event_types" :key="t.key">
          <input v-model="form.event_types" type="checkbox" :value="t.key" />{{ t.name }}
        </label>
      </div>
    </fieldset>

    <fieldset class="span-2">
      <legend>חבילות (עד 6)</legend>
      <div v-for="(p, index) in form.packages" :key="p.id ?? `new-${index}`" class="vendor-pkg">
        <label>
          <span class="field-label">שם החבילה</span>
          <input v-model="p.name" class="field-control" maxlength="120" />
        </label>
        <label>
          <span class="field-label">מחיר (₪)</span>
          <input v-model.number="p.price" class="field-control" type="number" min="0" dir="ltr" :disabled="p.price_on_request" />
        </label>
        <label>
          <span class="field-label">יחידה</span>
          <DsSelect v-model="p.unit" class="field-control">
            <option value="event">לאירוע</option>
            <option value="head">לסועד</option>
          </DsSelect>
        </label>
        <label class="check-row">
          <input v-model="p.price_on_request" type="checkbox" />
          <span>לפי הצעה</span>
        </label>
        <button type="button" class="action-button action-button-ghost" @click="removePackage(index)">הסרה</button>
        <label class="pkg-features">
          <span class="field-label">מה כלול (שורה לכל פריט, עד 3)</span>
          <textarea v-model="p.featuresText" class="field-control" rows="2" />
        </label>
      </div>
      <button type="button" class="action-button action-button-secondary" :disabled="form.packages.length >= 6" @click="addPackage">
        הוספת חבילה
      </button>
    </fieldset>

    <label class="span-2">
      <span class="field-label">תאריכים תפוסים (YYYY-MM-DD, שורה או רווח בין תאריכים)</span>
      <textarea v-model="form.blockedText" class="field-control" rows="3" dir="ltr" />
      <span v-if="err('blocked_dates')" class="field-error">{{ err("blocked_dates") }}</span>
    </label>

    <fieldset class="span-2 listing-fieldset">
      <legend>מקור הפרופיל</legend>
      <div class="listing-fields">
        <label>
          <span class="field-label">סוג הפרופיל</span>
          <DsSelect v-model="form.listing_source" class="field-control" data-field="listing_source">
            <option value="self_registered">רישום עצמי (העסק נרשם או נמסר לבעליו)</option>
            <option value="public_index">פרופיל אינדקס · לא מאומת (ממידע פומבי)</option>
          </DsSelect>
          <span v-if="err('listing_source')" class="field-error">{{ err("listing_source") }}</span>
        </label>
        <label>
          <span class="field-label">הערת מקור פנימית (לא מוצגת באתר)</span>
          <input
            v-model="form.public_source_note"
            class="field-control"
            data-field="public_source_note"
            maxlength="255"
            placeholder="למשל: אתר העסק / אינסטגרם, תאריך האיסוף"
          />
          <span v-if="err('public_source_note')" class="field-error">{{ err("public_source_note") }}</span>
        </label>
      </div>
      <p class="listing-hint">
        פרופיל אינדקס מוצג למארגנים עם התגית «פרופיל אינדקס · לא מאומת» ועם אפשרות לבעל העסק לקחת בעלות או לבקש הסרה.
        אחרי אישור בקשת בעלות: לשנות כאן ל«רישום עצמי» ולסמן «ספק מאומת».
      </p>
    </fieldset>

    <label class="check-row">
      <input v-model="form.verified" type="checkbox" />
      <span>ספק מאומת (בדקנו את הפרטים)</span>
    </label>
    <label v-if="creating">
      <span class="field-label">סטטוס התחלתי</span>
      <DsSelect v-model="form.status" class="field-control">
        <option value="active">פעיל</option>
        <option value="pending">ממתין לאישור</option>
        <option value="draft">טיוטה</option>
      </DsSelect>
    </label>

    <div class="dialog-actions span-2">
      <button type="button" class="action-button action-button-ghost" @click="emit('cancel')">ביטול</button>
      <button type="submit" class="action-button action-button-primary" :disabled="busy" :aria-disabled="busy ? 'true' : 'false'">
        {{ busy ? "שומר…" : creating ? "הוספת הספק" : "שמירת שינויים" }}
      </button>
    </div>
  </form>
</template>
