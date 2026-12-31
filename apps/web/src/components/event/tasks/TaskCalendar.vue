<template>
  <section class="tcal gs-card" aria-label="יומן משימות">
    <div class="tcal-head">
      <div class="tcal-nav">
        <button class="gs-btn gs-btn-sm tcal-icon-btn" type="button" :aria-label="prevLabel" @click="shift(-1)">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
        </button>
        <button class="gs-btn gs-btn-sm tcal-icon-btn" type="button" :aria-label="nextLabel" @click="shift(1)">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
        </button>
        <button class="gs-btn gs-btn-sm tcal-today-btn" type="button" data-testid="cal-today" @click="goToday">היום</button>
        <h2 class="tcal-title" data-testid="cal-title" aria-live="polite"><bdi>{{ periodTitle }}</bdi></h2>
      </div>
      <div class="tcal-switch">
        <div class="tcal-seg" role="tablist" aria-label="טווח היומן">
          <button
            v-for="m in calModes"
            :key="m.id"
            type="button"
            role="tab"
            :data-testid="'cal-view-' + m.id"
            :aria-selected="calView === m.id"
            :class="{ on: calView === m.id }"
            @click="setCalView(m.id)"
          >
            {{ m.label }}
          </button>
        </div>
      </div>
    </div>

    <div class="tcal-sub">
      <div class="tcal-legend">
        <span><i class="lg task" />משימה</span>
        <span><i class="lg pay" />תשלום</span>
        <span><i class="lg meet" />פגישה</span>
        <span><i class="lg late" />באיחור</span>
        <span><i class="lg event" />יום האירוע</span>
      </div>
      <div class="tcal-opts">
        <label class="tcal-chk"><input v-model="showPayments" type="checkbox" /> תשלומים</label>
        <label class="tcal-chk"><input v-model="showMeetings" type="checkbox" /> פגישות</label>
        <button v-if="eventDate" class="gs-btn gs-btn-sm" type="button" data-testid="cal-event-day" @click="goEventDate">ליום האירוע</button>
      </div>
    </div>

    <div class="tcal-body" :data-cal-view="calView">
      <!-- MONTH VIEW -->
      <template v-if="calView === 'month'">
        <div class="month-grid">
          <span v-for="(d, i) in weekdaysFull" :key="d" class="wd">
            <span class="wd-full">{{ d }}</span>
            <span class="wd-short">{{ weekdaysShort[i] }}</span>
          </span>
          <div
            v-for="cell in monthCells"
            :key="cell.ymd"
            class="mday"
            :class="{
              outside: !cell.inMonth,
              today: cell.ymd === todayYmd,
              selected: cell.ymd === selectedYmd,
              has: cell.tasks.length > 0,
              'is-event': cell.ymd === eventDate,
            }"
            @click="selectDay(cell.ymd)"
          >
            <div class="day-top">
              <button
                type="button"
                class="daynum"
                :aria-current="cell.ymd === todayYmd ? 'date' : undefined"
                @click.stop="selectDay(cell.ymd)"
              >
                {{ cell.day }}
              </button>
              <button
                type="button"
                class="dayadd"
                :aria-label="'הוספת משימה ל-' + formatShort(cell.ymd)"
                @click.stop="emitCreate(cell.ymd)"
              >
                +
              </button>
            </div>
            <span v-if="cell.ymd === eventDate" class="event-mark">♥ יום האירוע</span>
            <div class="desktop-chips">
              <button
                v-for="t in cell.visibleTasks"
                :key="t.id"
                type="button"
                class="tchip"
                :class="chipClass(t)"
                :title="t.title + (taskVendorLabel(t) ? ' · ' + taskVendorLabel(t) : '')"
                @click.stop="$emit('open', t)"
              >
                <span class="tchip-title">
                  <b v-if="t.due_time">{{ t.due_time }} </b>
                  <span v-if="t.payment_id">₪ </span>
                  <span v-else-if="t.kind === 'meeting'">◷ </span>
                  <span v-if="t.is_late">! </span>
                  <span v-if="t.status === 'done'">✓ </span>
                  {{ t.title }}
                </span>
              </button>
              <button
                v-if="cell.overflowCount > 0"
                type="button"
                class="more-btn"
                @click.stop="openDayView(cell.ymd)"
              >
                + {{ cell.overflowCount }} נוספות
              </button>
            </div>
            <div class="mobile-dots">
              <i v-for="t in cell.tasks.slice(0, 4)" :key="t.id" class="lg" :class="dotClass(t)" />
              <small v-if="cell.tasks.length">{{ cell.tasks.length }}</small>
            </div>
          </div>
        </div>

        <div class="selected-day">
          <div class="sec-head">
            <h3>
              {{ formatDayFull(selectedYmd) }}
              <span v-if="selectedYmd === todayYmd" class="today-pill">היום</span>
            </h3>
            <div class="sec-actions">
              <button class="gs-btn gs-btn-sm" type="button" @click="openDayView(selectedYmd)">פתיחת היום</button>
              <button class="gs-btn gs-btn-sm" type="button" @click="emitCreate(selectedYmd)">+ משימה ליום זה</button>
            </div>
          </div>
          <div v-if="selectedDayTasks.length" class="day-items">
            <article
              v-for="t in selectedDayTasks"
              :key="t.id"
              class="cal-row"
              :class="[rowKindClass(t), { 'is-done': t.status === 'done', 'is-late': t.is_late }]"
            >
              <button
                type="button"
                class="cal-chk"
                :class="{ done: t.status === 'done' }"
                :aria-checked="t.status === 'done'"
                :aria-label="'סימון השלמה: ' + t.title"
                @click="$emit('toggle', t)"
              >
                <span v-if="t.status === 'done'">✓</span>
              </button>
              <div class="cal-row-main" @click="$emit('open', t)">
                <b class="cal-row-title">{{ t.title }}</b>
                <div class="cal-row-meta">
                  <span v-if="t.due_time">{{ t.due_time }}</span>
                  <span v-if="t.kind === 'meeting'">פגישה · {{ t.duration_minutes || 60 }} דק׳</span>
                  <span v-if="t.location">{{ t.location }}</span>
                  <span v-if="t.payment_id" class="pay-meta">
                    ₪{{ (t.est_cost || 0).toLocaleString("he-IL") }} · {{ t.payment_paid ? "שולם" : "ממתין לתשלום" }}
                  </span>
                  <button
                    v-if="t.event_vendor_id && taskVendorLabel(t)"
                    type="button"
                    class="vlink"
                    @click.stop="$emit('open-vendor', t)"
                  >
                    {{ taskVendorLabel(t) }}
                  </button>
                  <span v-else-if="t.vendor_name" class="vfree">
                    {{ t.vendor_name }} · {{ t.vendor_link_state === "removed" ? "הספק הוסר" : "טקסט חופשי" }}
                  </span>
                  <span v-if="t.owner_label">{{ t.owner_label }}</span>
                </div>
              </div>
            </article>
          </div>
          <p v-else class="empty-msg">אין משימות ביום הזה</p>
        </div>
      </template>

      <!-- WEEK VIEW -->
      <template v-else-if="calView === 'week'">
        <div class="week-strip">
          <button
            v-for="wd in weekDays"
            :key="wd.ymd"
            type="button"
            :class="{ today: wd.ymd === todayYmd }"
            @click="openDayView(wd.ymd)"
          >
            <span>{{ wd.shortName }}</span>
            <b>{{ wd.dayNum }}</b>
            <small>{{ wd.tasks.length }}</small>
          </button>
        </div>
        <div class="week-grid">
          <section
            v-for="wd in weekDays"
            :key="wd.ymd"
            class="wday"
            :class="{ today: wd.ymd === todayYmd, wempty: !wd.tasks.length }"
          >
            <header>
              <button type="button" @click="openDayView(wd.ymd)">
                <span>{{ wd.dayName }}</span>
                <b>{{ wd.dayNum }}</b>
                <small>{{ wd.monthName }}</small>
              </button>
            </header>
            <div class="wcontent">
              <span v-if="wd.ymd === eventDate" class="event-mark">♥ יום האירוע</span>
              <template v-if="wd.untimed.length">
                <div class="wlabel">במהלך היום</div>
                <button
                  v-for="t in wd.untimed"
                  :key="t.id"
                  type="button"
                  class="tchip"
                  :class="chipClass(t)"
                  @click="$emit('open', t)"
                >
                  <span class="tchip-title">
                    <span v-if="t.payment_id">₪ </span>
                    <span v-if="t.is_late">! </span>
                    <span v-if="t.status === 'done'">✓ </span>
                    {{ t.title }}
                  </span>
                  <small v-if="taskVendorLabel(t)">{{ taskVendorLabel(t) }}</small>
                </button>
              </template>
              <template v-if="wd.timed.length">
                <div class="wlabel">לפי שעה</div>
                <button
                  v-for="t in wd.timed"
                  :key="t.id"
                  type="button"
                  class="tchip"
                  :class="chipClass(t)"
                  @click="$emit('open', t)"
                >
                  <span class="tchip-title">
                    <b>{{ t.due_time }} </b>
                    <span v-if="t.kind === 'meeting'">◷ </span>
                    {{ t.title }}
                  </span>
                  <small v-if="taskVendorLabel(t)">{{ taskVendorLabel(t) }}</small>
                </button>
              </template>
              <p v-if="!wd.tasks.length" class="noitems">אין משימות</p>
              <button type="button" class="wadd" @click="emitCreate(wd.ymd)">+ הוספה</button>
            </div>
          </section>
        </div>
      </template>

      <!-- DAY VIEW -->
      <template v-else-if="calView === 'day'">
        <div class="day-layout">
          <div class="day-main">
            <div v-if="cursorYmd === eventDate" class="event-mark big">♥ יום האירוע!</div>
            <div class="sec-head">
              <h3>במהלך היום <small>{{ dayUntimed.length }}</small></h3>
              <button class="gs-btn gs-btn-sm" type="button" @click="emitCreate(cursorYmd)">+ משימה ליום זה</button>
            </div>
            <div v-if="dayUntimed.length" class="day-items">
              <article
                v-for="t in dayUntimed"
                :key="t.id"
                class="cal-row"
                :class="[rowKindClass(t), { 'is-done': t.status === 'done', 'is-late': t.is_late }]"
              >
                <button
                  type="button"
                  class="cal-chk"
                  :class="{ done: t.status === 'done' }"
                  :aria-checked="t.status === 'done'"
                  @click="$emit('toggle', t)"
                >
                  <span v-if="t.status === 'done'">✓</span>
                </button>
                <div class="cal-row-main" @click="$emit('open', t)">
                  <b class="cal-row-title">{{ t.title }}</b>
                  <div class="cal-row-meta">
                    <span v-if="t.payment_id" class="pay-meta">
                      ₪{{ (t.est_cost || 0).toLocaleString("he-IL") }} · {{ t.payment_paid ? "שולם" : "ממתין לתשלום" }}
                    </span>
                    <button v-if="t.event_vendor_id && taskVendorLabel(t)" type="button" class="vlink" @click.stop="$emit('open-vendor', t)">
                      {{ taskVendorLabel(t) }}
                    </button>
                    <span v-else-if="t.vendor_name" class="vfree">{{ t.vendor_name }} · טקסט חופשי</span>
                    <span v-if="t.owner_label">{{ t.owner_label }}</span>
                  </div>
                </div>
              </article>
            </div>
            <p v-else class="empty-msg small">אין משימות ללא שעה.</p>

            <div class="sec-head mt">
              <h3>לפי שעה <small>{{ dayTimed.length }}</small></h3>
              <button class="gs-btn gs-btn-sm" type="button" @click="emitCreate(cursorYmd, '12:00', 'meeting')">+ פגישה</button>
            </div>
            <div class="hours-list">
              <div v-for="hr in dayHours" :key="hr.hour" class="hour-row" :class="{ filled: hr.tasks.length > 0 }">
                <span class="hour-lbl">{{ hr.label }}</span>
                <div class="hour-slot">
                  <template v-if="hr.tasks.length">
                    <article
                      v-for="t in hr.tasks"
                      :key="t.id"
                      class="cal-row"
                      :class="[rowKindClass(t), { 'is-done': t.status === 'done', 'is-late': t.is_late }]"
                    >
                      <button
                        type="button"
                        class="cal-chk"
                        :class="{ done: t.status === 'done' }"
                        @click="$emit('toggle', t)"
                      >
                        <span v-if="t.status === 'done'">✓</span>
                      </button>
                      <div class="cal-row-main" @click="$emit('open', t)">
                        <b class="cal-row-title">{{ t.due_time }} · {{ t.title }}</b>
                        <div class="cal-row-meta">
                          <span v-if="t.kind === 'meeting'">פגישה · {{ t.duration_minutes || 60 }} דק׳</span>
                          <span v-if="t.location">{{ t.location }}</span>
                          <button v-if="t.event_vendor_id && taskVendorLabel(t)" type="button" class="vlink" @click.stop="$emit('open-vendor', t)">
                            {{ taskVendorLabel(t) }}
                          </button>
                        </div>
                      </div>
                    </article>
                  </template>
                  <button v-else type="button" class="hour-add" @click="emitCreate(cursorYmd, hr.label)">
                    <span>+ הוספה בשעה {{ hr.label }}</span>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <aside class="day-side">
            <section class="sidebox">
              <h3>סיכום היום</h3>
              <div class="big-num">{{ dayDoneCount }}/{{ dayAllTasks.length }}</div>
              <p class="side-muted">משימות הושלמו ביום הזה</p>
              <div class="bar"><span :style="{ width: dayProgressPct + '%' }" /></div>
            </section>
            <section class="sidebox">
              <h3>משימות באיחור <span class="late-badge">{{ overdueTasks.length }}</span></h3>
              <div v-if="overdueTasks.length" class="side-list">
                <button v-for="t in overdueTasks.slice(0, 6)" :key="t.id" type="button" class="mini-line" @click="$emit('open', t)">
                  <b>{{ t.title }}</b>
                  <span>{{ formatShort(t.due_date || "") }}<template v-if="taskVendorLabel(t)"> · {{ taskVendorLabel(t) }}</template></span>
                </button>
              </div>
              <p v-else class="side-muted">אין משימות באיחור.</p>
            </section>
            <section class="sidebox">
              <h3>פגישות קרובות</h3>
              <div v-if="upcomingMeetings.length" class="side-list">
                <button v-for="t in upcomingMeetings" :key="t.id" type="button" class="mini-line" @click="$emit('open', t)">
                  <b>{{ t.title }}</b>
                  <span>{{ formatShort(t.due_date || "") }}<template v-if="t.due_time"> · {{ t.due_time }}</template><template v-if="taskVendorLabel(t)"> · {{ taskVendorLabel(t) }}</template></span>
                </button>
              </div>
              <p v-else class="side-muted">אין פגישות קרובות.</p>
            </section>
          </aside>
        </div>
      </template>

      <!-- YEAR VIEW -->
      <template v-else>
        <div class="year-grid">
          <section
            v-for="mo in yearMonths"
            :key="mo.key"
            class="ymonth"
            :class="{ current: mo.isCurrentMonth }"
          >
            <button type="button" class="ymonth-head" @click="openMonthView(mo.firstYmd)">
              <b>{{ mo.name }}</b>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
            </button>
            <div class="ysummary">
              <template v-if="mo.taskCount">
                {{ mo.taskCount }} משימות<template v-if="mo.payCount"> · {{ mo.payCount }} תשלומים</template>
                <span v-if="mo.lateCount" class="late-txt"> · {{ mo.lateCount }} באיחור</span>
              </template>
              <template v-else>אין משימות</template>
            </div>
            <div class="ygrid">
              <span v-for="s in weekdaysShort" :key="s" class="ywd">{{ s }}</span>
              <template v-for="(cell, idx) in mo.cells" :key="idx">
                <span v-if="!cell.inMonth" />
                <button
                  v-else
                  type="button"
                  class="yday"
                  :class="cell.cls"
                  :title="cell.title"
                  @click="openDayView(cell.ymd)"
                >
                  {{ cell.day }}
                </button>
              </template>
            </div>
          </section>
        </div>
      </template>
    </div>
  </section>
