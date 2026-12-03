<?php

namespace App\Services\Messaging;

use App\Models\EventGuest;
use App\Models\WhatsAppAutomation;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppSend;
use App\Services\Enums\EventGuestStatusEnum;
use App\Services\Guests\GuestCrmService;
use App\Services\Guests\PhoneNormalizer;
use App\Services\Messaging\Providers\ProviderFactory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Guest messages v2 (Gal, 2 Dec 2026): guided setup, attention inbox vs. AI auto-update log (with undo),
 * per-guest channel / sending-rule overrides and the caterer meal report. Builds on the existing queue,
 * automations and RSVP services — no new send path.
 */
class GuestMessagesService
{
    /** Recommended journey per event type (keys of TemplateCatalog::automations()). */
    public const RECOMMENDED = ['rsvp_invite', 'rsvp_nudge', 'reminder_pre_event', 'table_assignment', 'thank_you_gallery'];

    public function setupCompleted(int $event_id, $settings): bool
    {
        if ($settings->setup_completed_at) {
            return true;
        }

        // Events that already use messaging (an automation on or any send) skip the wizard.
        return WhatsAppAutomation::where('event_id', $event_id)->where('enabled', true)->exists()
            || WhatsAppSend::where('event_id', $event_id)->exists();
    }

    /** Finish the wizard: turn on the picked messages (recommended by default), off the rest. */
    public function completeSetup(int $event_id, int $user_id, array $keys): array
    {
        $event = MessagingContext::event($event_id, $user_id);
        $automations = new AutomationService();
        $automations->ensureDefaults($event->id);
        $keys = array_values(array_intersect($keys, array_column(TemplateCatalog::automations(), 'key')));
        $failed = [];
        foreach (WhatsAppAutomation::where('event_id', $event->id)->get() as $a) {
            $want = in_array($a->key, $keys, true);
            if ((bool) $a->enabled === $want) {
                continue;
            }
            try {
                $automations->update($event->id, $a->id, $user_id, ['enabled' => $want]);
            } catch (MessagingHttpException $e) {
                $failed[] = ['key' => $a->key, 'error' => $e->getMessage()];
            }
        }
        $s = MessagingContext::settings($event->id);
        $s->setup_completed_at = now();
        $s->save();

        return ['setup_completed' => true, 'failed' => $failed] + $automations->list($event->id, $user_id);
    }

    // ───────────────────────── replies: attention + auto log ─────────────────────────

    /** Unclear replies and questions the host should look at (latest unhandled inbound per guest). */
    public function attention(int $event_id, int $user_id): array
    {
        MessagingContext::event($event_id, $user_id);
        $rows = WhatsAppMessage::where('event_id', $event_id)->where('direction', 'in')->whereNull('handled')->whereNotNull('guest_id')
            ->where(function ($q) {
                $q->whereNotNull('suggestion')->orWhereIn('intent', ['question', 'other', 'rsvp_update']);
            })->orderByDesc('id')->limit(300)->get()->unique('guest_id')->values();
        $guests = EventGuest::whereIn('id', $rows->pluck('guest_id'))->get()->keyBy('id');
        $convs = WhatsAppConversation::where('event_id', $event_id)->whereIn('guest_id', $rows->pluck('guest_id'))->get()->keyBy('guest_id');
        $hours = (int) config('whatsapp_messaging.service_window_hours', 24);

        return ['items' => $rows->map(function ($m) use ($guests, $convs, $hours) {
            $g = $guests[$m->guest_id] ?? null;
            $c = $convs[$m->guest_id] ?? null;
            $closes = $c?->last_inbound_at?->copy()->addHours($hours);

            return [
                'message_id' => $m->id, 'guest_id' => (int) $m->guest_id, 'full_name' => $g?->full_name ?? '—',
                'guest_status' => $g ? (int) $g->status : null, 'party_size' => $g ? (int) $g->party_size : null,
                'body' => (string) $m->body, 'at' => optional($m->created_at)->toIso8601String(),
                'kind' => $m->intent === 'question' ? 'question' : 'unclear', 'intent' => $m->intent,
                'suggestion' => $m->suggestion, 'note' => $m->suggestion_note, 'confidence' => $m->confidence !== null ? (float) $m->confidence : null,
                'window_open' => $closes && $closes->isFuture(), 'window_closes_at' => $closes?->toIso8601String(),
            ];
        })->all()];
    }

    /** Replies the AI applied on its own, newest first, with what changed. */
    public function autoLog(int $event_id, int $user_id, int $limit = 200): array
    {
        MessagingContext::event($event_id, $user_id);
        $q = WhatsAppMessage::where('event_id', $event_id)->where('direction', 'in')->whereIn('handled', ['auto', 'undone']);
        $total = (clone $q)->where('handled', 'auto')->count();
        $rows = $q->orderByDesc('id')->limit(max(1, min(500, $limit)))->get();
        $guests = EventGuest::whereIn('id', $rows->pluck('guest_id'))->get(['id', 'full_name'])->keyBy('id');

        return ['total' => $total, 'week' => $this->weekStats($event_id), 'items' => $rows->map(fn ($m) => [
            'message_id' => $m->id, 'guest_id' => (int) $m->guest_id, 'full_name' => $guests[$m->guest_id]->full_name ?? '—',
            'body' => (string) $m->body, 'at' => optional($m->created_at)->toIso8601String(), 'undone' => $m->handled === 'undone',
            'before' => $m->payload['auto']['before'] ?? null, 'after' => $m->payload['auto']['after'] ?? null,
        ])->values()->all()];
    }

