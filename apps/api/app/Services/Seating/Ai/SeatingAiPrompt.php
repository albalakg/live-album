<?php

namespace App\Services\Seating\Ai;

/**
 * Prompts for smart arrange.
 *  - rules (default, VERSION_RULES): the model only TRANSLATES the host's requests and the guest notes into structured rules.
 *    Code (SeatingRulesCompiler + SeatingPacker) does the seating, so capacity and ids can never be wrong.
 *  - direct (legacy, VERSION): the model proposes assignments itself (kept for the old OpenAI provider).
 */
class SeatingAiPrompt
{
    public const VERSION = 'seat-v1';

    public const VERSION_RULES = 'seat-rules-v2';

    /** Fixture kinds a rule can point at (same names as SeatingService::FIXTURE_KINDS, minus label). */
    public const TARGETS = ['dance', 'stage', 'bar', 'dj', 'door', 'buffet', 'chuppah'];

    public static function system(): string
    {
        return implode("\n", [
            'You are a seating planner for an Israeli event (wedding, bar/bat mitzvah, party).',
            'Assign guest invitations to tables. Each invitation occupies party_size seats.',
            'Hard rules: never exceed a table\'s free seats; only use the given ids; each guest at most once.',
            'Preferences, in order: keep "together" sets on one table; keep "apart" sets on different tables;',
            'keep each group on as few tables as possible; match guest side to table side when tables have a side;',
            'follow the host instructions and guest notes (e.g. near the dance floor, accessibility, elderly near the exit).',
            'Tables list "near" fixtures (dance floor, stage, bar, door). Guests you cannot place go to unplaced with a short reason.',
            'Reasons are short Hebrew phrases (max 8 words).',
            'Reply with JSON only: {"assignments":[{"guest_id":1,"table_id":2,"reason":"..."}],"unplaced":[{"guest_id":3,"reason":"..."}]}',
        ]);
    }

    public static function rulesSystem(): string
    {
        return implode("\n", [
            'You translate seating requests for an Israeli event (wedding, bar/bat mitzvah, party) into structured rules.',
            'You do NOT seat anyone. A deterministic program seats the guests from your rules; it already keeps every group',
            'on as few tables as possible, matches guest side (bride/groom) to table side and never exceeds a table.',
            'So only output rules that ADD something: the host instructions, and guest notes that matter for seating.',
            '',
            'Input: instructions (free text from the host, usually Hebrew; may be empty), guests (id, name, party = seats, kids,',
            'group_id, side, notes, maybe), groups (id, name, side, people), tables (id, label, seats, side), fixtures (kinds on the map),',
            'constraints (rules the host already saved; never repeat them).',
            '',
            'Rule types:',
            '- together: these guests/groups sit at ONE table. strength must = explicit request; prefer = nice to have (e.g. couples of friends).',
            '  "X next to / with / beside Y" where Y is a person or group = together (never near). A carer, translator or spouse listed',
            '  separately stays together with the person they came for.',
            '- apart: these guests/groups must not share a table (exes, family feud). List the two sides in guest_ids/group_ids together.',
            '- near: seat them close to a fixture (target). Elderly/accessibility/wheelchair/stroller -> near door. VIP, grandparents,',
            '  close family -> near stage or chuppah when asked. Young friends / "party people" -> near dance or dj.',
            '- away_from: keep them far from a fixture (elderly, babies, hearing aids -> away from dj/dance/speakers).',
            '- at_table: seat them at specific table ids (only when the host names a table number/label; match it to the table label).',
            '  "A sits with B at table 5" = one together rule for A+B AND one at_table rule for A+B.',
            '',
            'Resolve names to ids from the guest and group lists (Hebrew names, nicknames, family names, "the Cohens" = guests named',
            'Cohen / group Cohen). Use group_ids for whole groups. Never invent ids. If a request names someone you cannot find, or',
            'needs a fixture that is not on the map, put it in unresolved instead of guessing.',
            'source = the exact request text or note the rule came from (max 80 chars). explanation = short Hebrew (max 12 words).',
            'summary = 1-2 short Hebrew sentences on what you understood. Reply with JSON only, matching the schema.',
        ]);
    }

    public static function user(array $input): string
    {
        return json_encode([
            'mode'         => $input['mode'],
            'instructions' => $input['instructions'] ?: null,
            'tables'       => $input['tables'],
            'guests'       => $input['guests'],
            'constraints'  => $input['constraints'],
            'already_seated' => $input['kept'],
        ], JSON_UNESCAPED_UNICODE);
    }

    /** Compact per-run data for the rules prompt (names and notes only; no phones or emails). */
    public static function rulesUser(array $input): string
    {
        return json_encode([
            'instructions' => $input['instructions'] ?: null,
            'fixtures'     => $input['fixture_kinds'] ?? [],
            'groups'       => $input['groups'] ?? [],
            'tables'       => array_map(fn ($t) => array_filter(['id' => $t['id'], 'label' => $t['label'], 'seats' => $t['seats'], 'side' => $t['side'] ?? null], fn ($v) => $v !== null), $input['tables']),
            'guests'       => array_map(fn ($g) => array_filter([
                'id' => $g['id'], 'name' => $g['name'], 'party' => $g['party_size'], 'kids' => ($g['kids'] ?? 0) ?: null,
                'group_id' => $g['group_id'] ?? null, 'side' => $g['side'] ?? null, 'notes' => $g['notes'] ?? null, 'maybe' => $g['maybe'] ?? null,
            ], fn ($v) => $v !== null), $input['guests']),
            'constraints'  => $input['constraints'],
        ], JSON_UNESCAPED_UNICODE);
    }

    public static function rulesSchema(): array
    {
        $ids = ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 200];

        return [
            'type' => 'object',
            'properties' => [
                'rules' => ['type' => 'array', 'maxItems' => 80, 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'type'        => ['type' => 'string', 'enum' => ['together', 'apart', 'near', 'away_from', 'at_table']],
                        'strength'    => ['type' => 'string', 'enum' => ['must', 'prefer']],
                        'guest_ids'   => $ids,
                        'group_ids'   => $ids,
                        'target'      => ['type' => 'string', 'enum' => array_merge(self::TARGETS, ['none'])],
                        'table_ids'   => $ids,
                        'source'      => ['type' => 'string'],
                        'explanation' => ['type' => 'string'],
                    ],
                    'required' => ['type', 'strength', 'guest_ids', 'group_ids', 'target', 'table_ids', 'source', 'explanation'],
                    'additionalProperties' => false,
                ]],
                'unresolved' => ['type' => 'array', 'maxItems' => 30, 'items' => [
                    'type' => 'object',
                    'properties' => ['request' => ['type' => 'string'], 'reason' => ['type' => 'string']],
                    'required' => ['request', 'reason'],
                    'additionalProperties' => false,
                ]],
                'summary' => ['type' => 'string'],
            ],
            'required' => ['rules', 'unresolved', 'summary'],
            'additionalProperties' => false,
        ];
    }

    /** Rough token estimate (Hebrew ~ 2.5 chars/token in JSON). */
    public static function estimateTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 2.5);
    }
}