</template>

<script lang="ts">
import { computed, defineComponent, PropType, ref, watch } from "vue";
import type { CalendarViewMode, EventTask, TaskKind } from "@/helpers/tasks/types";
import { toYmd } from "@/helpers/tasks/dueDate";

const STORAGE_KEY = "ss_tasks_calendar_view";
const MONTHS_HE = ["ינואר", "פברואר", "מרץ", "אפריל", "מאי", "יוני", "יולי", "אוגוסט", "ספטמבר", "אוקטובר", "נובמבר", "דצמבר"];
const DAYS_HE = ["ראשון", "שני", "שלישי", "רביעי", "חמישי", "שישי", "שבת"];
const SHORT_HE = ["א׳", "ב׳", "ג׳", "ד׳", "ה׳", "ו׳", "ש׳"];

function parseYmd(s: string): Date {
  return new Date(s.slice(0, 10) + "T12:00:00");
}

function addDaysYmd(s: string, delta: number): string {
  const d = parseYmd(s);
  d.setDate(d.getDate() + delta);
  return toYmd(d);
}

function addMonthsYmd(s: string, delta: number): string {
  const d = parseYmd(s);
  const origDay = d.getDate();
  d.setDate(1);
  d.setMonth(d.getMonth() + delta);
  const maxDay = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
  d.setDate(Math.min(origDay, maxDay));
  return toYmd(d);
}