    public function weekStats(int $event_id): array
    {
        $since = now()->subDays(7);
        $in = WhatsAppMessage::where('event_id', $event_id)->where('direction', 'in')->where('created_at', '>=', $since);
        $total = (clone $in)->count();
        $handsFree = (clone $in)->whereIn('handled', ['bot', 'auto'])->count();

        return [
            'auto' => (clone $in)->where('handled', 'auto')->count(),
            'bot' => (clone $in)->where('handled', 'bot')->count(),
            'hands_free_pct' => $total ? (int) round($handsFree / $total * 100) : null,
            'opted_out' => EventGuest::where('event_id', $event_id)->where('wa_opted_out_at', '>=', $since)->count(),
        ];
    }

    /** Undo (apply=false) or re-apply (apply=true) one automatic update. */
    public function toggleAuto(int $event_id, int $user_id, int $message_id, bool $apply): array
    {
        MessagingContext::event($event_id, $user_id);
        $msg = WhatsAppMessage::where('event_id', $event_id)->where('id', $message_id)->where('direction', 'in')->whereIn('handled', ['auto', 'undone'])->first();
        $snap = $msg ? ($msg->payload['auto'][$apply ? 'after' : 'before'] ?? null) : null;
        if (!$msg || !$snap) {
            throw new MessagingHttpException('Update not found', 404);
        }
        $guest = EventGuest::where('event_id', $event_id)->where('id', $msg->guest_id)->first();
        if (!$guest) {
            throw new MessagingHttpException('Guest not found', 404);
        }
        $guest->status = (int) $snap['status'];
        $guest->party_size = max(1, (int) $snap['party_size']);
        $meta = (array) ($guest->metadata ?? []);
        $rsvp = (array) ($meta['rsvp'] ?? []);
        $rsvp['meal'] = $snap['meal'] ?? null;
        $rsvp['allergies'] = $snap['allergies'] ?? null;
        // Menu counts only exist in snapshots taken after the guest-fields release; older log rows leave them alone.
        if (array_key_exists('kids_count', $snap)) {
            $guest->kids_count = (int) $snap['kids_count'];
            $guest->vegetarian_count = (int) $snap['vegetarian_count'];
            $guest->vegan_count = (int) $snap['vegan_count'];
            $guest->allergies = $snap['allergies_text'] ?? null;
            $rsvp['menu_source'] = $snap['menu_source'] ?? null;
        }
        $guest->clampMealCounts();
        $meta['rsvp'] = $rsvp;
        $guest->metadata = $meta;
        $guest->save();
        $msg->update(['handled' => $apply ? 'auto' : 'undone']);

        return ['handled' => $msg->handled, 'guest' => (new GuestCrmService())->format($guest)];
    }

    // ───────────────────────── per-guest overrides ─────────────────────────

    /** @param array $overrides {"<guest_id>": {"channel": ?string, "rules": ?string}} — replaces the whole map. */
    public static function cleanOverrides(int $event_id, array $overrides): array
    {
        $valid = EventGuest::where('event_id', $event_id)->whereIn('id', array_map('intval', array_keys($overrides)))->pluck('id')->map(fn ($i) => (string) $i)->all();
        $out = [];
        foreach ($overrides as $gid => $o) {
            $gid = (string) (int) $gid;
            if (!in_array($gid, $valid, true)) {
                continue;
            }
            $o = (array) $o;
            $row = array_filter([
                'channel' => in_array($o['channel'] ?? null, \App\Models\EventWhatsAppSetting::CHANNELS, true) ? $o['channel'] : null,
                'rules' => in_array($o['rules'] ?? null, \App\Models\EventWhatsAppSetting::GUEST_RULES, true) ? $o['rules'] : null,
            ]);
            if ($row) {
                $out[$gid] = $row;
            }
        }

        return array_slice($out, 0, 2000, true);
    }

    // ───────────────────────── caterer report ─────────────────────────

