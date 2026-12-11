<?php

namespace App\Services\Assistant;

use App\Models\Event;
use App\Models\EventAssistantInsightsCache;

/**
 * Deterministic insight cards (0 ₪, no model): ~9 rules over the event snapshot. Results are stored per event with a
 * hash of the snapshot (event_assistant_insights_cache); a dismissed card stays hidden until its own numbers change.
 */
class InsightEngine
{
    private const SEVERITY_ORDER = ['urgent' => 0, 'warn' => 1, 'info' => 2, 'ok' => 3];

    public function __construct(private ?EventSnapshot $snapshots = null)
    {
        $this->snapshots ??= new EventSnapshot();
    }

    /** Cards for a fresh chat, most important first, cards about the current page lifted to the top. */
    public function forEvent(Event $event, ?string $page = null, ?int $limit = null): array
    {
        $snapshot = $this->snapshots->get($event);
        $hash = hash('sha256', (string) json_encode($snapshot));
        $row = EventAssistantInsightsCache::find($event->id);
        if (!$row || $row->data_hash !== $hash) {
            $payload = $this->compute($snapshot);
            $row = EventAssistantInsightsCache::updateOrCreate(['event_id' => $event->id], [
                'payload' => $payload, 'data_hash' => $hash, 'computed_at' => now(), 'dismissed' => $row?->dismissed ?? [],
            ]);
        }
        $dismissed = (array) ($row->dismissed ?? []);
        $cards = array_values(array_filter((array) $row->payload, fn ($c) => ($dismissed[$c['key']] ?? null) !== $c['hash']));

        usort($cards, function ($a, $b) use ($page) {
            $pa = $page && in_array($page, $a['pages'], true) ? 0 : 1;
            $pb = $page && in_array($page, $b['pages'], true) ? 0 : 1;

            return [self::SEVERITY_ORDER[$a['severity']] ?? 9, $pa] <=> [self::SEVERITY_ORDER[$b['severity']] ?? 9, $pb];
        });

        return array_slice($cards, 0, $limit ?? (int) config('assistant.max_insights', 4));
    }

    public function dismiss(Event $event, string $key): bool
    {
        $row = EventAssistantInsightsCache::find($event->id);
        $card = $row ? collect((array) $row->payload)->firstWhere('key', $key) : null;
        if (!$card) {
            return false;
        }
        $dismissed = (array) ($row->dismissed ?? []);
        $dismissed[$key] = $card['hash'];
        $row->dismissed = $dismissed;
        $row->save();

        return true;
    }

