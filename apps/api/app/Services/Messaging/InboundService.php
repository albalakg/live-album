<?php

namespace App\Services\Messaging;

use App\Models\EventGuest;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppSendRecipient;
use App\Services\Guests\GuestCrmService;
use App\Services\Guests\PhoneNormalizer;
use App\Services\Messaging\Providers\ProviderFactory;
use App\Services\Messaging\Providers\WhatsAppProviderInterface;
use App\Services\Messaging\Ai\ReplyClassifierFactory;
use Exception;
use Throwable;
use Illuminate\Support\Facades\Log;

/**
 * Inbound WhatsApp messages: guest matching, opt-out, RSVP bot (24h service window, free), reply classifier.
 */
class InboundService
{
    public function __construct(private ?WhatsAppProviderInterface $wa = null, private ?RsvpService $rsvp = null)
    {
        $this->wa ??= ProviderFactory::whatsapp();
        $this->rsvp ??= new RsvpService();
    }

    /** Meta webhook payload (entry[].changes[].value). */
    public function handleMetaPayload(array $payload): array
    {
        $stats = ['messages' => 0, 'statuses' => 0, 'templates' => 0];
        $dispatcher = new Dispatcher($this->wa);
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $field = $change['field'] ?? 'messages';
                $value = (array) ($change['value'] ?? []);
                if ($field === 'message_template_status_update') {
                    $this->templateStatus($value);
                    $stats['templates']++;
                    continue;
                }
                foreach ((array) ($value['statuses'] ?? []) as $st) {
                    $err = $st['errors'][0] ?? [];
                    $dispatcher->applyStatus((string) ($st['id'] ?? ''), (string) ($st['status'] ?? ''), isset($err['code']) ? (string) $err['code'] : null, $err['title'] ?? null);
                    $stats['statuses']++;
                }
                foreach ((array) ($value['messages'] ?? []) as $msg) {
                    $type = $msg['type'] ?? 'text';
                    $text = match ($type) {
                        'text' => (string) ($msg['text']['body'] ?? ''),
                        'button' => (string) ($msg['button']['text'] ?? ''),
                        'interactive' => (string) ($msg['interactive']['button_reply']['title'] ?? $msg['interactive']['list_reply']['title'] ?? ''),
                        default => '[' . $type . ']',
                    };
                    $payloadId = match ($type) {
                        'button' => $msg['button']['payload'] ?? null,
                        'interactive' => $msg['interactive']['button_reply']['id'] ?? $msg['interactive']['list_reply']['id'] ?? null,
                        default => null,
                    };
                    $this->handle((string) ($msg['from'] ?? ''), $text, $payloadId, $msg['context']['id'] ?? null, $msg['id'] ?? null);
                    $stats['messages']++;
                }
            }
        }

        return $stats;
    }

    /**
     * @return array{matched: bool, guest_id?: int, intent?: string}
     */
    public function handle(string $from, string $text, ?string $payload = null, ?string $context_id = null, ?string $provider_id = null): array
    {
        if ($provider_id && WhatsAppMessage::where('provider_message_id', $provider_id)->exists()) {
            return ['matched' => false, 'duplicate' => true];
        }
        [$guest, $recipient] = $this->match($from, $payload, $context_id);
        if (!$guest) {
            Log::info('[whatsapp-inbound] unmatched sender', ['from_suffix' => substr($from, -3)]);

            return ['matched' => false];
        }

        $conv = WhatsAppConversation::firstOrCreate(['event_id' => $guest->event_id, 'guest_id' => $guest->id]);
        $conv->last_inbound_at = now();
        $conv->save();
        if ($recipient && !$recipient->replied_at) {
            $recipient->update(['replied_at' => now()]);
        }

        $action = $payload ? explode(':', $payload)[0] : null;
        $parsed = $action ? ['intent' => 'rsvp_update', 'suggestion' => null] : IntentParser::parse($text);
        $msg = WhatsAppMessage::create([
            'event_id' => $guest->event_id, 'guest_id' => $guest->id, 'send_id' => $recipient?->send_id, 'direction' => 'in',
            'kind' => $payload ? 'button' : 'text', 'body' => mb_substr($text, 0, 4000), 'payload' => $payload ? ['payload' => $payload] : null,
            'provider_message_id' => $provider_id, 'context_id' => $context_id, 'intent' => $parsed['intent'], 'suggestion' => $parsed['suggestion'],
        ]);

        $settings = MessagingContext::settings((int) $guest->event_id);
        $cfg = MessagingContext::rsvpConfig($settings);

        // Opt-out (button or text)
        if ($action === 'opt_out' || $parsed['intent'] === 'opt_out') {
            $this->optOut($guest);
            $msg->update(['handled' => 'bot']);
            $this->reply($guest, 'הוסרת מרשימת התפוצה של האירוע. לא נשלח הודעות נוספות 🙏');

            return ['matched' => true, 'guest_id' => $guest->id, 'intent' => 'opt_out'];
        }

        // RSVP buttons start the bot
        if (in_array($action, ['rsvp_yes', 'rsvp_no', 'rsvp_maybe'], true)) {
            $status = substr($action, 5);
            $this->rsvp->apply($guest, ['status' => $status], 'whatsapp');
            $msg->update(['handled' => 'bot']);
            if ($status === 'yes') {
                $this->nextStep($guest, $conv, $cfg, null);
            } else {
                $conv->update(['step' => null]);
                $this->reply($guest, $status === 'no' ? $cfg['thank_you_no'] : $cfg['thank_you_maybe']);
            }

            return ['matched' => true, 'guest_id' => $guest->id, 'intent' => 'rsvp_' . $status];
        }

        // Bot conversation in progress
        if ($conv->step) {
            if ($this->continueBot($guest, $conv, $cfg, $text)) {
                $msg->update(['handled' => 'bot', 'intent' => 'rsvp_update', 'suggestion' => null]);

                return ['matched' => true, 'guest_id' => $guest->id, 'intent' => 'bot'];
            }
        }

        // Free text the bot did not handle → optional AI classifier. Guest messages v2 (Gal, 2 Dec 2026): a confident
        // RSVP answer updates the guest list right away (logged, one-tap undo); unclear replies wait for the host.
        if (!$payload) {
            $parsed = $this->classify($msg, $guest, $text, $parsed, $cfg);
            $this->autoApply($msg, $guest, $settings);
        }

        return ['matched' => true, 'guest_id' => $guest->id, 'intent' => $parsed['intent']];
    }

    /**
     * AI classifier with fallback to the Hebrew rules. Opt-out stays rules-only (handled above).
     */
    private function classify(WhatsAppMessage $msg, EventGuest $guest, string $text, array $rules, array $cfg): array
    {
        $msg->update(['classifier' => 'rules']);
        $classifier = ReplyClassifierFactory::make();
        if (!$classifier || trim($text) === '') {
            return $rules;
        }
        try {
            $out = $classifier->classify($text, [
                'rules' => $rules,
                'event_id' => (int) $guest->event_id,
                'guest_first_name' => preg_split('/\s+/u', trim((string) $guest->full_name))[0] ?? null,
                'party_size' => (int) $guest->party_size,
                'max_party_size' => (int) ($cfg['max_party_size'] ?? 10),
                'meal_options' => (array) ($cfg['meals'] ?? []),
            ]);
        } catch (Throwable $e) {
            Log::warning('[whatsapp-inbound] AI classifier failed, using rules', ['error' => $e->getMessage()]);

            return $rules;
        }
        $msg->update([
            'intent' => $out['intent'], 'suggestion' => $out['suggestion'], 'classifier' => $classifier->name(),
            'confidence' => $out['confidence'], 'suggestion_note' => $out['note'],
        ]);

        return $out;
    }

    /** Applies a confident AI suggestion and keeps the previous answers for undo (MessagingService::toggleAuto). */
    public function autoApply(WhatsAppMessage $msg, EventGuest $guest, $settings): bool
    {
        $msg->refresh();
        $min = (float) config('whatsapp_messaging.ai.auto_apply_confidence', 0.85);
        if (!$settings->autoApplyOn() || $msg->handled || $msg->intent !== 'rsvp_update' || !$msg->suggestion
            || $msg->confidence === null || (float) $msg->confidence < $min || in_array($msg->classifier, [null, 'rules'], true)) {
            return false;
        }
        $answers = self::answersFrom((array) $msg->suggestion);
        if (!$answers) {
            return false;
        }
        $before = self::snapshot($guest);
        $this->rsvp->apply($guest, $answers, 'whatsapp');
        $payload = (array) ($msg->payload ?? []);
        $payload['auto'] = ['before' => $before, 'after' => self::snapshot($guest->fresh()), 'at' => now()->toIso8601String()];
        $msg->update(['handled' => 'auto', 'payload' => $payload]);

        return true;
    }

    /** Suggestion (status 1/2/3, party_size, meal, allergies) → RsvpService answers. */
    public static function answersFrom(array $s): array
    {
        $answers = [];
        if (isset($s['status'])) {
            $answers['status'] = [1 => 'yes', 2 => 'no', 3 => 'maybe'][(int) $s['status']] ?? null;
        }
        foreach (['party_size', 'kids_count', 'vegetarian_count', 'vegan_count', 'meal', 'allergies'] as $k) {
            if (isset($s[$k])) {
                $answers[$k] = $s[$k];
            }
        }

        return array_filter($answers, fn ($v) => $v !== null);
    }

    public static function snapshot(EventGuest $g): array
    {
        $rsvp = (array) (($g->metadata ?? [])['rsvp'] ?? []);

        return [
            'status' => (int) $g->status, 'party_size' => (int) $g->party_size, 'meal' => $rsvp['meal'] ?? null, 'allergies' => $rsvp['allergies'] ?? null,
            'kids_count' => (int) $g->kids_count, 'vegetarian_count' => (int) $g->vegetarian_count, 'vegan_count' => (int) $g->vegan_count,
            'allergies_text' => $g->allergies, 'menu_source' => $rsvp['menu_source'] ?? null,
        ];
    }

    /** Questionnaire order. kids / diet are structured counts (event_guests.kids_count, vegetarian_count, vegan_count). */
    private const STEPS = ['party', 'kids', 'diet', 'meal', 'allergies'];

    private function stepEnabled(string $step, EventGuest $guest, array $cfg): bool
    {
        return match ($step) {
            'party'     => (bool) $cfg['ask_party_size'],
            'kids'      => (bool) ($cfg['ask_kids'] ?? false) && (int) $guest->party_size > 1,
            'diet'      => (bool) ($cfg['ask_diet'] ?? false),
            'meal'      => (bool) $cfg['ask_meal'] && !empty($cfg['meals']),
            'allergies' => (bool) $cfg['ask_allergies'],
            default     => false,
        };
    }

    private function nextStep(EventGuest $guest, WhatsAppConversation $conv, array $cfg, ?string $after): void
    {
        $start = $after === null ? 0 : array_search($after, self::STEPS, true) + 1;
        for ($i = $start; $i < count(self::STEPS); $i++) {
            $step = self::STEPS[$i];
            if (!$this->stepEnabled($step, $guest, $cfg)) {
                continue;
            }
            $conv->update(['step' => $step]);
            if ($step === 'party') {
                $this->reply($guest, "מעולה! 🎉 כמה תגיעו בסך הכול? (השיבו במספר, למשל 2)");
            } elseif ($step === 'kids') {
                $age = trim((string) ($cfg['kids_age_text'] ?? ''));
                $this->replyButtons($guest, 'וכמה מהם ילדים' . ($age !== '' ? " ({$age})" : '') . "? השיבו במספר, או לחצו על הכפתור:", [['id' => 'kids_none', 'title' => 'אין ילדים']]);
            } elseif ($step === 'diet') {
                $this->askDiet($guest);
            } elseif ($step === 'meal') {
                $lines = [];
                foreach (array_values($cfg['meals']) as $n => $meal) {
                    $lines[] = ($n + 1) . '. ' . $meal;
                }
                $this->reply($guest, "איזו מנה תעדיפו?\n" . implode("\n", $lines) . "\n(השיבו במספר)");
            } else {
                $this->reply($guest, 'יש אלרגיות או רגישויות שכדאי שנדע? (אם לא, השיבו "אין")');
            }

            return;
        }
        $conv->update(['step' => null]);
        $this->reply($guest, $cfg['thank_you_yes']);
    }

    private function askDiet(EventGuest $guest): void
    {
        if ((int) $guest->party_size > 1) {
            $this->replyButtons($guest, 'יש בין המגיעים מי שאוכל צמחוני או טבעוני?', [
                ['id' => 'diet_all', 'title' => 'כולם אוכלים הכול'], ['id' => 'diet_veg', 'title' => 'יש צמחוניים'], ['id' => 'diet_vegan', 'title' => 'יש טבעוניים'],
            ]);
        } else {
            $this->replyButtons($guest, 'אתם אוכלים צמחוני או טבעוני?', [
                ['id' => 'diet_all', 'title' => 'רגיל'], ['id' => 'diet_veg', 'title' => 'צמחוני'], ['id' => 'diet_vegan', 'title' => 'טבעוני'],
            ]);
        }
    }

    /** "2 צמחוניים 1 טבעוני" / "טבעוני" → counts, or null when the text says nothing about diet. */
    public static function parseDiet(string $t, int $party): ?array
    {
        $veg = $vegan = null;
        if (preg_match('/(\d{1,2})\s*(?:אנשים\s*)?טבעונ/u', $t, $m) || preg_match('/טבעונ\S*\s*[:\-]?\s*(\d{1,2})/u', $t, $m)) {
            $vegan = (int) $m[1];
        }
        if (preg_match('/(\d{1,2})\s*(?:אנשים\s*)?צמחונ/u', $t, $m) || preg_match('/צמחונ\S*\s*[:\-]?\s*(\d{1,2})/u', $t, $m)) {
            $veg = (int) $m[1];
        }
        if ($vegan === null && preg_match('/טבעונ/u', $t)) {
            $vegan = 1;
        }
        if ($veg === null && preg_match('/צמחונ/u', $t)) {
            $veg = 1;
        }
        if ($vegan === null && $veg === null) {
            return null;
        }
        $veg = min($party, $veg ?? 0);

        return ['vegetarian_count' => $veg, 'vegan_count' => min($party - $veg, $vegan ?? 0)];
    }

    private function continueBot(EventGuest $guest, WhatsAppConversation $conv, array $cfg, string $text): bool
    {
        $t = trim($text);
        $num = fn (): ?int => preg_match('/(\d{1,2})/', $t, $m) ? (int) $m[1] : null;
        $none = (bool) preg_match('/^(אין|אין ילדים|בלי|לא|0|אפס|כולם אוכלים הכול|רגיל|הכול רגיל)[\s!.]*$/u', $t);
        switch ($conv->step) {
            case 'party':
                if ($num() === null) {
                    $this->reply($guest, 'לא הצלחתי להבין 🙂 השיבו במספר בלבד, למשל 2');

                    return true;
                }
                $this->rsvp->apply($guest, ['party_size' => $num()], 'whatsapp');
                $this->nextStep($guest, $conv, $cfg, 'party');

                return true;
            case 'kids':
                $n = $none ? 0 : $num();
                if ($n === null) {
                    $this->reply($guest, 'לא הצלחתי להבין 🙂 השיבו במספר הילדים, או "אין ילדים"');

                    return true;
                }
                $this->rsvp->apply($guest, ['kids_count' => $n], 'whatsapp');
                $this->nextStep($guest, $conv, $cfg, 'kids');

                return true;
            case 'diet':
                $party = max(1, (int) $guest->party_size);
                if ($none) {
                    $this->rsvp->apply($guest, ['vegetarian_count' => 0, 'vegan_count' => 0], 'whatsapp');
                    $this->nextStep($guest, $conv, $cfg, 'diet');

                    return true;
                }
                $parsed = self::parseDiet($t, $party);
                if ($parsed === null) {
                    $this->askDiet($guest);

                    return true;
                }
                $mentioned_veg = (bool) preg_match('/צמחונ/u', $t);
                $mentioned_vegan = (bool) preg_match('/טבעונ/u', $t);
                $has_number = (bool) preg_match('/\d/u', $t);
                if ($party === 1 || $has_number || ($mentioned_veg && $mentioned_vegan)) {
                    $this->rsvp->apply($guest, $parsed, 'whatsapp');
                    $this->nextStep($guest, $conv, $cfg, 'diet');

                    return true;
                }
                // A family said "there are vegetarians" / "vegans": ask how many.
                $conv->update(['step' => $mentioned_vegan ? 'diet_vegan' : 'diet_veg']);
                $this->reply($guest, $mentioned_vegan ? 'כמה טבעוניים? (השיבו במספר)' : 'כמה צמחוניים? (השיבו במספר)');

                return true;
            case 'diet_veg':
            case 'diet_vegan':
            case 'diet_veg2':
            case 'diet_vegan2':
                $n = $num();
                if ($n === null) {
                    $this->reply($guest, 'לא הצלחתי להבין 🙂 השיבו במספר בלבד, למשל 2');

                    return true;
                }
                $party = max(1, (int) $guest->party_size);
                $vegan = str_starts_with($conv->step, 'diet_vegan');
                $second = str_ends_with($conv->step, '2'); // the second diet question: no further "and also…" round
                $this->rsvp->apply($guest, [$vegan ? 'vegan_count' : 'vegetarian_count' => min($n, $party)], 'whatsapp');
                if ($second) {
                    $this->nextStep($guest, $conv, $cfg, 'diet');

                    return true;
                }
                $conv->update(['step' => $vegan ? 'diet_more_veg' : 'diet_more_vegan']);
                $this->replyButtons($guest, 'ויש גם ' . ($vegan ? 'צמחוניים' : 'טבעוניים') . '?', [['id' => 'diet_more_no', 'title' => 'לא'], ['id' => 'diet_more_yes', 'title' => 'כן']]);

                return true;
            case 'diet_more_veg':
            case 'diet_more_vegan':
                if ($none || !preg_match('/^(כן|יש)/u', $t)) {
                    $this->nextStep($guest, $conv, $cfg, 'diet');

                    return true;
                }
                $more_veg = $conv->step === 'diet_more_veg';
                $conv->update(['step' => $more_veg ? 'diet_veg2' : 'diet_vegan2']);
                $this->reply($guest, $more_veg ? 'כמה צמחוניים? (השיבו במספר)' : 'כמה טבעוניים? (השיבו במספר)');

                return true;
            case 'meal':
                $meals = array_values($cfg['meals']);
                $choice = null;
                if (preg_match('/^(\d{1,2})$/', $t, $m) && isset($meals[(int) $m[1] - 1])) {
                    $choice = $meals[(int) $m[1] - 1];
                } else {
                    foreach ($meals as $meal) {
                        if (mb_stripos($t, $meal) !== false) {
                            $choice = $meal;
                        }
                    }
                }
                $this->rsvp->apply($guest, ['meal' => $choice ?? mb_substr($t, 0, 60)], 'whatsapp');
                $this->nextStep($guest, $conv, $cfg, 'meal');

                return true;
            case 'allergies':
                $this->rsvp->apply($guest, ['allergies' => $t], 'whatsapp');
                $this->nextStep($guest, $conv, $cfg, 'allergies');

                return true;
        }

        return false;
    }

    public function optOut(EventGuest $guest): void
    {
        if (!$guest->wa_opted_out_at) {
            $guest->wa_opted_out_at = now();
            $guest->save();
        }
        WhatsAppSendRecipient::where('event_id', $guest->event_id)->where('guest_id', $guest->id)->where('status', 'pending')
            ->update(['status' => 'skipped', 'skip_reason' => 'opted_out', 'updated_at' => now()]);
    }

    /** Free-form reply inside the 24h window (bot or host). */
    public function reply(EventGuest $guest, string $body, string $by = 'bot'): ?WhatsAppMessage
    {
        try {
            $to = PhoneNormalizer::toWhatsApp((string) $guest->phone);
        } catch (Exception) {
            return null;
        }
        $res = $this->wa->sendText($to, $body);

        return WhatsAppMessage::create([
            'event_id' => $guest->event_id, 'guest_id' => $guest->id, 'direction' => 'out', 'kind' => 'text', 'body' => $body,
            'provider_message_id' => $res->id, 'status' => $res->ok ? 'sent' : 'failed', 'handled' => $by,
            'payload' => $res->ok ? null : ['error' => $res->error],
        ]);
    }

    /** Free-form message with up to 3 quick-reply buttons inside the 24h window (falls back to the same text without buttons). */
    public function replyButtons(EventGuest $guest, string $body, array $buttons): ?WhatsAppMessage
    {
        try {
            $to = PhoneNormalizer::toWhatsApp((string) $guest->phone);
        } catch (Exception) {
            return null;
        }
        $buttons = array_slice($buttons, 0, 3);
        $res = $this->wa->sendButtons($to, $body, $buttons);
        $logged = $body . "\n[" . implode(' | ', array_column($buttons, 'title')) . ']';

        return WhatsAppMessage::create([
            'event_id' => $guest->event_id, 'guest_id' => $guest->id, 'direction' => 'out', 'kind' => 'interactive', 'body' => $logged,
            'provider_message_id' => $res->id, 'status' => $res->ok ? 'sent' : 'failed', 'handled' => 'bot',
            'payload' => $res->ok ? ['buttons' => $buttons] : ['error' => $res->error],
        ]);
    }

    /** @return array{0: ?EventGuest, 1: ?WhatsAppSendRecipient} */
    private function match(string $from, ?string $payload, ?string $context_id): array
    {
        // 1) payload carries the recipient id (rsvp_yes:123)
        if ($payload && preg_match('/:(\d+)$/', $payload, $m)) {
            $r = WhatsAppSendRecipient::find((int) $m[1]);
            if ($r && ($g = EventGuest::find($r->guest_id)) && $this->samePhone($g, $from)) {
                return [$g, $r];
            }
        }
        // 2) reply context → the outbound message
        if ($context_id) {
            $r = WhatsAppSendRecipient::where('provider_message_id', $context_id)->first();
            if ($r && ($g = EventGuest::find($r->guest_id))) {
                return [$g, $r];
            }
        }
        // 3) phone hash → latest outbound to that phone across events
        try {
            $crm = new GuestCrmService();
            $hashes = $crm->phoneHashCandidates($crm->canonicalPhone($from));
        } catch (Exception) {
            return [null, null];
        }
        $guestIds = EventGuest::whereIn('phone_hash', $hashes)->pluck('id');
        if ($guestIds->isEmpty()) {
            return [null, null];
        }
        $r = WhatsAppSendRecipient::whereIn('guest_id', $guestIds)->whereNotNull('sent_at')->orderByDesc('sent_at')->first();
        if ($r) {
            return [EventGuest::find($r->guest_id), $r];
        }
        $conv = WhatsAppConversation::whereIn('guest_id', $guestIds)->orderByDesc('last_inbound_at')->first();

        return [$conv ? EventGuest::find($conv->guest_id) : null, null];
    }

    private function samePhone(EventGuest $g, string $from): bool
    {
        try {
            return PhoneNormalizer::toWhatsApp((string) $g->phone) === PhoneNormalizer::toWhatsApp($from);
        } catch (Exception) {
            return false;
        }
    }

    private function templateStatus(array $value): void
    {
        $id = (string) ($value['message_template_id'] ?? '');
        $event = strtolower((string) ($value['event'] ?? ''));
        if ($id === '' || !in_array($event, ['approved', 'rejected', 'pending'], true)) {
            return;
        }
        \App\Models\WhatsAppTemplate::where('meta_template_id', $id)->update([
            'meta_status' => $event, 'meta_reason' => $value['reason'] ?? null, 'reviewed_at' => now(),
        ]);
    }
}
