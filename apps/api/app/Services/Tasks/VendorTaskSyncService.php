<?php

namespace App\Services\Tasks;

use App\Models\Event;
use App\Models\EventBudgetPayment;
use App\Models\EventTask;
use App\Models\EventVendor;
use App\Models\EventVendorGeneratedTask;
use Carbon\Carbon;

/** Handles vendor-task linking, backfill, status-based task suggestions, and overview counts. */
class VendorTaskSyncService
{
    public const VENDOR_TO_TASK_CATEGORY = [
        'venue' => 'venue',
        'catering' => 'food',
        'photo' => 'media',
        'video' => 'media',
        'dj' => 'music',
        'band' => 'music',
        'sound' => 'music',
        'flowers' => 'decor',
        'makeup' => 'attire',
        'attractions' => 'music',
        'cake' => 'food',
        'print' => 'guests',
    ];

    public static function normalizeName(?string $name): string
    {
        $s = trim((string) $name);
        if ($s === '') {
            return '';
        }
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        $s = str_replace(['״', '“', '”'], '"', $s);
        $s = str_replace(['׳', '’', '‘'], "'", $s);

        return mb_strtolower($s, 'UTF-8');
    }

    /**
     * Auto-links free-text tasks in the event whose normalized vendor_name matches the vendor exactly,
     * only when there is a single event vendor with that normalized name.
     * Never touches tasks that were manually unlinked or whose prior vendor was removed.
     *
     * @return array{count: int, task_ids: int[]}
     */
    public function autoLinkFreeTasksForVendor(EventVendor $ev, int $eventId): array
    {
        $ev->loadMissing('vendor');
        $target = self::normalizeName($ev->displayName());
        if ($target === '') {
            return ['count' => 0, 'task_ids' => []];
        }

        $allVendors = EventVendor::where('event_id', $eventId)->with('vendor:id,name')->get();
        $sameNameCount = $allVendors->filter(fn (EventVendor $row) => self::normalizeName($row->displayName()) === $target)->count();
        if ($sameNameCount !== 1) {
            return ['count' => 0, 'task_ids' => []];
        }

        $candidates = EventTask::where('event_id', $eventId)
            ->whereNull('event_vendor_id')
            ->whereNotNull('vendor_name')
            ->where('vendor_name', '!=', '')
            ->get();

        $linkedIds = [];
        $display = $ev->displayName();
        foreach ($candidates as $task) {
            if (in_array($task->vendor_link_state, [EventTask::LINK_UNLINKED, EventTask::LINK_REMOVED], true)) {
                continue;
            }
            if (self::normalizeName($task->vendor_name) !== $target) {
                continue;
            }
            $task->event_vendor_id = $ev->id;
            $task->vendor_name = $display;
            $task->vendor_link_state = EventTask::LINK_LINKED;
            $task->save();
            $linkedIds[] = (int) $task->id;
        }

        return ['count' => count($linkedIds), 'task_ids' => $linkedIds];
    }

    /**
     * Backfills one event: links payment tasks through budget expenses and links exact free-text vendor names.
     *
     * @return array{payment_tasks_linked: int, free_tasks_linked: int}
     */
    public function backfillEvent(int $eventId): array
    {
        $paymentLinked = 0;
        $vendors = EventVendor::where('event_id', $eventId)->with('vendor:id,name')->get();
        $byExpense = $vendors->filter(fn (EventVendor $v) => $v->budget_expense_id !== null)->keyBy('budget_expense_id');

        if ($byExpense->isNotEmpty()) {
            $payments = EventBudgetPayment::whereIn('expense_id', $byExpense->keys()->all())
                ->whereNotNull('task_id')
                ->get();
            foreach ($payments as $p) {
                $ev = $byExpense->get($p->expense_id);
                if (!$ev) {
                    continue;
                }
                $task = EventTask::where('event_id', $eventId)->where('id', $p->task_id)->first();
                if ($task && $task->event_vendor_id === null) {
                    $task->event_vendor_id = $ev->id;
                    $task->vendor_name = $ev->displayName();
                    $task->vendor_link_state = EventTask::LINK_LINKED;
                    $task->save();
                    $paymentLinked++;
                }
            }
        }

        $freeLinked = 0;
        foreach ($vendors as $ev) {
            $res = $this->autoLinkFreeTasksForVendor($ev, $eventId);
            $freeLinked += $res['count'];
        }

        return [
            'payment_tasks_linked' => $paymentLinked,
            'free_tasks_linked' => $freeLinked,
        ];
    }

