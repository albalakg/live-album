<?php

namespace App\Services\Assistant;

use App\Models\Event;
use App\Services\Ai\Tools\Assistant\SearchVendorsTool;

/**
 * Deterministic answers for the common questions (days left, RSVP numbers, budget, seats, overdue tasks, a reminder
 * draft, "find me a photographer"). They are computed from the snapshot / catalog with no model call, so they cost
 * 0 ₪ and never count against the AI quota. Anything that does not match clearly goes to the model.
 *
 * Returns null or ['content' => string, 'blocks' => array, 'actions' => [[kind, arguments]], 'sources' => string[], 'intent' => string].
 */
class FastPath
{
    private const MAX_LEN = 120;

    public function __construct(private ?EventSnapshot $snapshots = null)
    {
        $this->snapshots ??= new EventSnapshot();
    }

    public static function normalize(string $text): string
    {
        $t = preg_replace('/[\x{0591}-\x{05C7}]/u', '', $text) ?? $text; // niqqud / cantillation
        $t = str_replace(['״', '"', '׳', "'", '?', '!', '.', ',', ':'], ['', '', '', '', ' ', ' ', ' ', ' ', ' '], $t);

        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($t)) ?? $t);
    }

    public function answer(Event $event, int $user_id, string $text): ?array
    {
        if (mb_strlen($text) > self::MAX_LEN) {
            return null;
        }
        $t = self::normalize($text);
        // Questions about specific people need names: leave them to the model (lookup_guest).
        if (preg_match('/(^|\s)(מי|איזה אורח|אילו אורחים)(\s|$)/u', $t)) {
            return null;
        }

        return match (true) {
            $this->is($t, '/(נסח|תנסח|נסחו|כתוב|תכתוב|כתבו|תכין|הכן|הכינו).*תזכור/u') => $this->reminder($event),
            $this->is($t, '/^(מצא|תמצא|מצאו|חפש|תחפש|חפשו|תמליץ|המלץ) (לי|לנו)? ?\S+/u') => $this->vendors($event, $user_id, $text),
            $this->is($t, '/(כמה (שולחנות|מקומות|כיסאות))|((שולחנות|מקומות) .*חסר)|(להוסיף|הוסיפו|תוסיף) שולחנות/u') => $this->seating($event),
            $this->is($t, '/(כמה|מה) .*(נשאר|נותר|שילמנו|הוצאנו|שולם).*(תקציב|כסף|לשלם)|מצב (ה)?תקציב|כמה (שילמנו|הוצאנו)/u') => $this->budget($event),
            $this->is($t, '/(משימות|מטלות) .*(באיחור|פתוחות|נשאר|דחופות|מאחרות)|מה (עליי|עלינו|צריך|נשאר) לעשות|משימות באיחור/u') => $this->tasks($event),
            $this->is($t, '/כמה .*(אישרו|מגיעים|מוזמנים|אורחים|ממתינים|לא ענו|לא אישרו)|מצב (ה)?(אישורי (ה)?הגעה|אורחים)|אישורי הגעה$/u') => $this->rsvp($event),
            $this->is($t, '/כמה (ימים|זמן|שבועות) .*(נשאר|נותר|עד)|מתי (ה)?(אירוע|חתונה)/u') => $this->days($event),
            default => null,
        };
    }

    private function is(string $t, string $re): bool
    {
        return (bool) preg_match($re, $t);
    }

    private function snap(Event $event): array
    {
        return $this->snapshots->get($event);
    }

    private function eventWord(Event $event): string
    {
        return match ((string) $event->event_type) {
            'wedding' => 'החתונה',
            'bar_mitzvah', 'bat_mitzvah' => 'המצווה',
            default => 'האירוע',
        };
    }

    private function days(Event $event): ?array
    {
        $s = $this->snap($event)['event'];
        if ($s['days_left'] === null) {
            return ['intent' => 'days', 'content' => 'עוד לא הוגדר תאריך לאירוע. אפשר לקבוע אותו בפרטי האירוע.', 'blocks' => [], 'actions' => [], 'sources' => ['פרטי האירוע']];
        }
        $d = $s['days_left'];
        $text = $d > 0 ? 'נשארו ' . Fmt::n($d) . ' ימים עד ' . $this->eventWord($event) . ' (' . Fmt::date($s['date']) . ').'
            : ($d === 0 ? $this->eventWord($event) . ' היום! מזל טוב 🎉' : $this->eventWord($event) . ' היה לפני ' . Fmt::n(-$d) . ' ימים.');

        return ['intent' => 'days', 'content' => $text, 'blocks' => [], 'actions' => [], 'sources' => ['פרטי האירוע']];
    }

    private function rsvp(Event $event): array
    {
        $g = $this->snap($event)['guests'];
        $text = sprintf('%s אישרו הגעה (%s אנשים), %s עוד לא ענו (%s אנשים), %s אולי ו-%s לא מגיעים. סה״כ %s הזמנות.',
            Fmt::n($g['confirmed']['invitations']), Fmt::n($g['confirmed']['people']), Fmt::n($g['pending']['invitations']), Fmt::n($g['pending']['people']),
            Fmt::n($g['maybe']['invitations']), Fmt::n($g['declined']['invitations']), Fmt::n($g['invitations']));
        $blocks = [[
            'type' => 'stats',
            'items' => [
                ['label' => 'אישרו', 'value' => Fmt::n($g['confirmed']['people']), 'tone' => 'ok'],
                ['label' => 'ממתינים', 'value' => Fmt::n($g['pending']['people']), 'tone' => 'warn'],
                ['label' => 'אולי', 'value' => Fmt::n($g['maybe']['people']), 'tone' => 'muted'],
                ['label' => 'לא מגיעים', 'value' => Fmt::n($g['declined']['people']), 'tone' => 'muted'],
            ],
        ]];
        if ($g['pending']['invitations'] > 0) {
            $blocks[] = ['type' => 'chips', 'items' => ['נסח לי תזכורת לאורחים שעוד לא אישרו הגעה']];
        }

        return ['intent' => 'rsvp', 'content' => $text, 'blocks' => $blocks, 'actions' => [], 'sources' => ['אורחים']];
    }

    private function budget(Event $event): array
    {
        $b = $this->snap($event)['budget'];
        if (!$b['exists'] || $b['total'] <= 0) {
            return ['intent' => 'budget', 'content' => 'עוד לא הגדרתם תקציב כולל. מגדירים מספר אחד במסך התקציב, ומשם אפשר לחלק לסעיפים.', 'blocks' => [], 'actions' => [], 'sources' => ['תקציב']];
        }
        $left = $b['total'] - $b['paid'];
        $text = sprintf('מתוך תקציב של %s: שילמתם %s, סגרתם התחייבויות על %s, ונשארו %s לתשלום. %s',
            Fmt::ils($b['total']), Fmt::ils($b['paid']), Fmt::ils($b['committed']), Fmt::ils(max(0, $b['planned'] - $b['paid'])),
            $b['unallocated'] >= 0 ? Fmt::ils($b['unallocated']) . ' עוד לא שובצו לסעיפים.' : 'התכנון עובר את התקציב ב-' . Fmt::ils(-$b['unallocated']) . '.');

        return ['intent' => 'budget', 'content' => $text, 'blocks' => [[
            'type' => 'stats',
            'items' => [
                ['label' => 'תקציב', 'value' => Fmt::ils($b['total']), 'tone' => 'muted'],
                ['label' => 'התחייבויות', 'value' => Fmt::ils($b['committed']), 'tone' => 'warn'],
                ['label' => 'שולם', 'value' => Fmt::ils($b['paid']), 'tone' => 'ok'],
                ['label' => 'פנוי', 'value' => Fmt::ils(max(0, $left)), 'tone' => 'muted'],
            ],
        ]], 'actions' => [], 'sources' => ['תקציב']];
    }

    private function seating(Event $event): array
    {
        $s = $this->snap($event);
        $need = $s['guests']['confirmed']['people'] + $s['guests']['maybe']['people'];
        $seat = $s['seating'];
        if ($seat['tables'] === 0) {
            return ['intent' => 'seating', 'content' => sprintf('עוד אין שולחנות במפת ההושבה. %s אנשים אישרו או אולי מגיעים — אפשר להוסיף שולחנות לפי מספר האורחים בלחיצה.', Fmt::n($need)),
                'blocks' => [], 'actions' => [['open_seating_autotables', []]], 'sources' => ['הושבה', 'אורחים']];
        }
        $missing = $need - $seat['seats'];
        if ($missing > 0) {
            $per = (int) max(1, round($seat['seats'] / max(1, $seat['tables'])));

            return ['intent' => 'seating', 'content' => sprintf('יש %s מקומות ב-%s שולחנות, ו-%s אנשים אישרו או אולי מגיעים: חסרים %s מקומות (בערך %s שולחנות של %s).',
                Fmt::n($seat['seats']), Fmt::n($seat['tables']), Fmt::n($need), Fmt::n($missing), Fmt::n((int) ceil($missing / $per)), Fmt::n($per)),
                'blocks' => [], 'actions' => [['open_seating_autotables', []]], 'sources' => ['הושבה', 'אורחים']];
        }

        return ['intent' => 'seating', 'content' => sprintf('יש %s מקומות ב-%s שולחנות — מספיק ל-%s שאישרו או אולי מגיעים (נשארים %s מקומות פנויים). כבר הושבו %s אנשים.',
            Fmt::n($seat['seats']), Fmt::n($seat['tables']), Fmt::n($need), Fmt::n(-$missing), Fmt::n($seat['seated_people'])),
            'blocks' => [], 'actions' => [], 'sources' => ['הושבה', 'אורחים']];
    }

    private function tasks(Event $event): array
    {
        $t = $this->snap($event)['tasks'];
        if ($t['overdue'] === 0) {
            $text = $t['open'] > 0
                ? sprintf('אין משימות באיחור 👏 נשארו %s משימות פתוחות, %s מהן לשבוע הקרוב.', Fmt::n($t['open']), Fmt::n($t['due_this_week']))
                : 'אין משימות פתוחות כרגע.';

            return ['intent' => 'tasks', 'content' => $text, 'blocks' => [], 'actions' => [], 'sources' => ['משימות']];
        }
        $lines = array_map(fn ($x) => '• ' . $x['title'] . ' (עד ' . Fmt::date($x['due']) . ')', $t['overdue_top']);

        return ['intent' => 'tasks', 'content' => sprintf("%s משימות באיחור. הדחופות:\n%s", Fmt::n($t['overdue']), implode("\n", $lines)),
            'blocks' => [['type' => 'link', 'label' => 'לכל המשימות', 'to' => '/event/tasks']], 'actions' => [], 'sources' => ['משימות']];
    }

    private function reminder(Event $event): array
    {
        $s = $this->snap($event);
        $g = $s['guests'];
        $when = $s['event']['date'] ? ' (' . Fmt::date($s['event']['date']) . ')' : '';
        $body = "היי {{first_name}} 💛\nמזכירים בעדינות ש" . $this->eventWord($event) . ' שלנו מתקרבת' . $when . ".\nנשמח לדעת אם תגיעו, אפשר לאשר כאן בלחיצה: {{rsvp_link}}\nתודה!";
        $intro = $g['pending']['invitations'] > 0
            ? sprintf('הכנתי טיוטה ל-%s הזמנות שעוד לא ענו. כל אורח יקבל את השם שלו ואת הקישור האישי לאישור הגעה.', Fmt::n($g['pending']['invitations']))
            : 'כרגע אין הזמנות שממתינות לתשובה, אבל הנה טיוטה מוכנה למקרה הצורך.';

        return ['intent' => 'reminder', 'content' => $intro, 'blocks' => [], 'actions' => [['draft_guest_message', ['audience' => 'pending', 'text' => $body]]], 'sources' => ['אורחים']];
    }

    private function vendors(Event $event, int $user_id, string $text): ?array
    {
        $f = (new \App\Services\Vendors\VendorAiService())->rules($text);
        if (empty($f['category'])) {
            return null; // not clearly a vendor search: let the model handle it
        }
        $cards = SearchVendorsTool::search((int) $event->id, $user_id, $text);
        $name = Fmt::vendorCategory((string) $f['category']);
        if (!$cards) {
            return ['intent' => 'vendors', 'content' => 'לא מצאתי כרגע ספקים פנויים ב"' . $name . '" לפי מה שביקשתם. אפשר להרחיב אזור או תקציב, או לחפש בקטלוג המלא.',
                'blocks' => [['type' => 'link', 'label' => 'לקטלוג הספקים', 'to' => '/event/vendors']], 'actions' => [], 'sources' => ['ספקים']];
        }

        return ['intent' => 'vendors', 'content' => 'הנה ' . (count($cards) === 1 ? 'התאמה אחת' : count($cards) . ' התאמות') . ' מ"' . $name . '" שפנויות בתאריך שלכם:',
            'blocks' => [['type' => 'vendors', 'items' => $cards]], 'actions' => [], 'sources' => ['ספקים']];
    }
}
