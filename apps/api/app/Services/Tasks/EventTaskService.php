<?php

namespace App\Services\Tasks;

use App\Exceptions\SeatingHttpException;
use App\Models\Event;
use App\Models\EventTask;
use App\Models\EventTaskChecklistItem;
use App\Models\EventTaskTemplateRemoval;
use App\Models\EventVendor;
use App\Models\TaskTemplateItem;
use App\Services\Budget\BudgetPaymentTaskSync;
use App\Services\EventService;
use App\Services\UserService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class EventTaskService
{
    public function __construct(
        private ?EventService $eventService = null,
        private ?TaskTemplateService $templates = null,
        private ?TaskDueDateService $dueDates = null,
    ) {
        $this->eventService ??= new EventService(new UserService());
        $this->templates ??= new TaskTemplateService($this->dueDates);
        $this->dueDates ??= new TaskDueDateService();
    }

    public function assertAccess(int $eventId, int $userId): void
    {
        $this->eventService->assertEventAccess($eventId, $userId);
    }

    public function list(int $eventId, int $userId, bool $autoApply = true): array
    {
        $this->assertAccess($eventId, $userId);
        $event = Event::findOrFail($eventId);

        if ($autoApply && EventTask::where('event_id', $eventId)->count() === 0 && $event->event_type) {
            $this->templates->apply($event);
        }

        $tasks = EventTask::where('event_id', $eventId)
            ->with(['checklistItems', 'dependsOn:id,title,status', 'eventVendor.vendor.category', 'budgetPayment'])
            ->orderBy('due_date')
            ->orderBy('due_time')
            ->orderBy('id')
            ->get();

        $formatted = $tasks->map(fn (EventTask $t) => $this->format($t))->values();

        $removed = EventTaskTemplateRemoval::where('event_id', $eventId)
            ->with('templateItem:id,key,title,category')
            ->get()
            ->map(fn (EventTaskTemplateRemoval $r) => [
                'template_item_id' => $r->template_item_id,
                'key' => $r->templateItem?->key,
                'title' => $r->templateItem?->title,
                'category' => $r->templateItem?->category,
            ])->values();

        $tpl = $this->templates->activeTemplate($event->event_type);

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'event_type' => $event->event_type,
                'starts_at' => $event->starts_at,
            ],
            'template' => $tpl ? [
                'id' => $tpl->id,
                'name' => $tpl->name,
                'version' => $tpl->version,
                'event_type' => $tpl->event_type,
            ] : null,
            'tasks' => $formatted,
            'removed' => $removed,
            'stats' => $this->stats($tasks),
            'categories' => TaskAiService::CATEGORIES,
        ];
    }

    public function create(int $eventId, int $userId, array $data): array
    {
        $this->assertAccess($eventId, $userId);
        $event = Event::findOrFail($eventId);

        $kind = (string) ($data['kind'] ?? EventTask::KIND_TASK);
        $offsetValue = (int) ($data['offset_value'] ?? 0);
        $offsetUnit = (string) ($data['offset_unit'] ?? 'day');
        $offsetDir = (string) ($data['offset_dir'] ?? 'on');
        $pinned = !empty($data['pinned_due_date']) ? Carbon::parse($data['pinned_due_date']) : null;
        $eventDate = $event->starts_at ? Carbon::parse($event->starts_at) : Carbon::today();
        $due = $this->dueDates->compute($eventDate, $offsetValue, $offsetUnit, $offsetDir, $pinned);

        // Meetings always keep a pinned due date so moving the event date doesn't silently reschedule them.
        if ($kind === EventTask::KIND_MEETING && $pinned === null) {
            $pinned = $due->copy();
        }

        [$eventVendorId, $vendorName, $vendorLinkState] = $this->resolveVendorFields(
            $eventId,
            $data['event_vendor_id'] ?? null,
            $data['vendor_name'] ?? null,
            $data['vendor_link_state'] ?? null
        );

        $task = EventTask::create([
            'event_id' => $eventId,
            'title' => mb_substr((string) $data['title'], 0, 255),
            'category' => (string) ($data['category'] ?? 'plan'),
            'kind' => $kind,
            'status' => (string) ($data['status'] ?? EventTask::STATUS_TODO),
            'priority' => (string) ($data['priority'] ?? 'medium'),
            'owner_user_id' => $data['owner_user_id'] ?? null,
            'owner_label' => $data['owner_label'] ?? null,
            'offset_value' => $offsetValue,
            'offset_unit' => $offsetUnit,
            'offset_dir' => $offsetDir,
            'pinned_due_date' => $pinned?->toDateString(),
            'due_date' => $due->toDateString(),
            'due_time' => !empty($data['due_time']) ? (string) $data['due_time'] : null,
            'duration_minutes' => isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : ($kind === EventTask::KIND_MEETING ? 60 : null),
            'location' => $data['location'] ?? null,
            'est_cost' => $data['est_cost'] ?? null,
            'actual_cost' => $data['actual_cost'] ?? null,
            'vendor_category' => $data['vendor_category'] ?? null,
            'vendor_name' => $vendorName,
            'event_vendor_id' => $eventVendorId,
            'vendor_link_state' => $vendorLinkState,
            'notes' => $data['notes'] ?? null,
            'reminder_days' => (int) ($data['reminder_days'] ?? 3),
            'source' => (string) ($data['source'] ?? EventTask::SOURCE_MANUAL),
            'ai_reason' => $data['ai_reason'] ?? null,
            'vendor_template_key' => $data['vendor_template_key'] ?? null,
            'sort' => (int) ($data['sort'] ?? 0),
            'completed_at' => (($data['status'] ?? '') === EventTask::STATUS_DONE) ? now() : null,
        ]);

        foreach (array_values((array) ($data['checklist'] ?? [])) as $i => $row) {
            $text = is_array($row) ? (string) ($row['text'] ?? '') : (string) $row;
            if ($text === '') {
                continue;
            }
            EventTaskChecklistItem::create([
                'task_id' => $task->id,
                'text' => mb_substr($text, 0, 255),
                'is_done' => is_array($row) ? (bool) ($row['is_done'] ?? false) : false,
                'sort' => $i + 1,
            ]);
        }

        if (!empty($data['depends_on_task_ids']) && is_array($data['depends_on_task_ids'])) {
            $this->syncDeps($task, $data['depends_on_task_ids']);
        }

        return $this->format($task->fresh(['checklistItems', 'dependsOn:id,title,status', 'eventVendor.vendor.category', 'budgetPayment']));
    }

    public function update(int $eventId, int $taskId, int $userId, array $data): array
    {
        $this->assertAccess($eventId, $userId);
        $event = Event::findOrFail($eventId);
        $task = EventTask::where('event_id', $eventId)->where('id', $taskId)->firstOrFail();

        if (!empty($data['expected_updated_at']) && $task->updated_at) {
            $expected = Carbon::parse((string) $data['expected_updated_at']);
            if ($task->updated_at->gt($expected->addSecond())) {
                throw new SeatingHttpException('המשימה עודכנה ממקום אחר. רעננו ונסו שוב.', 409);
            }
        }

        $changedPaymentFields = [];

        return DB::transaction(function () use ($event, $eventId, $task, $data, &$changedPaymentFields) {
            foreach ([
                'title', 'category', 'kind', 'priority', 'owner_user_id', 'owner_label',
                'est_cost', 'actual_cost', 'vendor_category', 'notes', 'reminder_days', 'sort',
                'due_time', 'duration_minutes', 'location', 'vendor_template_key',
            ] as $key) {
                if (array_key_exists($key, $data)) {
                    $task->{$key} = $data[$key];
                    if ($key === 'est_cost') {
                        $changedPaymentFields['est_cost'] = true;
                    }
                }
            }

            if (array_key_exists('event_vendor_id', $data) || array_key_exists('vendor_name', $data) || array_key_exists('vendor_link_state', $data)) {
                $evId = array_key_exists('event_vendor_id', $data) ? $data['event_vendor_id'] : $task->event_vendor_id;
                $vName = array_key_exists('vendor_name', $data) ? $data['vendor_name'] : $task->vendor_name;
                $vState = array_key_exists('vendor_link_state', $data) ? $data['vendor_link_state'] : $task->vendor_link_state;
                [$resolvedId, $resolvedName, $resolvedState] = $this->resolveVendorFields($eventId, $evId, $vName, $vState);
                $task->event_vendor_id = $resolvedId;
                $task->vendor_name = $resolvedName;
                $task->vendor_link_state = $resolvedState;
            }

            if (array_key_exists('status', $data)) {
                $task->status = $data['status'];
                $task->completed_at = $data['status'] === EventTask::STATUS_DONE ? ($task->completed_at ?? now()) : null;
                $changedPaymentFields['status'] = true;
            }

            $offsetChanged = false;
            foreach (['offset_value', 'offset_unit', 'offset_dir'] as $key) {
                if (array_key_exists($key, $data)) {
                    $task->{$key} = $data[$key];
                    $offsetChanged = true;
                }
            }
            if (array_key_exists('pinned_due_date', $data)) {
                $task->pinned_due_date = $data['pinned_due_date']
                    ? Carbon::parse($data['pinned_due_date'])->toDateString()
                    : null;
                $offsetChanged = true;
            }

            if ($offsetChanged || array_key_exists('pinned_due_date', $data)) {
                $eventDate = $event->starts_at ? Carbon::parse($event->starts_at) : Carbon::today();
                $pinned = $task->pinned_due_date ? Carbon::parse($task->pinned_due_date) : null;
                $task->due_date = $this->dueDates->compute(
                    $eventDate,
                    (int) $task->offset_value,
                    (string) $task->offset_unit,
                    (string) $task->offset_dir,
                    $pinned,
                )->toDateString();
                $changedPaymentFields['due_date'] = true;
            }

            if ($task->kind === EventTask::KIND_MEETING && !$task->pinned_due_date && $task->due_date) {
                $task->pinned_due_date = $task->due_date;
            }

            $task->save();

            if (!empty($changedPaymentFields)) {
                (new BudgetPaymentTaskSync($this))->syncFromTask($task, $changedPaymentFields);
            }

            if (array_key_exists('checklist', $data) && is_array($data['checklist'])) {
                $task->checklistItems()->delete();
                foreach (array_values($data['checklist']) as $i => $row) {
                    $text = is_array($row) ? (string) ($row['text'] ?? '') : (string) $row;
                    if ($text === '') {
                        continue;
                    }
                    EventTaskChecklistItem::create([
                        'task_id' => $task->id,
                        'text' => mb_substr($text, 0, 255),
                        'is_done' => is_array($row) ? (bool) ($row['is_done'] ?? false) : false,
                        'sort' => $i + 1,
                    ]);
                }
            }

            if (array_key_exists('depends_on_task_ids', $data) && is_array($data['depends_on_task_ids'])) {
                $this->syncDeps($task, $data['depends_on_task_ids']);
            }

            return $this->format($task->fresh(['checklistItems', 'dependsOn:id,title,status', 'eventVendor.vendor.category', 'budgetPayment']));
        });
    }

    public function setStatus(int $eventId, int $taskId, int $userId, string $status): array
    {
        return $this->update($eventId, $taskId, $userId, ['status' => $status]);
    }

    public function delete(int $eventId, int $taskId, int $userId): array
    {
        $this->assertAccess($eventId, $userId);
        $task = EventTask::where('event_id', $eventId)->where('id', $taskId)->firstOrFail();

        if ($task->template_item_id) {
            EventTaskTemplateRemoval::firstOrCreate([
                'event_id' => $eventId,
                'template_item_id' => $task->template_item_id,
            ]);
        }

        DB::table('event_task_dependencies')
            ->where('task_id', $task->id)
            ->orWhere('depends_on_task_id', $task->id)
            ->delete();
        $task->checklistItems()->delete();
        $task->delete();

        return ['deleted' => true, 'id' => $taskId];
    }

    public function restoreRemoved(int $eventId, int $userId, int $templateItemId): array
    {
        $this->assertAccess($eventId, $userId);
        $event = Event::findOrFail($eventId);
        EventTaskTemplateRemoval::where('event_id', $eventId)
            ->where('template_item_id', $templateItemId)
            ->delete();

        $item = TaskTemplateItem::findOrFail($templateItemId);
        $exists = EventTask::where('event_id', $eventId)->where('template_key', $item->key)->exists();
        if ($exists) {
            return $this->list($eventId, $userId, false);
        }

        $this->templates->apply($event, true);

        return $this->list($eventId, $userId, false);
    }

    public function applyTemplate(int $eventId, int $userId): array
    {
        $this->assertAccess($eventId, $userId);
        $event = Event::findOrFail($eventId);
        $result = $this->templates->apply($event, true);

        return array_merge($result, ['state' => $this->list($eventId, $userId, false)]);
    }

    public function vendorSummary(int $eventId, int $userId): array
    {
        $this->assertAccess($eventId, $userId);

        return (new VendorTaskSyncService())->vendorSummary($eventId);
    }

    /**
     * Validates event_vendor_id belongs to the event and computes normalized vendor_name and vendor_link_state.
     *
     * @return array{0: ?int, 1: ?string, 2: ?string}
     */
    private function resolveVendorFields(int $eventId, mixed $eventVendorId, mixed $vendorName, mixed $linkState): array
    {
        if ($eventVendorId !== null && $eventVendorId !== '') {
            $ev = EventVendor::where('event_id', $eventId)
                ->where('id', (int) $eventVendorId)
                ->with('vendor:id,name')
                ->first();
            if (!$ev) {
                throw new SeatingHttpException('הספק לא נמצא באירוע הזה', 422);
            }

            return [(int) $ev->id, $ev->displayName() ?: null, EventTask::LINK_LINKED];
        }

        $cleanName = $vendorName !== null ? trim((string) $vendorName) : '';
        if ($cleanName === '') {
            return [null, null, null];
        }

        $state = is_string($linkState) && in_array($linkState, [EventTask::LINK_FREE, EventTask::LINK_UNLINKED, EventTask::LINK_REMOVED], true)
            ? $linkState
            : EventTask::LINK_FREE;

        return [null, mb_substr($cleanName, 0, 160), $state];
    }

    public function format(EventTask $t): array
    {
        $ev = $t->relationLoaded('eventVendor') ? $t->eventVendor : null;
        $pay = $t->relationLoaded('budgetPayment') ? $t->budgetPayment : null;

        return [
            'id' => $t->id,
            'title' => $t->title,
            'category' => $t->category,
            'kind' => $t->kind ?: EventTask::KIND_TASK,
            'status' => $t->status,
            'priority' => $t->priority,
            'owner_user_id' => $t->owner_user_id,
            'owner_label' => $t->owner_label,
            'offset_value' => $t->offset_value,
            'offset_unit' => $t->offset_unit,
            'offset_dir' => $t->offset_dir,
            'relative_label' => $this->dueDates->relativeLabel(
                (int) $t->offset_value,
                (string) $t->offset_unit,
                (string) $t->offset_dir,
            ),
            'pinned_due_date' => $t->pinned_due_date?->toDateString(),
            'due_date' => $t->due_date?->toDateString(),
            'due_time' => $t->due_time,
            'duration_minutes' => $t->duration_minutes,
            'location' => $t->location,
            'is_late' => $t->isLate(),
            'est_cost' => $t->est_cost,
            'actual_cost' => $t->actual_cost,
            'vendor_category' => $t->vendor_category,
            'vendor_name' => $ev ? ($ev->displayName() ?: $t->vendor_name) : $t->vendor_name,
            'event_vendor_id' => $t->event_vendor_id,
            'vendor_link_state' => $t->vendor_link_state ?: ($t->event_vendor_id ? EventTask::LINK_LINKED : ($t->vendor_name ? EventTask::LINK_FREE : null)),
            'event_vendor' => $ev ? [
                'id' => $ev->id,
                'vendor_id' => $ev->vendor_id,
                'name' => $ev->displayName(),
                'status' => $ev->status,
                'is_private' => (bool) $ev->is_private,
                'category_key' => $ev->categoryKey(),
            ] : null,
            'payment_id' => $pay?->id,
            'payment_paid' => $pay ? $pay->isPaid() : null,
            'payment_label' => $pay?->label,
            'notes' => $t->notes,
            'reminder_days' => $t->reminder_days,
            'source' => $t->source,
            'ai_reason' => $t->ai_reason,
            'template_key' => $t->template_key,
            'vendor_template_key' => $t->vendor_template_key,
            'template_item_id' => $t->template_item_id,
            'completed_at' => $t->completed_at?->toIso8601String(),
            'updated_at' => $t->updated_at?->toIso8601String(),
            'sort' => $t->sort,
            'checklist' => $t->relationLoaded('checklistItems')
                ? $t->checklistItems->map(fn ($c) => [
                    'id' => $c->id,
                    'text' => $c->text,
                    'is_done' => $c->is_done,
                    'sort' => $c->sort,
                ])->values()
                : [],
            'depends_on' => $t->relationLoaded('dependsOn')
                ? $t->dependsOn->map(fn ($d) => [
                    'id' => $d->id,
                    'title' => $d->title,
                    'status' => $d->status,
                ])->values()
                : [],
        ];
    }

    private function stats($tasks): array
    {
        $open = $tasks->where('status', '!=', EventTask::STATUS_DONE);
        $late = $tasks->filter(fn (EventTask $t) => $t->isLate());
        $week = Carbon::today()->addDays(7);
        $next7 = $open->filter(fn (EventTask $t) => $t->due_date && $t->due_date->lte($week) && !$t->isLate());

        return [
            'total' => $tasks->count(),
            'done' => $tasks->where('status', EventTask::STATUS_DONE)->count(),
            'open' => $open->count(),
            'late' => $late->count(),
            'next_7_days' => $next7->count(),
            'est_cost_open' => (int) $open->sum('est_cost'),
        ];
    }

    private function syncDeps(EventTask $task, array $ids): void
    {
        $valid = EventTask::where('event_id', $task->event_id)
            ->whereIn('id', $ids)
            ->where('id', '!=', $task->id)
            ->pluck('id')
            ->all();
        DB::table('event_task_dependencies')->where('task_id', $task->id)->delete();
        foreach ($valid as $depId) {
            DB::table('event_task_dependencies')->insert([
                'task_id' => $task->id,
                'depends_on_task_id' => $depId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