function weekStartYmd(s: string): string {
  const d = parseYmd(s);
  return addDaysYmd(s, -d.getDay());
}

function buildMonthGrid(year: number, month: number): { ymd: string; day: number; inMonth: boolean }[] {
  const first = new Date(year, month, 1, 12);
  const start = addDaysYmd(toYmd(first), -first.getDay());
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const total = Math.ceil((first.getDay() + daysInMonth) / 7) * 7;
  const out: { ymd: string; day: number; inMonth: boolean }[] = [];
  for (let i = 0; i < total; i++) {
    const ymd = addDaysYmd(start, i);
    const d = parseYmd(ymd);
    out.push({ ymd, day: d.getDate(), inMonth: d.getMonth() === month });
  }
  return out;
}

export default defineComponent({
  name: "TaskCalendar",
  props: {
    tasks: { type: Array as PropType<EventTask[]>, default: () => [] },
    eventDate: { type: String as PropType<string | null>, default: null },
    initialDay: { type: String as PropType<string | null>, default: null },
  },
  emits: ["open", "toggle", "create", "open-vendor"],
  setup(props, { emit }) {
    const todayYmd = toYmd(new Date());
    let savedMode: CalendarViewMode = "month";
    try {
      const raw = window.localStorage.getItem(STORAGE_KEY);
      if (raw === "day" || raw === "week" || raw === "month" || raw === "year") {
        savedMode = raw;
      }
    } catch {
      // ignore storage errors
    }

    const calView = ref<CalendarViewMode>(savedMode);
    const cursorYmd = ref<string>(props.initialDay || props.eventDate || todayYmd);
    const selectedYmd = ref<string>(props.initialDay || props.eventDate || todayYmd);
    const showPayments = ref(true);
    const showMeetings = ref(true);
    const initializedFromEvent = ref(false);

    // Default to event month (Gal's choice #3), unless an explicit initialDay was passed.
    watch(
      () => props.eventDate,
      (iso) => {
        if (!iso || initializedFromEvent.value || props.initialDay) return;
        initializedFromEvent.value = true;
        cursorYmd.value = iso.slice(0, 10);
        selectedYmd.value = iso.slice(0, 10);
      },
      { immediate: true }
    );

    watch(
      () => props.initialDay,
      (iso) => {
        if (!iso) return;
        cursorYmd.value = iso.slice(0, 10);
        selectedYmd.value = iso.slice(0, 10);
      }
    );

    const calModes: { id: CalendarViewMode; label: string }[] = [
      { id: "day", label: "יום" },
      { id: "week", label: "שבוע" },
      { id: "month", label: "חודש" },
      { id: "year", label: "שנה" },
    ];

    function setCalView(mode: CalendarViewMode) {
      if (calView.value === "month") {
        cursorYmd.value = selectedYmd.value;
      }
      calView.value = mode;
      selectedYmd.value = cursorYmd.value;
      try {
        window.localStorage.setItem(STORAGE_KEY, mode);
      } catch {
        // ignore
      }
    }

    function shift(delta: number) {
      if (calView.value === "day") {
        cursorYmd.value = addDaysYmd(cursorYmd.value, delta);
      } else if (calView.value === "week") {
        cursorYmd.value = addDaysYmd(cursorYmd.value, delta * 7);
      } else if (calView.value === "month") {
        cursorYmd.value = addMonthsYmd(cursorYmd.value, delta);
      } else {
        cursorYmd.value = addMonthsYmd(cursorYmd.value, delta * 12);
      }
      selectedYmd.value = cursorYmd.value;
    }

    function goToday() {
      cursorYmd.value = todayYmd;
      selectedYmd.value = todayYmd;
    }

    function goEventDate() {
      if (!props.eventDate) return;
      cursorYmd.value = props.eventDate.slice(0, 10);
      selectedYmd.value = cursorYmd.value;
    }

    function selectDay(ymd: string) {
      selectedYmd.value = ymd;
      cursorYmd.value = ymd;
    }

    function openDayView(ymd: string) {
      cursorYmd.value = ymd;
      selectedYmd.value = ymd;
      calView.value = "day";
    }

    function openMonthView(firstYmd: string) {
      const target = firstYmd.slice(0, 7) === todayYmd.slice(0, 7) ? todayYmd : firstYmd;
      cursorYmd.value = target;
      selectedYmd.value = target;
      calView.value = "month";
    }

    function emitCreate(date: string, dueTime?: string, kind: TaskKind = "task") {
      emit("create", {
        pinned_due_date: date,
        due_time: dueTime || null,
        kind,
      });
    }

    const visibleTasks = computed(() => {
      return props.tasks.filter((t) => {
        if (!showPayments.value && t.payment_id) return false;
        if (!showMeetings.value && t.kind === "meeting") return false;
        return true;
      });
    });

    const byDate = computed(() => {
      const map: Record<string, EventTask[]> = {};
      for (const t of visibleTasks.value) {
        if (!t.due_date) continue;
        const k = t.due_date.slice(0, 10);
        if (!map[k]) map[k] = [];
        map[k].push(t);
      }
      for (const k of Object.keys(map)) {
        map[k].sort((a, b) => (a.due_time || "99:99").localeCompare(b.due_time || "99:99") || a.id - b.id);
      }
      return map;
    });

    function formatShort(ymd: string): string {
      if (!ymd) return "";
      const d = parseYmd(ymd);
      return String(d.getDate()).padStart(2, "0") + "/" + String(d.getMonth() + 1).padStart(2, "0") + "/" + d.getFullYear();
    }

    function formatDayFull(ymd: string): string {
      if (!ymd) return "";
      const d = parseYmd(ymd);
      return "יום " + DAYS_HE[d.getDay()] + ", " + d.getDate() + " ב" + MONTHS_HE[d.getMonth()] + " " + d.getFullYear();
    }

    const periodTitle = computed(() => {
      const d = parseYmd(cursorYmd.value);
      if (calView.value === "day") return formatDayFull(cursorYmd.value);
      if (calView.value === "month") return MONTHS_HE[d.getMonth()] + " " + d.getFullYear();
      if (calView.value === "year") return String(d.getFullYear());
      const a = weekStartYmd(cursorYmd.value);
      const b = addDaysYmd(a, 6);
      const da = parseYmd(a);
      const db = parseYmd(b);
      if (da.getMonth() === db.getMonth()) {
        return da.getDate() + "–" + db.getDate() + " ב" + MONTHS_HE[da.getMonth()] + " " + da.getFullYear();
      }
      const yA = da.getFullYear() !== db.getFullYear() ? " " + da.getFullYear() : "";
      return da.getDate() + " ב" + MONTHS_HE[da.getMonth()] + yA + " – " + db.getDate() + " ב" + MONTHS_HE[db.getMonth()] + " " + db.getFullYear();
    });

    const unitLabel = computed(() => ({ day: "יום", week: "שבוע", month: "חודש", year: "שנה" }[calView.value]));
    const prevLabel = computed(() => unitLabel.value + " קודם");
    const nextLabel = computed(() => unitLabel.value + " הבא");

    const monthCells = computed(() => {
      const d = parseYmd(cursorYmd.value);
      return buildMonthGrid(d.getFullYear(), d.getMonth()).map((c) => {
        const list = byDate.value[c.ymd] || [];
        return {
          ...c,
          tasks: list,
          visibleTasks: list.length > 3 ? list.slice(0, 2) : list,
          overflowCount: list.length > 3 ? list.length - 2 : 0,
        };
      });
    });

    const selectedDayTasks = computed(() => byDate.value[selectedYmd.value] || []);

    const weekDays = computed(() => {
      const start = weekStartYmd(cursorYmd.value);
      return Array.from({ length: 7 }, (_, i) => {
        const ymd = addDaysYmd(start, i);
        const d = parseYmd(ymd);
        const list = byDate.value[ymd] || [];
        return {
          ymd,
          dayNum: d.getDate(),
          dayName: DAYS_HE[d.getDay()],
          shortName: SHORT_HE[d.getDay()],
          monthName: MONTHS_HE[d.getMonth()],
          tasks: list,
          untimed: list.filter((t) => !t.due_time),
          timed: list.filter((t) => !!t.due_time),
        };
      });
    });

    const dayAllTasks = computed(() => byDate.value[cursorYmd.value] || []);
    const dayUntimed = computed(() => dayAllTasks.value.filter((t) => !t.due_time));
    const dayTimed = computed(() => dayAllTasks.value.filter((t) => !!t.due_time));
    const dayDoneCount = computed(() => dayAllTasks.value.filter((t) => t.status === "done").length);
    const dayProgressPct = computed(() =>
      dayAllTasks.value.length ? Math.round((100 * dayDoneCount.value) / dayAllTasks.value.length) : 0
    );

    const dayHours = computed(() => {
      const hrs = [9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21];
      for (const t of dayTimed.value) {
        const h = Number((t.due_time || "").slice(0, 2));
        if (!Number.isNaN(h) && !hrs.includes(h)) hrs.push(h);
      }
      hrs.sort((a, b) => a - b);
      return hrs.map((h) => ({
        hour: h,
        label: String(h).padStart(2, "0") + ":00",
        tasks: dayTimed.value.filter((t) => Number((t.due_time || "").slice(0, 2)) === h),
      }));
    });

    const overdueTasks = computed(() => props.tasks.filter((t) => t.is_late));
    const upcomingMeetings = computed(() =>
      props.tasks
        .filter((t) => t.kind === "meeting" && t.status !== "done" && t.due_date && t.due_date >= cursorYmd.value)
        .sort((a, b) => (a.due_date || "").localeCompare(b.due_date || "") || (a.due_time || "").localeCompare(b.due_time || ""))
        .slice(0, 4)
    );

    const yearMonths = computed(() => {
      const year = parseYmd(cursorYmd.value).getFullYear();
      return MONTHS_HE.map((name, m) => {
        const prefix = year + "-" + String(m + 1).padStart(2, "0");
        const monthTasks = visibleTasks.value.filter((t) => (t.due_date || "").startsWith(prefix));
        const grid = buildMonthGrid(year, m).map((c) => {
          if (!c.inMonth) return { ...c, cls: "", title: "" };
          const at = byDate.value[c.ymd] || [];
          let cls = "";
          if (c.ymd === todayYmd) cls = "today";
          else if (c.ymd === props.eventDate) cls = "is-event";
          else if (at.some((t) => t.is_late)) cls = "late";
          else if (at.some((t) => t.status !== "done")) cls = "has";
          else if (at.length) cls = "finished";
          return {
            ...c,
            cls,
            title: formatDayFull(c.ymd) + (at.length ? " · " + at.length + " משימות" : ""),
          };
        });
        return {
          key: prefix,
          firstYmd: prefix + "-01",
          name,
          isCurrentMonth: todayYmd.startsWith(prefix),
          taskCount: monthTasks.length,
          payCount: monthTasks.filter((t) => !!t.payment_id).length,
          lateCount: monthTasks.filter((t) => t.is_late).length,
          cells: grid,
        };
      });
    });

    function taskVendorLabel(t: EventTask): string {
      return t.event_vendor?.name || t.vendor_name || "";
    }

    function rowKindClass(t: EventTask): string {
      if (t.payment_id) return "pay";
      if (t.kind === "meeting") return "meet";
      return "task";
    }

    function chipClass(t: EventTask) {
      return {
        pay: !!t.payment_id,
        meet: !t.payment_id && t.kind === "meeting",
        late: t.is_late,
        done: t.status === "done",
      };
    }

    function dotClass(t: EventTask): string {
      if (t.is_late) return "late";
      if (t.payment_id) return "pay";
      if (t.kind === "meeting") return "meet";
      return "task";
    }

    return {
      todayYmd,
      calView,
      cursorYmd,
      selectedYmd,
      showPayments,
      showMeetings,
      calModes,
      weekdaysFull: DAYS_HE,
      weekdaysShort: SHORT_HE,
      periodTitle,
      prevLabel,
      nextLabel,
      monthCells,
      selectedDayTasks,
      weekDays,
      dayAllTasks,
      dayUntimed,
      dayTimed,
      dayDoneCount,
      dayProgressPct,
      dayHours,
      overdueTasks,
      upcomingMeetings,
      yearMonths,
      setCalView,
      shift,
      goToday,
      goEventDate,
      selectDay,
      openDayView,
      openMonthView,
      emitCreate,
      formatShort,
      formatDayFull,
      taskVendorLabel,
      rowKindClass,
      chipClass,
      dotClass,
    };
  },
});
</script>