    /**
     * Caterer numbers for confirmed guests: people, kids, and meals by head count. Meals come from the structured menu
     * fields (vegetarian_count / vegan_count / the rest are regular), plus old single-choice answers (metadata.rsvp.meal)
     * for invitations that never got counts. Invitations with no menu answer at all are listed as "לא ענו על התפריט".
     */
    public function meals(int $event_id, int $user_id): array
    {
        $event = MessagingContext::event($event_id, $user_id);
        $guests = EventGuest::where('event_id', $event_id)->where('status', EventGuestStatusEnum::CONFIRMED)->orderBy('full_name')->get();
        $crm = new GuestCrmService();
        $counts = [];
        $add = function (string $label, int $n) use (&$counts) {
            if ($n > 0) {
                $counts[$label] = ($counts[$label] ?? 0) + $n;
            }
        };
        $people = 0;
        $kids = 0;
        $allergies = 0;
        $unanswered = 0;
        foreach ($guests as $g) {
            $n = max(1, (int) $g->party_size);
            $people += $n;
            $kids += min($n, (int) $g->kids_count);
            if ($crm->allergiesOf($g) !== null) {
                $allergies++;
            }
            $veg = (int) $g->vegetarian_count;
            $vegan = (int) $g->vegan_count;
            $legacy = $crm->legacyMeal($g);
            if (!$crm->menuAnswered($g)) {
                $unanswered++;
                $add('לא ענו על התפריט', $n);
            } elseif ($legacy !== null) {
                $add($legacy, $n); // old single-choice answer, applied to the whole invitation as before
            } else {
                $add('צמחוני', $veg);
                $add('טבעוני', $vegan);
                $add('רגיל', $n - $veg - $vegan);
            }
        }
        arsort($counts);

        return [
            'event' => ['name' => $event->name, 'date' => $event->starts_at ? Carbon::parse($event->starts_at, 'UTC')->setTimezone('Asia/Jerusalem')->format('d.m.Y') : null],
            'people' => $people, 'kids' => $kids, 'adults' => $people - $kids, 'households' => $guests->count(), 'allergies' => $allergies, 'unanswered' => $unanswered,
            'meals' => array_map(fn ($k, $v) => ['label' => $k, 'count' => $v], array_keys($counts), array_values($counts)),
            'caterer_phone' => MessagingContext::settings($event_id)->caterer_phone,
            'can_send' => ProviderFactory::isMock() || (bool) config('whatsapp_messaging.caterer_template'),
        ];
    }

    /** CSV (UTF-8 BOM, opens in Excel) with one row per confirmed household. */
    public function mealsCsv(int $event_id): string
    {
        $tables = DB::table('seating_assignments as a')->join('seating_tables as t', 't.id', '=', 'a.table_id')->join('seating_plans as p', 'p.id', '=', 'a.plan_id')
            ->where('p.event_id', $event_id)->pluck('t.label', 'a.guest_id');
        $crm = new GuestCrmService();
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['שם', 'כמה מגיעים', 'ילדים', 'צמחוניים', 'טבעוניים', 'מנה (תשובה ישנה)', 'אלרגיות', 'שולחן', 'הערה']);
        foreach (EventGuest::where('event_id', $event_id)->where('status', EventGuestStatusEnum::CONFIRMED)->orderBy('full_name')->get() as $g) {
            $rsvp = (array) (($g->metadata ?? [])['rsvp'] ?? []);
            fputcsv($out, array_map([$crm, 'csvSafe'], [
                $g->full_name, max(1, (int) $g->party_size), (int) $g->kids_count, (int) $g->vegetarian_count, (int) $g->vegan_count,
                $crm->legacyMeal($g) ?? '', $crm->allergiesOf($g) ?? '', $tables[$g->id] ?? '', $rsvp['note'] ?? '',
            ]));
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    public function catererLink(int $event_id): string
    {
        return URL::temporarySignedRoute('messaging.caterer.csv', now()->addDays(14), ['event_id' => $event_id]);
    }

    /** Sends the summary + a 14-day download link to the caterer's WhatsApp. Mock locally; needs an approved template on Meta. */
    public function sendToCaterer(int $event_id, int $user_id, string $phone): array
    {
        $report = $this->meals($event_id, $user_id);
        if (!$report['can_send']) {
            throw new MessagingHttpException('Sending the report on WhatsApp is not available yet. Download the file and send it yourself.', 422, ['reason' => 'template_not_approved']);
        }
        try {
            $canonical = (new GuestCrmService())->canonicalPhone($phone);
            $to = PhoneNormalizer::toWhatsApp($canonical);
        } catch (\Exception) {
            throw new MessagingHttpException('Invalid phone number', 422);
        }
        $s = MessagingContext::settings($event_id);
        $s->caterer_phone = mb_substr(trim($phone), 0, 32);
        $s->save();
        $lines = implode("\n", array_map(fn ($m) => $m['label'] . ': ' . $m['count'], $report['meals']));
        $res = ProviderFactory::whatsapp()->sendTemplate($to, [
            'meta_name' => config('whatsapp_messaging.caterer_template') ?: 'snapshare_caterer_report_v1', 'language' => 'he',
            'header' => 'סיכום מנות · {{event_title}}', 'body' => "{{summary}}", 'buttons' => [['type' => 'url', 'text' => 'הורדת הקובץ Excel', 'link' => 'report_link']],
        ], ['event_title' => (string) $report['event']['name'], 'summary' => $lines, 'people' => (string) $report['people'], 'report_link' => $this->catererLink($event_id)]);
        if (!$res->ok) {
            throw new MessagingHttpException('Sending failed: ' . $res->error, 422);
        }

        return ['ok' => true, 'provider' => ProviderFactory::whatsappName(), 'phone' => $s->caterer_phone];
    }
}