    /**
     * Status-based task suggestions and category-matching existing tasks for one event vendor.
     */
    public function suggestionsForVendor(Event $event, EventVendor $ev): array
    {
        $ev->loadMissing(['vendor.category', 'budgetExpense.payments']);
        $today = Carbon::today();
        $eventDate = $event->starts_at ? Carbon::parse($event->starts_at)->startOfDay() : $today->copy()->addMonths(3);
        $name = $ev->displayName();
        $catKey = $ev->categoryKey();
        $taskCat = self::VENDOR_TO_TASK_CATEGORY[$catKey ?? ''] ?? 'plan';

        if ($ev->status === EventVendor::STATUS_DECLINED) {
            $openTasks = EventTask::where('event_id', $event->id)
                ->where('event_vendor_id', $ev->id)
                ->where('status', '!=', EventTask::STATUS_DONE)
                ->orderBy('due_date')
                ->get()
                ->map(fn (EventTask $t) => [
                    'id' => $t->id,
                    'title' => $t->title,
                    'due_date' => $t->due_date?->toDateString(),
                    'has_payment' => EventBudgetPayment::where('task_id', $t->id)->exists(),
                ])->values()->all();

            return [
                'status' => $ev->status,
                'vendor_name' => $name,
                'suggestions' => [],
                'category_candidates' => [],
                'open_tasks_to_review' => $openTasks,
            ];
        }

        $defs = [
            EventVendor::STATUS_SAVED => [
                ['key' => 'request', 'title' => 'בקשת הצעת מחיר', 'due_date' => $today->copy()->addDays(2)->toDateString(), 'is_deposit' => false],
            ],
            EventVendor::STATUS_SENT => [
                ['key' => 'follow', 'title' => 'מעקב אחרי הפנייה', 'due_date' => $today->copy()->addDays(3)->toDateString(), 'is_deposit' => false],
            ],
            EventVendor::STATUS_QUOTE => [
                ['key' => 'compare', 'title' => 'בדיקת הצעת המחיר', 'due_date' => $today->copy()->addDays(3)->toDateString(), 'is_deposit' => false],
            ],
            EventVendor::STATUS_BOOKED => [
                ['key' => 'contract', 'title' => 'חתימה על חוזה', 'due_date' => $today->copy()->addDays(2)->toDateString(), 'is_deposit' => false],
                ['key' => 'deposit', 'title' => 'תשלום מקדמה', 'due_date' => $today->copy()->addDays(3)->toDateString(), 'is_deposit' => true],
                ['key' => 'final', 'title' => 'אישור פרטים אחרונים', 'due_date' => $eventDate->copy()->subDays(7)->toDateString(), 'is_deposit' => false],
            ],
        ];

        $generatedKeys = EventVendorGeneratedTask::where('event_vendor_id', $ev->id)
            ->pluck('template_key')
            ->all();
        $existingKeys = EventTask::where('event_id', $event->id)
            ->where('event_vendor_id', $ev->id)
            ->whereNotNull('vendor_template_key')
            ->pluck('vendor_template_key')
            ->all();
        $usedKeys = array_unique(array_merge($generatedKeys, $existingKeys));

        $hasDepositPayment = false;
        if ($ev->budgetExpense) {
            foreach ($ev->budgetExpense->payments as $p) {
                if (mb_stripos((string) $p->label, 'מקדמה') !== false) {
                    $hasDepositPayment = true;
                    break;
                }
            }
        }

        $suggestions = [];
        foreach ($defs[$ev->status] ?? [] as $d) {
            if (in_array($d['key'], $usedKeys, true)) {
                continue;
            }
            $suggestions[] = [
                'key' => $d['key'],
                'title' => $d['title'] . ' · ' . $name,
                'short_title' => $d['title'],
                'category' => $taskCat,
                'due_date' => $d['due_date'],
                'is_deposit' => $d['is_deposit'],
                'already_has_deposit_payment' => $d['is_deposit'] && $hasDepositPayment,
            ];
        }

        $candidates = [];
        if ($catKey) {
            $candidates = EventTask::where('event_id', $event->id)
                ->whereNull('event_vendor_id')
                ->where(function ($q) {
                    $q->whereNull('vendor_name')->orWhere('vendor_name', '');
                })
                ->where('vendor_category', $catKey)
                ->where('status', '!=', EventTask::STATUS_DONE)
                ->orderBy('due_date')
                ->get(['id', 'title', 'due_date', 'category'])
                ->map(fn (EventTask $t) => [
                    'id' => $t->id,
                    'title' => $t->title,
                    'due_date' => $t->due_date?->toDateString(),
                    'category' => $t->category,
                ])->values()->all();
        }

        return [
            'status' => $ev->status,
            'vendor_name' => $name,
            'suggestions' => $suggestions,
            'category_candidates' => $candidates,
            'open_tasks_to_review' => [],
        ];
    }

