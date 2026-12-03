<script setup lang="ts">
import { computed, ref } from "vue";
import ActionButton from "@/components/ActionButton.vue";
import ChangePackageDialog from "@/components/ChangePackageDialog.vue";
import ConfirmDialog from "@/components/ConfirmDialog.vue";
import ExtendExpiryDialog from "@/components/ExtendExpiryDialog.vue";
import FeatureToggle from "@/components/FeatureToggle.vue";
import PageHeader from "@/components/PageHeader.vue";
import PlanBadge from "@/components/PlanBadge.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { formatLongDate, formatStorage } from "@/helpers/format-date";
import { EVENT_TYPE_LABELS, fullName } from "@/mock/sample-data";
import type { PlanSlug } from "@/mock/types";
import { useCatalogStore } from "@/stores/catalog-store";

const props = defineProps<{ id: string }>();
const catalog = useCatalogStore();

const event = computed(() =>
  catalog.events.find((item) => item.id === Number(props.id))
);
const owner = computed(() =>
  event.value ? catalog.userById.get(event.value.ownerUserId) : undefined
);

const packageOpen = ref(false);
const expiryOpen = ref(false);
const archiveOpen = ref(false);

function savePlan(plan: PlanSlug) {
  if (!event.value) return;
  if (catalog.setEventPlan(event.value.id, plan)) packageOpen.value = false;
}

function saveExpiry(iso: string) {
  if (!event.value) return;
  if (catalog.extendEventExpiry(event.value.id, iso)) expiryOpen.value = false;
}

function confirmArchive() {
  if (!event.value) return;
  if (catalog.archiveEvent(event.value.id)) archiveOpen.value = false;
}

function setSeating(value: boolean) {
  if (!event.value) return;
  catalog.setEventFeature(event.value.id, "seatingEnabled", value);
}

function setMessaging(value: boolean) {
  if (!event.value) return;
  catalog.setEventFeature(event.value.id, "messagingEnabled", value);
}
</script>

<template>
  <div v-if="event">
    <PageHeader :title="event.name" :subtitle="EVENT_TYPE_LABELS[event.type]">
      <template #back>
        <router-link class="back-link" to="/events">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
          </svg>
          חזרה לאירועים
        </router-link>
      </template>
    </PageHeader>

    <div class="detail-grid">
      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">פרטי האירוע</h2>
          <StatusBadge :status="event.status" />
        </div>
        <div class="kv-list" style="padding: 8px 18px 18px">
          <div class="kv-row">
            <span class="kv-label">בעלים</span>
            <span class="kv-value">
              <router-link v-if="owner" :to="`/users/${owner.id}`">{{ fullName(owner) }}</router-link>
              <span v-else>משתמש לא נמצא</span>
            </span>
          </div>
          <div class="kv-row">
            <span class="kv-label">מסלול / חבילה</span>
            <span class="kv-value"><PlanBadge :plan="event.plan" /></span>
          </div>
          <div class="kv-row">
            <span class="kv-label">תאריך האירוע</span>
            <span class="kv-value">{{ formatLongDate(event.startsAt) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">תפוגה</span>
            <span class="kv-value">{{ formatLongDate(event.expiresAt) }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">קבצים</span>
            <span class="kv-value">{{ event.fileCount }} מתוך {{ event.fileLimit }}</span>
          </div>
          <div class="kv-row">
            <span class="kv-label">נפח אחסון</span>
            <span class="kv-value">{{ formatStorage(event.storageMb) }}</span>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-head">
          <h2 class="panel-title">פיצ’רים ופעולות</h2>
        </div>
        <div style="padding: 4px 18px 18px">
          <FeatureToggle
            label="הושבה"
            hint="סידור שולחנות ואורחים"
            :model-value="event.seatingEnabled"
            @update:model-value="setSeating"
          />
          <FeatureToggle
            label="הודעות"
            hint="שליחת הודעות לאורחים"
            :model-value="event.messagingEnabled"
            @update:model-value="setMessaging"
          />
          <div class="actions-stack" style="margin-top: 16px">
            <ActionButton label="שינוי חבילה" variant="primary" @click="packageOpen = true" />
            <ActionButton label="הארכת תוקף" @click="expiryOpen = true" />
            <ActionButton
              label="העברה לארכיון"
              variant="danger"
              :disabled="event.status === 'archived'"
              :tooltip="event.status === 'archived' ? 'האירוע כבר בארכיון' : ''"
              @click="archiveOpen = true"
            />
          </div>
        </div>
      </section>
    </div>

    <ChangePackageDialog
      v-if="packageOpen"
      :plan="event.plan"
      @save="savePlan"
      @cancel="packageOpen = false"
    />
    <ExtendExpiryDialog
      v-if="expiryOpen"
      :expires-at="event.expiresAt"
      @save="saveExpiry"
      @cancel="expiryOpen = false"
    />
    <ConfirmDialog
      v-if="archiveOpen"
      title="להעביר את האירוע לארכיון?"
      confirm-label="העברה לארכיון"
      variant="danger"
      @confirm="confirmArchive"
      @cancel="archiveOpen = false"
    >
      <p>זו פעולת הדגמה בלבד. בגרסה האמיתית השינוי יישמר בשרת ויתועד ביומן הפעולות.</p>
    </ConfirmDialog>
  </div>

  <div v-else class="missing-page">
    <PageHeader title="אירוע לא נמצא" subtitle="ייתכן שהוא קיים רק בסביבה האחרת">
      <template #back>
        <router-link class="back-link" to="/events">חזרה לאירועים</router-link>
      </template>
    </PageHeader>
  </div>
</template>
