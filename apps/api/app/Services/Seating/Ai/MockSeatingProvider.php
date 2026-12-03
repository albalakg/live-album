<?php

namespace App\Services\Seating\Ai;

use App\Services\Seating\SeatingPacker;

/**
 * Local stand-in for the AI provider (no API key needed). Deterministic: it runs the
 * packer on the same compact input and reports estimated tokens, cost 0.
 * rules(): a few keyword rules on guest notes (accessibility -> near the door, VIP -> near the stage), so the
 * rules pipeline can be tried locally without a key.
 */
class MockSeatingProvider implements SeatingRulesProvider
{
    private const NOTE_RULES = [
        ['/נגיש|כיסא גלגלים|הליכון|wheelchair|accessib/iu', 'near', 'door', 'נגישות: ליד הכניסה'],
        ['/vip|מכובד/iu', 'near', 'stage', 'אורחי כבוד ליד הבמה'],
        ['/מבוגר|קשיש|elderly|מכשיר שמיעה/iu', 'away_from', 'dj', 'מבוגרים רחוק מהרמקולים'],
    ];

    public function rules(array $input): array
    {
        $rules = [];
        foreach (self::NOTE_RULES as [$re, $type, $target, $why]) {
            $ids = [];
            foreach ($input['guests'] as $g) {
                if (!empty($g['notes']) && preg_match($re, (string) $g['notes'])) {
                    $ids[] = (int) $g['id'];
                }
            }
            if ($ids && in_array($target, $input['fixture_kinds'] ?? [], true)) {
                $rules[] = ['type' => $type, 'strength' => 'prefer', 'guest_ids' => $ids, 'group_ids' => [], 'target' => $target,
                    'table_ids' => [], 'source' => 'הערות אורחים', 'explanation' => $why];
            }
        }
        $prompt = SeatingAiPrompt::rulesSystem() . SeatingAiPrompt::rulesUser($input);

        return [
            'rules'      => $rules,
            'unresolved' => trim((string) ($input['instructions'] ?? '')) !== ''
                ? [['request' => mb_substr((string) $input['instructions'], 0, 80), 'reason' => 'מצב פיתוח: הנחיות חופשיות נקראות רק עם Grok']]
                : [],
            'summary'    => 'מצב פיתוח (בלי AI): כללים פשוטים מהערות האורחים.',
            'tokens_in'  => SeatingAiPrompt::estimateTokens($prompt),
            'tokens_out' => 200,
            'model'      => $this->model(),
            'cost_usd'   => 0.0,
            'latency_ms' => 0,
        ];
    }

    public function name(): string
    {
        return 'mock';
    }

    public function model(): string
    {
        return 'mock-seating-v1';
    }

    public function propose(array $input): array
    {
        $tables = array_map(fn ($t) => ['id' => $t['id'], 'label' => $t['label'], 'seats' => $t['free'], 'side' => $t['side']], $input['tables']);
        $guests = array_map(fn ($g) => [
            'id' => $g['id'], 'name' => $g['name'], 'party' => $g['party_size'],
            'group_id' => $g['group_id'], 'group_name' => $g['group'], 'side' => $g['side'],
        ], $input['guests']);
        $constraints = array_map(fn ($c) => ['type' => $c['type'], 'guest_ids' => $c['guest_ids']], $input['constraints']);

        $result = (new SeatingPacker())->pack($tables, $guests, $constraints, []);

        $prompt = SeatingAiPrompt::system() . SeatingAiPrompt::user($input);
        $out = json_encode($result, JSON_UNESCAPED_UNICODE);

        return [
            'assignments' => array_map(fn ($a) => [
                'guest_id' => $a['guest_id'],
                'table_id' => $a['table_id'],
                'reason'   => $a['reason'],
            ], $result['assignments']),
            'unplaced'    => $result['unplaced'],
            'tokens_in'   => SeatingAiPrompt::estimateTokens($prompt),
            'tokens_out'  => SeatingAiPrompt::estimateTokens($out),
            'model'       => $this->model(),
        ];
    }
}