    /**
     * Applies selected suggestions, links selected template tasks, or detaches open tasks (when declined).
     */
    public function applySuggestions(Event $event, EventVendor $ev, int $userId, array $data, EventTaskService $taskService): array
    {
        $ev->loadMissing('vendor.category');
        $available = $this->suggestionsForVendor($event, $ev);
        $byKey = [];
        foreach ($available['suggestions'] as $s) {
            $byKey[$s['key']] = $s;
        }

        $created = [];
        foreach ((array) ($data['create_keys'] ?? []) as $key) {
            $key = (string) $key;
            if (!isset($byKey[$key]) || !empty($byKey[$key]['already_has_deposit_payment'])) {
                continue;
            }
            $s = $byKey[$key];
            $taskArr = $taskService->create($event->id, $userId, [
                'title' => $s['title'],
                'category' => $s['category'],
                'pinned_due_date' => $s['due_date'],
                'offset_value' => 0,
                'offset_unit' => 'day',
                'offset_dir' => 'on',
                'event_vendor_id' => $ev->id,
                'vendor_name' => $ev->displayName(),
                'vendor_link_state' => EventTask::LINK_LINKED,
                'vendor_template_key' => $key,
                'source' => EventTask::SOURCE_TEMPLATE,
                'priority' => $key === 'contract' ? 'high' : 'medium',
            ]);
            EventVendorGeneratedTask::updateOrCreate(
                ['event_vendor_id' => $ev->id, 'template_key' => $key],
                ['task_id' => $taskArr['id']]
            );
            $created[] = $taskArr;
        }

        $linked = [];
        foreach ((array) ($data['link_task_ids'] ?? []) as $tid) {
            $t = EventTask::where('event_id', $event->id)->where('id', (int) $tid)->first();
            if ($t) {
                $t->event_vendor_id = $ev->id;
                $t->vendor_name = $ev->displayName();
                $t->vendor_link_state = EventTask::LINK_LINKED;
                $t->save();
                $linked[] = $t->id;
            }
        }

        $detached = [];
        foreach ((array) ($data['detach_task_ids'] ?? []) as $tid) {
            $t = EventTask::where('event_id', $event->id)
                ->where('id', (int) $tid)
                ->where('event_vendor_id', $ev->id)
                ->first();
            if ($t && !EventBudgetPayment::where('task_id', $t->id)->exists()) {
                $t->event_vendor_id = null;
                $t->vendor_name = $ev->displayName();
                $t->vendor_link_state = EventTask::LINK_UNLINKED;
                $t->save();
                $detached[] = $t->id;
            }
        }

        return [
            'created' => $created,
            'linked_task_ids' => $linked,
            'detached_task_ids' => $detached,
        ];
    }

    /**
     * Summary counts for overview and vendors screens.
     */
    public function vendorSummary(int $eventId): array
    {
        $today = Carbon::today();
        $weekEnd = $today->copy()->addDays(7);

        $tasks = EventTask::where('event_id', $eventId)
            ->with(['eventVendor.vendor'])
            ->get();

        $open = $tasks->where('status', '!=', EventTask::STATUS_DONE);
        $openVendorTasks = $open->whereNotNull('event_vendor_id')->count();
        $unlinkedFreeTasks = $open->filter(function (EventTask $t) {
            return $t->event_vendor_id === null && trim((string) $t->vendor_name) !== '';
        })->count();

        $nextMeeting = $open
            ->filter(fn (EventTask $t) => ($t->kind ?? EventTask::KIND_TASK) === EventTask::KIND_MEETING && $t->due_date && $t->due_date->gte($today))
            ->sortBy(fn (EventTask $t) => $t->due_date->toDateString() . ' ' . ($t->due_time ?: '99:99'))
            ->first();

        $payments7d = EventBudgetPayment::whereHas('expense.budget', fn ($q) => $q->where('event_id', $eventId))
            ->whereNull('paid_at')
            ->whereNotNull('due_date')
            ->where('due_date', '<=', $weekEnd->toDateString())
            ->count();

        $vendors = EventVendor::where('event_id', $eventId)->where('status', '!=', EventVendor::STATUS_DECLINED)->get();

        return [
            'open_vendor_tasks' => $openVendorTasks,
            'upcoming_payments_7d' => $payments7d,
            'unlinked_free_tasks' => $unlinkedFreeTasks,
            'vendors_booked' => $vendors->where('status', EventVendor::STATUS_BOOKED)->count(),
            'vendors_total' => $vendors->count(),
            'next_meeting' => $nextMeeting ? [
                'id' => $nextMeeting->id,
                'title' => $nextMeeting->title,
                'due_date' => $nextMeeting->due_date?->toDateString(),
                'due_time' => $nextMeeting->due_time,
                'location' => $nextMeeting->location,
                'vendor_name' => $nextMeeting->eventVendor?->displayName() ?: $nextMeeting->vendor_name,
                'event_vendor_id' => $nextMeeting->event_vendor_id,
            ] : null,
        ];
    }
}
