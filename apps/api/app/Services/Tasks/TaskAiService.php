<?php

namespace App\Services\Tasks;

use App\Models\Event;
use App\Models\EventTask;
use App\Services\Ai\Ai;
use App\Services\Ai\Data\AiMessage;
use Carbon\Carbon;

class TaskAiService
{
    public const FEATURE = 'task_recommendations';

    public const CATEGORIES = [
        'plan', 'venue', 'food', 'media', 'music', 'decor', 'guests',
        'ritual', 'attire', 'logi', 'content', 'day', 'after',
    ];

    public function __construct(
        private ?TaskDueDateService $dueDates = null,
        private ?EventTaskService $tasks = null,
    ) {
        $this->dueDates ??= new TaskDueDateService();
    }

    private function tasks(): EventTaskService
    {
        return $this->tasks ??= new EventTaskService();
    }

    /** @return list<array<string,mixed>> */
    public function suggest(Event $event, int $userId, bool $rescue = false): array
    {
        $tasks = EventTask::where('event_id', $event->id)->get();
        $open = $tasks->where('status', '!=', EventTask::STATUS_DONE)->pluck('title')->take(40)->values()->all();
        $done = $tasks->where('status', EventTask::STATUS_DONE)->pluck('title')->take(20)->values()->all();
        $late = $tasks->filter(fn (EventTask $t) => $t->isLate())->pluck('title')->take(20)->values()->all();

        $daysLeft = $event->starts_at
            ? Carbon::today()->diffInDays(Carbon::parse($event->starts_at)->startOfDay(), false)
            : null;

        $prompt = $rescue
            ? 'התאריך הוקדם. הצע תכנית הצלה: אילו משימות לדחוס, לדחות או לדלג. עד 6 הצעות.'
            : 'הצע משימות שחסרות ברשימה. עד 6 הצעות רלוונטיות לסוג האירוע.';

        $userPayload = [
            'event_type' => $event->event_type,
            'event_date' => $event->starts_at ? Carbon::parse($event->starts_at)->toDateString() : null,
            'days_left' => $daysLeft,
            'open_titles' => $open,
            'done_titles' => $done,
            'late_titles' => $late,
            'instruction' => $prompt,
        ];

        $result = Ai::feature(self::FEATURE)
            ->forUser($userId)
            ->forEvent($event->id)
            ->json(self::schema(), [
                AiMessage::system(
                    'אתה עוזר לתכנון אירועים בישראל. החזר רק JSON לפי הסכמה. '
                    . 'קטגוריות מותרות: ' . implode(', ', self::CATEGORIES) . '. '
                    . 'offset_code כמו "-12m", "-3w", "-8d", "0", "+2w". בלי שמות אורחים או טלפונים.'
                ),
                AiMessage::user(json_encode($userPayload, JSON_UNESCAPED_UNICODE)),
            ], $rescue ? 'task_rescue' : 'task_suggest');

        $raw = $result->data['suggestions'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach (array_slice($raw, 0, 6) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            $category = (string) ($row['category'] ?? 'plan');
            if ($title === '' || !in_array($category, self::CATEGORIES, true)) {
                continue;
            }
            $code = (string) ($row['offset_code'] ?? '0');
            $off = $this->dueDates->parseOffsetCode($code);
            $out[] = [
                'title' => mb_substr($title, 0, 255),
                'category' => $category,
                'priority' => in_array($row['priority'] ?? '', ['high', 'medium', 'low'], true)
                    ? $row['priority'] : 'medium',
                'offset_value' => $off['offset_value'],
                'offset_unit' => $off['offset_unit'],
                'offset_dir' => $off['offset_dir'],
                'reason' => mb_substr((string) ($row['reason'] ?? ''), 0, 500),
                'est_cost' => isset($row['est_cost']) ? (int) $row['est_cost'] : null,
                'vendor_category' => isset($row['vendor_category'])
                    ? mb_substr((string) $row['vendor_category'], 0, 32) : null,
                'checklist' => array_values(array_filter(array_map(
                    fn ($x) => mb_substr(trim((string) $x), 0, 255),
                    (array) ($row['checklist'] ?? [])
                ))),
            ];
        }

        return $out;
    }

    public function addSuggestion(Event $event, int $userId, array $suggestion): array
    {
        $this->tasks()->assertAccess($event->id, $userId);

        return $this->tasks()->create($event->id, $userId, [
            'title' => $suggestion['title'],
            'category' => $suggestion['category'] ?? 'plan',
            'priority' => $suggestion['priority'] ?? 'medium',
            'offset_value' => $suggestion['offset_value'] ?? 0,
            'offset_unit' => $suggestion['offset_unit'] ?? 'day',
            'offset_dir' => $suggestion['offset_dir'] ?? 'on',
            'est_cost' => $suggestion['est_cost'] ?? null,
            'vendor_category' => $suggestion['vendor_category'] ?? null,
            'notes' => null,
            'source' => EventTask::SOURCE_AI,
            'ai_reason' => $suggestion['reason'] ?? null,
            'checklist' => $suggestion['checklist'] ?? [],
        ]);
    }

    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['suggestions'],
            'properties' => [
                'suggestions' => [
                    'type' => 'array',
                    'maxItems' => 6,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['title', 'category', 'offset_code', 'priority', 'reason'],
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'category' => ['type' => 'string'],
                            'offset_code' => ['type' => 'string'],
                            'priority' => ['type' => 'string', 'enum' => ['high', 'medium', 'low']],
                            'reason' => ['type' => 'string'],
                            'est_cost' => ['type' => ['integer', 'null']],
                            'vendor_category' => ['type' => ['string', 'null']],
                            'checklist' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                    ],
                ],
            ],
        ];
    }
}
