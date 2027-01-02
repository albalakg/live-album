<template>
  <div class="mine-layout">
    <div>
      <div class="mine-top-bar">
        <div class="tabs status-tabs" role="tablist" aria-label="סינון לפי סטטוס">
          <button
            v-for="t in tabs"
            :key="t.key"
            type="button"
            role="tab"
            :class="{ on: statusFilter === t.key }"
            :aria-selected="statusFilter === t.key"
            @click="statusFilter = t.key"
          >
            {{ t.label }} <span class="cnt">{{ t.count }}</span>
          </button>
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-testid="btn-add-custom-vendor" @click="$emit('add-custom')">
          + ספק פרטי
        </button>
      </div>

      <div v-if="!data.items.length" class="empty card">
        <span class="empty-ic" v-html="ICONS.heart" />
        <p>עדיין לא שמרתם ספקים. לחצו על הלב בכרטיס של ספק או הוסיפו ספק פרטי משלכם.</p>
        <div class="row wrap gap6" style="justify-content: center;">
          <button type="button" class="btn btn-primary" @click="$emit('browse')">להמלצות</button>
          <button type="button" class="btn btn-line" @click="$emit('add-custom')">+ ספק פרטי</button>
        </div>
      </div>
      <div v-else-if="!visible.length" class="empty card"><p>אין ספקים בסטטוס הזה.</p></div>

      <div v-for="it in visible" :key="it.id" class="srow card">
        <span class="sic" :style="{ backgroundColor: it.vendor?.category?.color || '#3d2f2a' }" v-html="categoryIcon(it.vendor?.category?.key)" />
        <div class="sbody">
          <div class="row wrap gap6">
            <router-link v-if="it.vendor && !it.is_private" class="b" :to="{ name: 'eventVendor', params: { vendorId: it.vendor.id } }">{{ it.vendor.name }}</router-link>
            <button v-else-if="it.is_private" type="button" class="b vname-btn" @click="$emit('open-mine', it)">
              {{ it.vendor?.name || it.name || "ספק פרטי" }}
            </button>
            <span v-else class="b">ספק שהוסר מהקטלוג</span>
            <span :class="['pill', STATUS_META[it.status].pill]">{{ STATUS_META[it.status].label }}</span>
            <span v-if="it.is_private" class="pill pill-mute">ספק פרטי</span>
            <span v-if="it.vendor?.is_demo" class="pill pill-mute">דוגמה</span>
            <span v-if="it.vendor?.is_index_listing" class="pill pill-mute">אינדקס · לא מאומת</span>
          </div>
          <div class="small muted">
            {{ it.vendor?.category?.name }}<template v-if="it.vendor?.city"> · {{ it.vendor.city }}</template>
            <template v-if="it.package"> · {{ it.package.name }}</template>
          </div>
          <div class="small">
            <template v-if="it.agreed_price">סוכם: <b>{{ ils(it.agreed_price) }}</b></template>
            <template v-else-if="it.est_price || it.estimate">הערכה: <b>{{ ils(it.est_price || it.estimate) }}</b></template>
            <template v-else-if="it.vendor?.price_on_request">מחיר לפי הצעה</template>
            <template v-if="it.budget_expense_id"> · <span class="linked"><span v-html="ICONS.check" />מקושר לתקציב</span></template>
          </div>
          <div v-if="it.task_counts && it.task_counts.total > 0" class="vtask-prog">
            <span class="small">
              {{ it.task_counts.done }}/{{ it.task_counts.total }} משימות
              <span v-if="it.task_counts.late" class="vtask-late"> · {{ it.task_counts.late }} באיחור</span>
            </span>
            <span class="vtask-bar"><i :style="{ width: pct(it.task_counts.done, it.task_counts.total) + '%' }" /></span>
          </div>
        </div>
        <div class="sact">
          <label class="sr" :for="'st-' + it.id">סטטוס</label>
          <DsSelect :id="'st-' + it.id" class="sel sel-sm" :value="it.status" :disabled="busyId === it.id" @change="onStatus(it, $event)">
            <option v-for="s in STATUS_ORDER" :key="s" :value="s">{{ STATUS_META[s].label }}</option>
          </DsSelect>
          <button
            type="button"
            class="btn btn-line btn-sm"
            :data-testid="'mine-tasks-' + it.id"
            @click="$emit('open-mine', it)"
          >
            משימות ({{ it.task_counts?.open ?? 0 }})
          </button>
          <button
            v-if="data.budget.has_budget_feature && (it.status === 'booked' || it.status === 'quote')"
            type="button"
            class="btn btn-line btn-sm"
            :disabled="busyId === it.id"
            @click="$emit('link-budget', it)"
          >
            <span v-html="ICONS.budget" />{{ it.budget_expense_id ? "עדכון בתקציב" : "הוספה לתקציב" }}
          </button>
          <button type="button" class="btn btn-ghost btn-sm" :disabled="busyId === it.id" @click="$emit('edit', it)">
            <span v-html="ICONS.edit" /><span class="sr">עריכת</span>מחיר והערות
          </button>
          <button type="button" class="icon-btn" :aria-label="'הסרה: ' + (it.vendor?.name || it.name || '')" :disabled="busyId === it.id" @click="$emit('remove', it)">
            <span v-html="ICONS.trash" />
          </button>
        </div>
        <p v-if="it.notes" class="snotes small">{{ it.notes }}</p>
      </div>
    </div>

    <aside class="bud-col">
      <section class="bud card" aria-label="תקציב ספקים">
        <h3>תקציב ספקים</h3>
        <div class="bud-total">
          <div class="v">{{ ils(data.budget.used) || "₪0" }}</div>
          <div class="l">
            מתוך {{ data.budget.vendors_allocation ? ils(data.budget.vendors_allocation) : "—" }} מוקצה לספקים
          </div>
          <div class="bar" role="progressbar" :aria-valuenow="pct(data.budget.used, data.budget.vendors_allocation)" aria-valuemin="0" aria-valuemax="100">
            <span :class="{ over: overall > 100 }" :style="{ width: Math.min(100, overall) + '%' }" />
          </div>
        </div>
        <p class="tiny muted">נספרים ספקים שהתקבלה מהם הצעה או שנסגרו, לפי המחיר שסוכם או ההערכה.</p>
        <ul class="bud-cats">
          <li v-for="c in data.budget.categories" :key="c.category.key">
            <div class="row between">
              <span class="small"><span class="cat-ic" v-html="categoryIcon(c.category.key)" />{{ c.category.name }}</span>
              <span class="small b">{{ ils(c.used) || "—" }}<template v-if="c.allocation"> / {{ ils(c.allocation) }}</template></span>
            </div>
            <div v-if="c.allocation" class="bar thin">
              <span :class="{ over: pct(c.used, c.allocation) > 100 }" :style="{ width: Math.min(100, pct(c.used, c.allocation)) + '%' }" />
            </div>
          </li>
        </ul>
        <router-link v-if="data.budget.has_budget_feature" class="btn btn-line btn-block btn-sm" :to="{ name: 'eventBudget' }">
          <span v-html="ICONS.wallet" />למסך התקציב
        </router-link>
      </section>

      <section v-if="data.unlinked_free_tasks && data.unlinked_free_tasks.length" class="bud card unlinked-box" aria-label="משימות לא מקושרות">
        <h3>משימות עם שם ספק לא מקושר ({{ data.unlinked_free_tasks.length }})</h3>
        <p class="tiny muted">קשרו משימות עם טקסט חופשי לאחד מספקי האירוע כדי שיופיעו יחד.</p>
        <div v-for="ft in data.unlinked_free_tasks" :key="ft.id" class="ft-row">
          <div class="ft-main">
            <b>{{ ft.title }}</b>
            <small>שם כתוב: {{ ft.vendor_name }}</small>
          </div>
          <DsSelect
            v-if="data.items.length"
            class="sel sel-sm"
            aria-label="קישור לספק"
            value=""
            @change="onQuickLink(ft.id, $event)"
          >
            <option value="">קישור לספק…</option>
            <option v-for="v in data.items" :key="v.id" :value="v.id">
              {{ v.vendor?.name || v.name }}
            </option>
          </DsSelect>
        </div>
      </section>
    </aside>
  </div>
