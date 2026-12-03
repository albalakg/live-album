<?php

namespace App\Services\Tasks;

use App\Models\Event;
use App\Models\EventTask;
use App\Models\EventTaskChecklistItem;
use App\Models\EventTaskTemplateRemoval;
use App\Models\TaskTemplateItem;
use App\Services\Events\EventService;
use App\Services\Users\UserService;
use Carbon\Carbon;
use Exception;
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
            ->with(['checklistItems', 'dependsOn:id,title,status'])
            ->orderBy('due_date')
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

        $offsetValue = (int) ($data['offset_value'] ?? 0);
        $offsetUnit = (string) ($data['offset_unit'] ?? 'day');
        $offsetDir = (string) ($data['offset_dir'] ?? 'on');
        $pinned = !empty($data['pinned_due_date']) ? Carbon::parse($data['pinned_due_date']) : null;
        $eventDate = $event->starts_at ? Carbon::parse($event->starts_at) : Carbon::today();
        $due = $this->dueDates->compute($eventDate, $offsetValue, $offsetUnit, $offsetDir, $pinned);

        $task = EventTask::create([
            'event_id' => $eventId,
            'title' => mb_substr((string) $data['title'], 0, 255),
            'category' => (string) ($data['category'] ?? 'plan'),
            'status' => (string) ($data['status'] ?? EventTask::STATUS_TODO),
            'priority' => (string) ($data['priority'] ?? 'medium'),
            'owner_user_id' => $data['owner_user_id'] ?? null,
            'owner_label' => $data['owner_label'] ?? null,
            'offset_value' => $offsetValue,
            'offset_unit' => $offsetUnit,
            'offset_dir' => $offsetDir,
            'pinned_due_date' => $pinned?->toDateString(),
            'due_date' => $due->toDateString(),
            'est_cost' => $data['est_cost'] ?? null,
            'actual_cost' => $data['actual_cost'] ?? null,
            'vendor_category' => $data['vendor_category'] ?? null,
            'vendor_name' => $data['vendor_name'] ?? null,
            'notes' => $data['notes'] ?? null,
            'reminder_days' => (int) ($data['reminder_days'] ?? 3),
            'source' => (string) ($data['source'] ?? EventTask::SOURCE_MANUAL),
            'ai_reason' => $data['ai_reason'] ?? null,
            'sort' => (int) ($data['sort'] ?? 0),
            'completed_at' => (($data['status'] ?? '') === EventTask::STATUS_DONE) ? now() : null,
        ]);

        foreach (array_values((array) ($data['checklist'] ?? [])) as $i => $text) {
            $text = is_array($text) ? (string) ($text['text'] ?? '') : (string) $text;
            if ($text === '') {
                continue;
            }
            EventTaskChecklistItem::create([
                'task_id' => $task->id,
                'text' => mb_substr($text, 0, 255),
                'is_done' => is_array($text) ? (bool) ($text['is_done'] ?? false) : false,
                'sort' => $i + 1,
            ]);
        }

        if (!empty($data['depends_on_task_ids']) && is_array($data['depends_on_task_ids'])) {
            $this->syncDeps($task, $data['depends_on_task_ids']);
        }

        return $this->format($task->fresh(['checklistItems', 'dependsOn:id,title,status']));
    }

    public function update(int $eventId, int $taskId, int $userId, array $data): array
    {
        $this->assertAccess($eventId, $userId);
        $event = Event::findOrFail($eventId);
        $task = EventTask::where('event_id', $eventId)->where('id', $taskId)->firstOrFail();

        foreach ([
            'title', 'category', 'priority', 'owner_user_id', 'owner_label',
            'est_cost', 'actual_cost', 'vendor_category', 'vendor_name', 'notes', 'reminder_days', 'sort',
        ] as $key) {
            if (array_key_exists($key, $data)) {
                $task->{$key} = $data[$key];
            }
        }

        if (array_key_exists('status', $data)) {
            $task->status = $data['status'];
            $task->completed_at = $data['status'] === EventTask::STATUS_DONE ? ($task->completed_at ?? now()) : null;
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
        }

        $task->save();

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

        return $this->format($task->fresh(['checklistItems', 'dependsOn:id,title,status']));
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
        // Re-apply only this key by temporarily ensuring it's missing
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

    public function format(EventTask $t): array
    {
        return [
            'id' => $t->id,
            'title' => $t->title,
            'category' => $t->category,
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
            'is_late' => $t->isLate(),
            'est_cost' => $t->est_cost,
            'actual_cost' => $t->actual_cost,
            'vendor_category' => $t->vendor_category,
            'vendor_name' => $t->vendor_name,
            'notes' => $t->notes,
            'reminder_days' => $t->reminder_days,
            'source' => $t->source,
            'ai_reason' => $t->ai_reason,
            'template_key' => $t->template_key,
            'template_item_id' => $t->template_item_id,
            'completed_at' => $t->completed_at?->toIso8601String(),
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
