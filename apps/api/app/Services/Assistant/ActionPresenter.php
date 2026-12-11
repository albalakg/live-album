<?php

namespace App\Services\Assistant;

use App\Models\EventAssistantAction;
use App\Models\Vendor;
use App\Services\Ai\Tools\AiToolRegistry;
use App\Services\Ai\Tools\Assistant\AssistantWriteTool;
use App\Services\Ai\Tools\Assistant\DraftGuestMessageTool;
use App\Services\Tasks\TaskAiService;

/** Action rows -> the card the drawer renders (title, editable fields, state, outcome). */
class ActionPresenter
{
    private const SIDES = ['bride' => 'צד הכלה', 'groom' => 'צד החתן', 'shared' => 'משותף'];
    private const STATUSES = ['pending' => 'ממתין לתשובה', 'confirmed' => 'אישר הגעה', 'maybe' => 'אולי', 'declined' => 'לא מגיע'];
    private const AUDIENCES = ['pending' => 'מי שעוד לא אישר', 'maybe' => 'מי שענה אולי', 'coming' => 'מי שאישר הגעה', 'declined' => 'מי שלא מגיע', 'all' => 'כל האורחים'];
    private const TASK_CATEGORIES = [
        'plan' => 'תכנון', 'venue' => 'אולם', 'food' => 'אוכל', 'media' => 'צילום', 'music' => 'מוזיקה', 'decor' => 'עיצוב',
        'guests' => 'אורחים', 'ritual' => 'טקס', 'attire' => 'לבוש', 'logi' => 'לוגיסטיקה', 'content' => 'תוכן', 'day' => 'יום האירוע', 'after' => 'אחרי',
    ];

    public function block(EventAssistantAction $a): array
    {
        $args = (array) $a->arguments;
        $tool = app(AiToolRegistry::class)->get($a->kind);
        $editable = $tool instanceof AssistantWriteTool ? $tool->editable() : [];

        $card = match ($a->kind) {
            'add_guest' => [
                'title' => 'להוסיף אורח לרשימה?', 'icon' => 'guests', 'confirm_label' => 'הוספה לרשימה', 'done_text' => 'נוסף לרשימת האורחים',
                'fields' => [
                    $this->field('full_name', 'שם', $args['full_name'] ?? '', 'text'),
                    $this->field('party_size', 'כמה אנשים', (int) ($args['party_size'] ?? 1), 'number'),
                    $this->field('side', 'צד', $args['side'] ?? null, 'select', self::SIDES),
                    $this->field('status', 'סטטוס', $args['status'] ?? 'pending', 'select', self::STATUSES),
                ],
            ],
            'add_task' => [
                'title' => 'להוסיף משימה?', 'icon' => 'tasks', 'confirm_label' => 'הוספת משימה', 'done_text' => 'המשימה נוספה',
                'fields' => [
                    $this->field('title', 'משימה', $args['title'] ?? '', 'text'),
                    $this->field('due_date', 'עד תאריך', $args['due_date'] ?? null, 'date'),
                    $this->field('category', 'קטגוריה', $args['category'] ?? 'plan', 'select', array_intersect_key(self::TASK_CATEGORIES, array_flip(TaskAiService::CATEGORIES))),
                ],
            ],
            'add_budget_item' => [
                'title' => 'להוסיף סעיף לתקציב?', 'icon' => 'budget', 'confirm_label' => 'הוספה לתקציב', 'done_text' => 'הסעיף נוסף לתקציב',
                'fields' => [
                    $this->field('title', 'סעיף', $args['title'] ?? '', 'text'),
                    $this->field('amount', 'סכום מתוכנן (₪)', (int) ($args['amount'] ?? 0), 'number'),
                    $this->field('category', 'קטגוריה', $args['category'] ?? null, 'text'),
                ],
            ],
            'draft_guest_message' => [
                'title' => 'טיוטת הודעה לאורחים', 'icon' => 'message', 'confirm_label' => 'פתיחה במסך ההודעות', 'done_text' => 'הטיוטה הועברה למסך ההודעות',
                'note' => 'שום דבר לא נשלח מכאן. ההודעה תיפתח במסך ההודעות, ושם מאשרים ושולחים.',
                'fields' => [
                    $this->field('audience', 'למי', $args['audience'] ?? 'pending', 'select', self::AUDIENCES),
                    $this->field('text', 'נוסח', $args['text'] ?? '', 'textarea'),
                ],
            ],
            'save_vendor' => $this->vendorCard((int) ($args['vendor_id'] ?? 0)),
            'open_seating_autotables' => [
                'title' => 'להוסיף שולחנות לפי מספר האורחים?', 'icon' => 'seating', 'confirm_label' => 'פתיחת ההושבה', 'done_text' => 'פתחנו את ההושבה',
                'note' => 'נפתח את מסך ההושבה עם כלי "שולחנות לפי האורחים". שום שולחן לא נוסף לפני שתאשרו שם.',
                'fields' => [],
            ],
            default => ['title' => 'פעולה', 'icon' => 'spark', 'confirm_label' => 'אישור', 'done_text' => 'בוצע', 'fields' => []],
        };

        return array_merge([
            'type'      => 'action',
            'action_id' => $a->id,
            'kind'      => $a->kind,
            'state'     => $a->state,
            'editable'  => $a->state === EventAssistantAction::STATE_PENDING ? $editable : [],
            'note'      => null,
            'result'    => $a->state === EventAssistantAction::STATE_DONE ? $this->publicResult((array) $a->result) : null,
        ], $card);
    }

    /** What the client needs after a confirm (never internal ids beyond the created row's id). */
    public function publicResult(array $r): array
    {
        return array_filter([
            'resource' => $r['resource'] ?? null,
            'guest'    => $r['guest'] ?? null,
            'task'     => $r['task'] ?? null,
            'expense'  => $r['expense'] ?? null,
            'event_vendor' => $r['event_vendor'] ?? null,
            'handoff'  => $r['handoff'] ?? null,
            'navigate' => $r['navigate'] ?? null,
            'sent'     => array_key_exists('sent', $r) ? (bool) $r['sent'] : null,
        ], fn ($v) => $v !== null);
    }

    private function vendorCard(int $vendorId): array
    {
        $v = $vendorId ? Vendor::with('category:id,key,name_he')->find($vendorId) : null;
        $name = $v?->name ?? 'הספק';

        return [
            'title' => 'לשמור את ' . $name . ' לספקים שלכם?', 'icon' => 'vendors', 'confirm_label' => 'שמירה לספקים שלי', 'done_text' => 'נשמר לספקים שלכם',
            'fields' => [
                $this->field('vendor', 'ספק', $name, 'readonly'),
                $this->field('category', 'תחום', $v?->category?->name_he, 'readonly'),
                $this->field('price_from', 'החל מ-', $v && $v->price_from ? Fmt::ils((int) $v->price_from) : ($v && $v->price_on_request ? 'לפי הצעה' : null), 'readonly'),
            ],
        ];
    }

    private function field(string $key, string $label, mixed $value, string $input, ?array $options = null): array
    {
        $f = ['key' => $key, 'label' => $label, 'value' => $value, 'input' => $input];
        if ($options !== null) {
            $f['options'] = collect($options)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values()->all();
            $f['display'] = $value !== null ? ($options[$value] ?? (string) $value) : null;
        }

        return $f;
    }

    public static function audiences(): array
    {
        return array_intersect_key(self::AUDIENCES, array_flip(DraftGuestMessageTool::AUDIENCES));
    }
}