</template>

<script lang="ts">
import { computed, defineComponent, ref, type PropType } from "vue";
import { ICONS, categoryIcon } from "@/helpers/vendors/icons";
import { STATUS_META, STATUS_ORDER, ils } from "@/helpers/vendors/format";
import type { MyVendorItem, MyVendorsResponse, VendorEventStatus } from "@/helpers/vendors/types";
import DsSelect from "@snapshare/design/components/DsSelect.vue";

export default defineComponent({
  components: { DsSelect },
  name: "VendorMyList",
  props: {
    data: { type: Object as PropType<MyVendorsResponse>, required: true },
    busyId: { type: Number as PropType<number | null>, default: null },
  },
  emits: ["status", "remove", "edit", "link-budget", "browse", "add-custom", "open-mine", "quick-link"],
  setup(props, { emit }) {
    const statusFilter = ref<"all" | VendorEventStatus>("all");
    const tabs = computed(() => [
      { key: "all" as const, label: "הכל", count: props.data.items.length },
      ...STATUS_ORDER.map((s) => ({
        key: s,
        label: STATUS_META[s].label,
        count: props.data.items.filter((i) => i.status === s).length,
      })),
    ]);
    const visible = computed(() =>
      statusFilter.value === "all" ? props.data.items : props.data.items.filter((i) => i.status === statusFilter.value)
    );
    const pct = (a: number, b: number | null) => (b ? Math.round((a / b) * 100) : 0);
    const overall = computed(() => pct(props.data.budget.used, props.data.budget.vendors_allocation));

    function onStatus(it: MyVendorItem, e: Event) {
      const value = (e.target as HTMLSelectElement).value;
      if (value !== it.status) emit("status", it, value);
    }

    function onQuickLink(taskId: number, e: Event) {
      const vendorId = Number((e.target as HTMLSelectElement).value || 0);
      if (vendorId) {
        emit("quick-link", { taskId, eventVendorId: vendorId });
      }
    }

    return { ICONS, categoryIcon, STATUS_META, STATUS_ORDER, ils, statusFilter, tabs, visible, pct, overall, onStatus, onQuickLink };
  },
});
</script>

<style scoped lang="scss">
.mine-top-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 10px;
}
.vname-btn {
  border: 0;
  background: transparent;
  padding: 0;
  font: inherit;
  cursor: pointer;
  text-decoration: underline;
}
.vtask-prog {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 5px;
}
.vtask-late { color: #a33; font-weight: 700; }
.vtask-bar {
  width: 72px;
  height: 5px;
  border-radius: 99px;
  background: #e8e0d4;
  overflow: hidden;
  display: inline-block;
  i { display: block; height: 100%; background: #2f6b4f; }
}
.bud-col {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.unlinked-box {
  padding: 14px;
  h3 { margin: 0 0 4px; font-size: 0.96rem; }
}
.ft-row {
  display: flex;
  flex-direction: column;
  gap: 5px;
  padding: 8px 0;
  border-top: 1px solid rgba(22, 19, 16, 0.08);
  b, small { display: block; }
  b { font-size: 0.85rem; }
  small { font-size: 0.76rem; color: #5e564e; }
}
</style>