    /** Pure: snapshot -> cards. */
    public function compute(array $s): array
    {
        $cards = [];
        $days = $s['event']['days_left'];
        $g = $s['guests'];
        $b = $s['budget'];
        $t = $s['tasks'];
        $seat = $s['seating'];
        $v = $s['vendors'];

        // 1. guests list not started
        if ($g['invitations'] === 0) {
            $cards[] = $this->card('no_guests', 'info', 'guests', 'עוד אין אורחים ברשימה', 'מתחילים מרשימת המוזמנים: כל השאר (אישורי הגעה, הושבה, תקציב לפי ראש) נבנה ממנה.',
                ['type' => 'navigate', 'label' => 'לרשימת האורחים', 'to' => '/event/guests'], ['guests', 'overview']);
        }

        // 2. RSVP pending
        if ($g['pending']['invitations'] > 0 && ($days === null || $days <= 75)) {
            $sev = $days !== null && $days <= 21 ? 'urgent' : 'warn';
            $when = $days !== null && $days >= 0 ? ' · נשארו ' . $days . ' ימים' : '';
            $cards[] = $this->card('rsvp_pending', $sev, 'rsvp', Fmt::n($g['pending']['invitations']) . ' הזמנות עוד לא אישרו הגעה',
                Fmt::n($g['pending']['people']) . ' אנשים ממתינים לתשובה' . $when . '. תזכורת קצרה בוואטסאפ מחזירה בדרך כלל את רובם.',
                ['type' => 'ask', 'label' => 'נסחו לי תזכורת', 'prompt' => 'נסח לי תזכורת לאורחים שעוד לא אישרו הגעה'], ['guests', 'messages', 'overview']);
        }

        // 3. budget over the total
        if ($b['exists'] && $b['total'] > 0 && $b['unallocated'] < 0) {
            $cards[] = $this->card('budget_over_total', 'urgent', 'budget', 'התכנון עובר את התקציב ב-' . Fmt::ils(-$b['unallocated']),
                'סך ההוצאות הצפויות ' . Fmt::ils($b['planned']) . ' מול תקציב של ' . Fmt::ils($b['total']) . '.',
                ['type' => 'navigate', 'label' => 'לתקציב', 'to' => '/event/budget'], ['budget', 'overview']);
        }

        // 4. a line over its plan
        if (!empty($b['overruns'])) {
            $o = $b['overruns'][0];
            $cards[] = $this->card('budget_overrun', 'warn', 'budget', $o['title'] . ' חורג ב-' . Fmt::ils($o['actual'] - $o['planned']),
                'תכננתם ' . Fmt::ils($o['planned']) . ' וההצעה עומדת על ' . Fmt::ils($o['actual']) . (count($b['overruns']) > 1 ? ' (ועוד ' . (count($b['overruns']) - 1) . ' סעיפים חורגים).' : '.'),
                ['type' => 'navigate', 'label' => 'לפירוט בתקציב', 'to' => '/event/budget'], ['budget', 'vendors']);
        }

        // 5. not enough seats for who is coming
        $need = $g['confirmed']['people'] + $g['maybe']['people'];
        if ($seat['tables'] > 0 && $seat['seats'] < $need) {
            $cards[] = $this->card('seats_missing', 'warn', 'seating', 'חסרים ' . Fmt::n($need - $seat['seats']) . ' מקומות ישיבה',
                Fmt::n($seat['seats']) . ' מקומות ב-' . Fmt::n($seat['tables']) . ' שולחנות, מול ' . Fmt::n($need) . ' שאישרו או אולי מגיעים.',
                ['type' => 'ask', 'label' => 'הוסיפו שולחנות', 'prompt' => 'כמה שולחנות חסרים בהושבה?'], ['seating', 'guests']);
        }

        // 6. overdue tasks
        if ($t['overdue'] > 0) {
            $first = $t['overdue_top'][0]['title'] ?? '';
            $cards[] = $this->card('tasks_overdue', $t['overdue'] >= 3 ? 'urgent' : 'warn', 'tasks', Fmt::n($t['overdue']) . ' משימות באיחור',
                ($first !== '' ? 'הדחופה ביותר: ' . $first . '.' : 'כדאי לסגור אותן או לעדכן תאריך.'),
                ['type' => 'navigate', 'label' => 'למשימות', 'to' => '/event/tasks'], ['tasks', 'overview']);
        }

        // 7. key vendors missing
        if (!empty($v['missing_key']) && ($days === null || $days <= 400)) {
            $k = $v['missing_key'][0];
            $names = implode(', ', array_map(fn ($c) => Fmt::vendorCategory($c), $v['missing_key']));
            $cards[] = $this->card('vendor_missing', 'info', 'vendors', 'עוד לא בחרתם: ' . $names,
                'אפשר לחפש בקטלוג לפי אזור ותקציב, ולשמור לרשימה שלכם.',
                ['type' => 'ask', 'label' => 'מצאו לי ' . Fmt::vendorNoun($k), 'prompt' => 'מצא לי ' . Fmt::vendorNoun($k)], ['vendors', 'overview']);
        }

        // 8. no budget yet
        if (!$b['exists'] || $b['total'] <= 0) {
            $cards[] = $this->card('no_budget', 'info', 'budget', 'עוד לא הגדרתם תקציב',
                'מספר אחד מספיק כדי להתחיל: נחלק אותו לסעיפים ונתריע כשמשהו חורג.',
                ['type' => 'navigate', 'label' => 'להגדרת תקציב', 'to' => '/event/budget'], ['budget', 'overview']);
        } elseif ($b['unallocated'] > 0 && $b['lines'] > 0) {
            // 9. money not assigned to any line
            $cards[] = $this->card('budget_unallocated', 'info', 'budget', Fmt::ils($b['unallocated']) . ' עוד לא שובצו',
                'מתוך תקציב של ' . Fmt::ils($b['total']) . ', ' . Fmt::ils($b['planned']) . ' כבר מתוכננים.',
                ['type' => 'navigate', 'label' => 'לתקציב', 'to' => '/event/budget'], ['budget']);
        }

        // 10. guests without a phone (no WhatsApp reminders)
        if ($g['without_phone'] > 0 && $g['invitations'] > 0) {
            $cards[] = $this->card('phones_missing', 'info', 'phone', Fmt::n($g['without_phone']) . ' הזמנות בלי מספר טלפון',
                'בלי טלפון אי אפשר לשלוח להם אישור הגעה או תזכורת בוואטסאפ.',
                ['type' => 'navigate', 'label' => 'להשלמת טלפונים', 'to' => '/event/guests'], ['guests', 'messages']);
        }

        return $cards;
    }

    private function card(string $key, string $severity, string $icon, string $title, string $body, array $action, array $pages): array
    {
        return [
            'key'      => $key,
            'severity' => $severity,
            'icon'     => $icon,
            'title'    => $title,
            'body'     => $body,
            'action'   => $action,
            'pages'    => $pages,
            'hash'     => substr(hash('sha256', $key . '|' . $title . '|' . $body), 0, 16),
        ];
    }
}
