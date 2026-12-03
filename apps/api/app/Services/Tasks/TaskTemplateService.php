<?php

namespace App\Services\Tasks;

use App\Models\Event;
use App\Models\EventTask;
use App\Models\EventTaskChecklistItem;
use App\Models\EventTaskTemplateRemoval;
use App\Models\TaskTemplate;
use App\Models\TaskTemplateItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TaskTemplateService
{
    /** party / festival fall back until dedicated templates exist. */
    private const TYPE_FALLBACK = [
        'party' => 'birthday',
        'festival' => 'corporate',
        'bar' => 'barmitzvah',
        'corp' => 'corporate',
    ];

    public function __construct(private ?TaskDueDateService $dueDates = null)
    {
        $this->dueDates ??= new TaskDueDateService();
    }

    public function resolveEventType(?string $eventType): ?string
    {
        if (!$eventType) {
            return null;
        }
        $t = strtolower(trim($eventType));

        return self::TYPE_FALLBACK[$t] ?? $t;
    }

    public function activeTemplate(?string $eventType): ?TaskTemplate
    {
        $type = $this->resolveEventType($eventType);
        if (!$type) {
            return null;
        }

        return TaskTemplate::where('event_type', $type)
            ->where('is_active', true)
            ->orderByDesc('version')
            ->with('items')
            ->first();
    }

    /**
     * Apply template items onto an event. Skips keys in removals and existing template_key rows.
     * @return array{created:int, skipped:int, template:array|null}
     */
    public function apply(Event $event, bool $onlyMissing = true): array
    {
        $template = $this->activeTemplate($event->event_type);
        if (!$template) {
            return ['created' => 0, 'skipped' => 0, 'template' => null];
        }

        $removed = EventTaskTemplateRemoval::where('event_id', $event->id)
            ->pluck('template_item_id')
            ->all();
        $existingKeys = EventTask::where('event_id', $event->id)
            ->whereNotNull('template_key')
            ->pluck('template_key')
            ->all();

        $eventDate = $event->starts_at ? Carbon::parse($event->starts_at) : Carbon::today();
        $team = (array) data_get($template->meta, 'team', []);
        $created = 0;
        $skipped = 0;
        $keyToId = [];

        DB::transaction(function () use (
            $event, $template, $removed, $existingKeys, $eventDate, $team,
            $onlyMissing, &$created, &$skipped, &$keyToId
        ) {
            foreach ($template->items as $item) {
                /** @var TaskTemplateItem $item */
                if (in_array($item->id, $removed, true)) {
                    $skipped++;
                    continue;
                }
                if ($onlyMissing && in_array($item->key, $existingKeys, true)) {
                    $skipped++;
                    continue;
                }

                $ownerLabel = null;
                if ($item->default_owner_slot !== null && isset($team[$item->default_owner_slot][0])) {
                    $ownerLabel = (string) $team[$item->default_owner_slot][0];
                }

                $due = $this->dueDates->compute(
                    $eventDate,
                    (int) $item->offset_value,
                    (string) $item->offset_unit,
                    (string) $item->offset_dir,
                );

                $task = EventTask::create([
                    'event_id' => $event->id,
                    'template_item_id' => $item->id,
                    'title' => $item->title,
                    'category' => $item->category,
                    'status' => EventTask::STATUS_TODO,
                    'priority' => $item->priority,
                    'owner_label' => $ownerLabel,
                    'offset_value' => $item->offset_value,
                    'offset_unit' => $item->offset_unit,
                    'offset_dir' => $item->offset_dir,
                    'due_date' => $due->toDateString(),
                    'est_cost' => $item->est_cost,
                    'vendor_category' => $item->vendor_category,
                    'notes' => $item->notes,
                    'reminder_days' => 3,
                    'source' => EventTask::SOURCE_TEMPLATE,
                    'template_key' => $item->key,
                    'sort' => $item->sort,
                ]);

                foreach (array_values((array) $item->checklist) as $i => $text) {
                    EventTaskChecklistItem::create([
                        'task_id' => $task->id,
                        'text' => (string) $text,
                        'is_done' => false,
                        'sort' => $i + 1,
                    ]);
                }

                $keyToId[$item->key] = $task->id;
                $created++;
            }

            // Dependencies after all tasks exist (keys from this apply + existing)
            $allKeys = EventTask::where('event_id', $event->id)
                ->whereNotNull('template_key')
                ->pluck('id', 'template_key');

            foreach ($template->items as $item) {
                $taskId = $keyToId[$item->key] ?? null;
                if (!$taskId) {
                    continue;
                }
                $deps = (array) $item->depends_on_keys;
                foreach ($deps as $depKey) {
                    $depId = $allKeys[$depKey] ?? null;
                    if ($depId) {
                        DB::table('event_task_dependencies')->insertOrIgnore([
                            'task_id' => $taskId,
                            'depends_on_task_id' => $depId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        });

        return [
            'created' => $created,
            'skipped' => $skipped,
            'template' => [
                'id' => $template->id,
                'event_type' => $template->event_type,
                'name' => $template->name,
                'version' => $template->version,
            ],
        ];
    }

    /** Recalculate relative due dates; skip pinned. Returns number of rows updated. */
    public function recalculateDueDates(Event $event): int
    {
        if (!$event->starts_at) {
            return 0;
        }
        $eventDate = Carbon::parse($event->starts_at);
        $n = 0;
        EventTask::where('event_id', $event->id)->orderBy('id')->chunkById(100, function ($tasks) use ($eventDate, &$n) {
            foreach ($tasks as $task) {
                if ($task->pinned_due_date) {
                    continue;
                }
                $due = $this->dueDates->compute(
                    $eventDate,
                    (int) $task->offset_value,
                    (string) $task->offset_unit,
                    (string) $task->offset_dir,
                );
                if (!$task->due_date || !$task->due_date->eq($due)) {
                    $task->due_date = $due->toDateString();
                    $task->save();
                    $n++;
                }
            }
        });

        return $n;
    }
}