<style scoped lang="scss">
.tcal {
  overflow: hidden;
}
.tcal-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  padding: 14px 16px 10px;
  flex-wrap: wrap;
}
.tcal-nav {
  display: flex;
  align-items: center;
  gap: 7px;
  min-width: 0;
  flex-wrap: wrap;
}
.tcal-title {
  margin: 0;
  margin-inline-start: 6px;
  font-size: 1.2rem;
  font-weight: 700;
  color: #161310;
}
.tcal-icon-btn {
  width: 34px;
  padding: 0;
}
.tcal-today-btn {
  background: #f1e4cc;
  color: #3e2b0e;
  border-color: #d9c29b;
  &:hover {
    background: #e6d3ae;
  }
}
.tcal-seg {
  display: inline-flex;
  background: #fff;
  border-radius: 10px;
  border: 1px solid rgba(22, 19, 16, 0.12);
  padding: 2px;
  gap: 2px;
  button {
    border: 0;
    background: transparent;
    color: #161310;
    padding: 6px 12px;
    border-radius: 8px;
    font: inherit;
    font-size: 13.5px;
    cursor: pointer;
    &:hover {
      background: #efe7db;
    }
    &.on,
    &.on:hover {
      background: #2c241c;
      color: #fff;
      font-weight: 700;
    }
  }
}
.tcal-sub {
  padding: 0 16px 12px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  border-bottom: 1px solid rgba(22, 19, 16, 0.1);
}
.tcal-legend {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  font-size: 12px;
  color: #5e564e;
  > span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
  }
}
.lg {
  display: inline-block;
  width: 9px;
  height: 9px;
  border-radius: 3px;
  flex: none;
  &.task { background: #b99b70; }
  &.pay { background: #47785c; }
  &.meet { background: #596b91; }
  &.late { background: #b1433c; }
  &.event { background: #2c241c; }
}
.tcal-opts {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  font-size: 12.5px;
}
.tcal-chk {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  cursor: pointer;
}
.tcal-body {
  padding: 14px 16px 16px;
}

/* Month */
.month-grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 5px;
}
.wd {
  text-align: center;
  font-size: 12.5px;
  color: #5e564e;
  font-weight: 600;
  padding: 2px 0 4px;
}
.wd-short { display: none; }
.mday {
  min-height: 96px;
  border: 1px solid rgba(22, 19, 16, 0.08);
  border-radius: 10px;
  background: #fff;
  cursor: pointer;
  padding: 5px;
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
  &.has { background: #faf5ed; }
  &.outside {
    background: #f0ece6;
    .daynum { color: #6e655b; }
  }
  &:hover { border-color: #8c7356; }
  &.selected {
    border-color: #6b5344;
    box-shadow: inset 0 0 0 1px #6b5344;
  }
  &.today .daynum {
    background: #2c241c;
    color: #fff;
  }
}
.day-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.daynum {
  border: 0;
  background: transparent;
  color: #161310;
  font-weight: 700;
  font-size: 13px;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  padding: 0;
  display: grid;
  place-items: center;
  cursor: pointer;
}
.dayadd {
  border: 0;
  background: transparent;
  color: #5e564e;
  width: 22px;
  height: 22px;
  border-radius: 6px;
  font-size: 15px;
  line-height: 1;
  opacity: 0;
  cursor: pointer;
  &:hover { background: #e8e0d4; color: #161310; }
}
.mday:hover .dayadd,
.dayadd:focus-visible { opacity: 1; }
.desktop-chips {
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
}
.mobile-dots { display: none; }
.tchip {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 2px;
  width: 100%;
  min-width: 0;
  text-align: start;
  border: 0;
  border-inline-start: 3px solid #9e7c4b;
  background: #f1e7d6;
  color: #30251a;
  border-radius: 6px;
  padding: 3px 6px;
  font: inherit;
  font-size: 11.5px;
  line-height: 1.35;
  cursor: pointer;
  * { color: inherit; }
  &:hover { background: #e7d8bf; }
  &.pay {
    background: #e0efe5;
    border-inline-start-color: #367357;
    color: #16472e;
    &:hover { background: #cfe4d7; }
  }
  &.meet {
    background: #e5e9f4;
    border-inline-start-color: #536795;
    color: #273657;
    &:hover { background: #d5dcec; }
  }
  &.late {
    background: #f9e4e1;
    border-inline-start-color: #a83c35;
    color: #831f1c;
    &:hover { background: #f2d3ce; }
  }
  &.done .tchip-title { text-decoration: line-through; }
  small {
    font-size: 10.5px;
    opacity: 0.85;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
}
.tchip-title {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.more-btn {
  border: 0;
  background: transparent;
  color: #493722;
  font: inherit;
  font-size: 11.5px;
  font-weight: 700;
  text-align: start;
  text-decoration: underline;
  padding: 1px 4px;
  cursor: pointer;
}
.event-mark {
  display: block;
  background: #2c241c;
  color: #fff;
  border-radius: 6px;
  padding: 2px 6px;
  font-size: 11.5px;
  font-weight: 700;
  &.big {
    padding: 10px 12px;
    font-size: 15px;
    margin-bottom: 14px;
  }
}
.selected-day {
  margin-top: 16px;
  border-top: 1px solid rgba(22, 19, 16, 0.1);
  padding-top: 14px;
}
.sec-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 10px;
  h3 {
    margin: 0;
    font-size: 15.5px;
    display: flex;
    align-items: center;
    gap: 6px;
    small { font-weight: 400; color: #5e564e; font-size: 13px; }
  }
}
.sec-actions { display: flex; gap: 6px; flex-wrap: wrap; }
.today-pill {
  background: #2c241c;
  color: #fff;
  border-radius: 999px;
  padding: 1px 8px;
  font-size: 11.5px;
  font-weight: 700;
}
.cal-row {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 12px;
  background: #fff;
  border-radius: 10px;
  border: 1px solid rgba(22, 19, 16, 0.08);
  margin-bottom: 6px;
  &.pay { border-inline-start: 3px solid #47785c; }
  &.meet { border-inline-start: 3px solid #596b91; }
  &.is-late { border-inline-start: 3px solid #b1433c; }
  &.is-done .cal-row-title { text-decoration: line-through; color: #5e564e; font-weight: 500; }
}
.cal-chk {
  width: 24px;
  height: 24px;
  flex: none;
  border-radius: 50%;
  border: 2px solid #8e806e;
  background: #fff;
  color: #fff;
  display: grid;
  place-items: center;
  cursor: pointer;
  margin-top: 1px;
  &.done {
    background: #2f6b4f;
    border-color: #2f6b4f;
    color: #fff;
    span { color: #fff; }
  }
}
.cal-row-main {
  flex: 1;
  min-width: 0;
  cursor: pointer;
}
.cal-row-title {
  display: block;
  font-size: 14px;
}
.cal-row-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
  margin-top: 3px;
  font-size: 12px;
  color: #5e564e;
}
.pay-meta { color: #1d5c3a; font-weight: 700; }
.vlink {
  border: 0;
  background: transparent;
  padding: 0;
  color: #4b3926;
  font: inherit;
  font-weight: 600;
  text-decoration: underline;
  cursor: pointer;
}
.vfree { color: #5e564e; }
.empty-msg {
  color: #5e564e;
  text-align: center;
  padding: 18px 8px;
  margin: 0;
  &.small { text-align: start; padding: 6px 0; font-size: 13px; }
}

/* Week */
.week-strip { display: none; }
.week-grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 6px;
}
.wday {
  border: 1px solid rgba(22, 19, 16, 0.11);
  border-radius: 12px;
  background: #fff;
  min-height: 360px;
  min-width: 0;
  overflow: hidden;
  header {
    background: #f7f1e8;
    padding: 6px;
    button {
      width: 100%;
      border: 0;
      background: transparent;
      color: #161310;
      display: flex;
      flex-direction: column;
      align-items: center;
      border-radius: 8px;
      padding: 4px;
      cursor: pointer;
      &:hover { background: #e8dfd2; }
    }
    span { font-size: 12px; color: #5e564e; }
    b { font-size: 20px; line-height: 1.3; }
    small { font-size: 11px; color: #5e564e; }
  }
  &.today {
    border-color: #6b5344;
    header {
      background: #2c241c;
      button, span, b, small { color: #fff; }
      button:hover { background: #43372d; }
    }
  }
}
.wcontent {
  padding: 6px;
  display: flex;
  flex-direction: column;
  gap: 6px;
  .tchip { padding: 6px; }
  .tchip-title { white-space: normal; }
}
.wlabel { font-size: 11px; color: #5e564e; font-weight: 600; margin-top: 2px; }
.noitems { font-size: 12px; text-align: center; color: #5e564e; margin: 12px 0; }
.wadd {
  border: 1px dashed #b6a895;
  background: transparent;
  color: #4d4033;
  border-radius: 7px;
  padding: 4px;
  font: inherit;
  font-size: 12px;
  cursor: pointer;
  &:hover { background: #eee5d8; color: #161310; }
}

/* Day */
.day-layout {
  display: grid;
  grid-template-columns: minmax(0, 1.8fr) minmax(240px, 1fr);
  gap: 16px;
}
.mt { margin-top: 16px; }
.hour-row {
  display: grid;
  grid-template-columns: 48px minmax(0, 1fr);
  gap: 8px;
  border-top: 1px solid rgba(22, 19, 16, 0.09);
  min-height: 38px;
}
.hour-lbl {
  font-size: 12px;
  color: #5e564e;
  padding-top: 8px;
  direction: ltr;
  text-align: right;
}
.hour-add {
  width: 100%;
  min-height: 36px;
  border: 0;
  background: transparent;
  text-align: start;
  color: #5e564e;
  font: inherit;
  font-size: 12px;
  padding: 0 8px;
  cursor: pointer;
  span { visibility: hidden; }
  &:hover, &:focus-visible {
    background: #f2ebdf;
    color: #161310;
    span { visibility: visible; }
  }
}
.day-side {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.sidebox {
  background: #f7f3ec;
  border: 1px solid rgba(22, 19, 16, 0.1);
  border-radius: 14px;
  padding: 14px;
  h3 {
    margin: 0 0 8px;
    font-size: 15px;
    display: flex;
    align-items: center;
    gap: 6px;
  }
}
.big-num { font-size: 26px; font-weight: 700; }
.side-muted { font-size: 12.5px; color: #5e564e; margin: 0 0 8px; }
.late-badge {
  background: #f8e2e2;
  color: #8a1c28;
  border-radius: 999px;
  padding: 1px 8px;
  font-size: 11.5px;
  font-weight: 700;
}
.bar {
  height: 7px;
  background: #e8e0d4;
  border-radius: 99px;
  overflow: hidden;
  span { display: block; height: 100%; background: #8a6736; border-radius: 99px; }
}
.mini-line {
  display: block;
  width: 100%;
  text-align: start;
  border: 0;
  border-bottom: 1px solid rgba(22, 19, 16, 0.09);
  background: transparent;
  padding: 7px 0;
  font: inherit;
  cursor: pointer;
  &:last-child { border-bottom: 0; }
  b, span { display: block; }
  b { font-size: 13px; }
  span { font-size: 11.5px; color: #5e564e; }
  &:hover { background: #eee6da; }
}

/* Year */
.year-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
}
.ymonth {
  border: 1px solid rgba(22, 19, 16, 0.11);
  border-radius: 13px;
  padding: 10px;
  background: #fff;
  min-width: 0;
  &.current { border: 2px solid #8a6736; padding: 9px; }
}
.ymonth-head {
  display: flex;
  width: 100%;
  justify-content: space-between;
  align-items: center;
  border: 0;
  background: transparent;
  color: #161310;
  padding: 3px 4px;
  border-radius: 7px;
  font: inherit;
  font-size: 15px;
  cursor: pointer;
  &:hover { background: #eee5d8; }
}
.ysummary {
  font-size: 11.5px;
  color: #5e564e;
  padding: 2px 4px 8px;
  min-height: 26px;
}
.late-txt { color: #8a1c28; font-weight: 700; }
.ygrid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 2px;
  text-align: center;
}
.ywd { font-size: 10.5px; color: #5e564e; padding-bottom: 2px; }
.yday {
  border: 0;
  background: transparent;
  color: #161310;
  font: inherit;
  font-size: 11.5px;
  height: 26px;
  padding: 0;
  border-radius: 6px;
  display: grid;
  place-items: center;
  cursor: pointer;
  &:hover { background: #e8dfd2; }
  &.has { background: #f1e4cc; color: #3e2b0e; font-weight: 700; }
  &.late { background: #f8e2e2; color: #8a1c28; font-weight: 700; text-decoration: underline; }
  &.finished { background: #dff1e5; color: #14502f; }
  &.is-event { background: #c9a36a; color: #161310; font-weight: 800; box-shadow: inset 0 0 0 2px #5c4210; }
  &.today, &.today:hover { background: #2c241c; color: #fff; font-weight: 700; }
}

@media (max-width: 1100px) {
  .year-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

@media (max-width: 700px) {
  .tcal-head { padding: 10px 10px 8px; gap: 8px; }
  .tcal-nav { width: 100%; }
  .tcal-title { font-size: 16px; margin-inline-start: 0; flex: 1 1 100%; order: -1; }
  .tcal-switch, .tcal-seg { width: 100%; display: flex; }
  .tcal-seg button { flex: 1; padding: 6px 4px; }
  .tcal-sub { padding: 0 10px 10px; gap: 8px; }
  .tcal-opts { width: 100%; justify-content: space-between; }
  .tcal-body { padding: 10px 6px 12px; }

  .wd-full { display: none; }
  .wd-short { display: inline; }
  .month-grid { gap: 3px; }
  .mday { min-height: 56px; padding: 3px 1px; align-items: center; border-radius: 7px; }
  .day-top { justify-content: center; width: 100%; }
  .dayadd, .desktop-chips { display: none; }
  .mobile-dots {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 2px;
    flex-wrap: wrap;
    .lg { width: 5px; height: 5px; border-radius: 50%; }
    small { font-size: 10px; color: #3f352b; margin-inline-start: 2px; }
  }
  .mday .event-mark { font-size: 9px; padding: 0 2px; }

  .week-strip {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 3px;
    margin-bottom: 10px;
    button {
      border: 1px solid rgba(22, 19, 16, 0.12);
      background: #fff;
      color: #161310;
      border-radius: 9px;
      padding: 5px 0;
      display: flex;
      flex-direction: column;
      align-items: center;
      font: inherit;
      font-size: 12px;
      small { font-size: 10px; color: #5e564e; }
      &.today {
        background: #2c241c;
        color: #fff;
        span, b, small { color: #fff; }
      }
    }
  }
  .week-grid { grid-template-columns: 1fr; gap: 8px; }
  .wday {
    min-height: 0;
    display: grid;
    grid-template-columns: 72px minmax(0, 1fr);
    header { display: flex; align-items: center; padding: 5px; }
  }

  .day-layout { grid-template-columns: 1fr; }
  .hour-row { grid-template-columns: 44px minmax(0, 1fr); gap: 4px; }
  .hour-add span { visibility: visible; }

  .year-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 7px; }
  .ymonth { padding: 7px 5px; }
  .yday { height: 22px; font-size: 11px; }
}
</style>
