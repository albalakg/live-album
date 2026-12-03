<?php

namespace App\Services\Seating;

use App\Services\Seating\Ai\SeatingAiPrompt;

/**
 * AI rules -> what the deterministic packer understands, and back -> a plain explanation of the result.
 *
 * The model only names guests, groups, tables and fixtures. Everything else is code:
 *  - ids are checked against this event's guests / groups / tables (unknown ids are dropped and reported);
 *  - "near X" / "away from X" become per-table scores from the real distances on the floor plan;
 *  - "together (must)" and "apart" become packer constraints; "together (prefer)" becomes soft affinity;
 *  - after packing, every rule is checked against the result (met / partial / unmet).
 */
class SeatingRulesCompiler
{
    public const TARGET_LABELS = [
        'dance' => 'רחבת הריקודים', 'stage' => 'הבמה', 'bar' => 'הבר', 'dj' => 'עמדת ה-DJ',
        'door' => 'הכניסה', 'buffet' => 'המזנון', 'chuppah' => 'החופה',
    ];

    private const NEAR_SCORE = ['must' => 140.0, 'prefer' => 90.0];
    private const AT_TABLE_SCORE = ['must' => 320.0, 'prefer' => 180.0];

    /** @var array<int, array> guest_id => guest row */
    private array $guests = [];

    /** @var array<int, int[]> group_id => guest ids */
    private array $groupMembers = [];

    /** @var array<int, array> table_id => table row */
    private array $tables = [];

    /** @var array<string, int[]> target => table ids considered "near" (closest first) */
    private array $nearSets = [];

    /**
     * @param array $problem SeatingAiService::buildProblem() output (guests, tables with centre x/y, fixtures)
     */
    public function __construct(private array $problem)
    {
        foreach ($problem['guests'] as $g) {
            $this->guests[(int) $g['id']] = $g;
            if (!empty($g['group_id'])) {
                $this->groupMembers[(int) $g['group_id']][] = (int) $g['id'];
            }
        }
        foreach ($problem['tables'] as $t) {
            $this->tables[(int) $t['id']] = $t;
        }
    }

    /**
     * @param array $raw provider output ['rules' => [...], 'unresolved' => [...], 'summary' => string]
     * @return array ['constraints' => [...], 'prefs' => [...], 'affinity' => [...], 'rules' => [...normalised], 'unresolved' => [...]]
     */
    public function compile(array $raw): array
    {
        $constraints = [];
        $prefs = [];
        $affinity = [];
        $rules = [];
        $unresolved = [];
        foreach (array_slice((array) ($raw['unresolved'] ?? []), 0, 30) as $u) {
            $req = $this->clip($u['request'] ?? '', 80);
            if ($req !== '') {
                $unresolved[] = ['request' => $req, 'reason' => $this->clip($u['reason'] ?? '', 120) ?: 'לא זוהה'];
            }
        }

        foreach ($this->mergeDuplicates(array_slice((array) ($raw['rules'] ?? []), 0, 80)) as $r) {
            $type = (string) ($r['type'] ?? '');
            if (!in_array($type, ['together', 'apart', 'near', 'away_from', 'at_table'], true)) {
                continue;
            }
            $strength = ($r['strength'] ?? 'prefer') === 'must' ? 'must' : 'prefer';
            $source = $this->clip($r['source'] ?? '', 80);
            $explanation = $this->clip($r['explanation'] ?? '', 90);

            $guest_ids = [];
            $dropped = 0;
            foreach ((array) ($r['guest_ids'] ?? []) as $id) {
                isset($this->guests[(int) $id]) ? $guest_ids[(int) $id] = true : $dropped++;
            }
            $group_ids = [];
            foreach ((array) ($r['group_ids'] ?? []) as $id) {
                isset($this->groupMembers[(int) $id]) ? $group_ids[(int) $id] = true : $dropped++;
            }
            $guest_ids = array_keys($guest_ids);
            $group_ids = array_keys($group_ids);
            $sides = array_merge(
                array_map(fn ($gid) => [$gid], $guest_ids),
                array_map(fn ($grp) => $this->groupMembers[$grp], $group_ids)
            );
            $members = array_values(array_unique(array_merge(...($sides ?: [[]]))));

            $rule = [
                'id' => count($rules) + 1, 'type' => $type, 'strength' => $strength,
                'guest_ids' => $guest_ids, 'group_ids' => $group_ids, 'members' => $members,
                'target' => null, 'table_ids' => [], 'source' => $source, 'explanation' => $explanation,
                'dropped_ids' => $dropped,
            ];

            $skip = null;
            if ($members === []) {
                $skip = 'לא נמצאו האורחים שהבקשה מזכירה';
            } elseif ($type === 'together') {
                if (count($members) < 2) {
                    $skip = 'צריך לפחות שני אורחים';
                } elseif ($strength === 'must' && $this->people($members) > $this->maxSeats()) {
                    // cannot fit one table: keep them as close as possible (soft) and say so
                    $rule['strength'] = 'prefer';
                    $unresolved[] = ['request' => $source ?: $explanation, 'reason' => 'יותר מדי אנשים לשולחן אחד (' . $this->people($members) . ' מקומות); נושיב אותם קרוב ככל האפשר'];
                    foreach ($members as $a) {
                        foreach ($members as $b) {
                            if ($a !== $b) {
                                $affinity[$a][$b] = true;
                            }
                        }
                    }
                } elseif ($strength === 'must') {
                    $constraints[] = ['type' => 'together', 'guest_ids' => $members];
                } else {
                    foreach ($members as $a) {
                        foreach ($members as $b) {
                            if ($a !== $b) {
                                $affinity[$a][$b] = true;
                            }
                        }
                    }
                }
            } elseif ($type === 'apart') {
                if (count($sides) < 2) {
                    $skip = 'צריך לפחות שני צדדים להפרדה';
                } else {
                    foreach ($this->crossPairs($sides) as [$a, $b]) {
                        $constraints[] = ['type' => 'apart', 'guest_ids' => [$a, $b]];
                    }
                    $rule['sides'] = $sides;
                }
            } elseif ($type === 'near' || $type === 'away_from') {
                $target = (string) ($r['target'] ?? 'none');
                $near = in_array($target, SeatingAiPrompt::TARGETS, true) ? $this->nearSet($target, $members) : [];
                if ($near === []) {
                    $skip = in_array($target, SeatingAiPrompt::TARGETS, true)
                        ? 'אין ' . self::TARGET_LABELS[$target] . ' במפה'
                        : 'לא צוין ליד מה';
                } else {
                    $rule['target'] = $target;
                    $rule['near_table_ids'] = $near;
                    $base = self::NEAR_SCORE[$strength];
                    $n = count($near);
                    foreach ($members as $gid) {
                        foreach ($near as $rank => $tid) {
                            // closest table gets the full score, the edge of the "near" zone about half
                            $score = $base * (1 - 0.5 * ($n > 1 ? $rank / ($n - 1) : 0));
                            $prefs[$gid][$tid] = ($prefs[$gid][$tid] ?? 0) + ($type === 'near' ? $score : -$score);
                        }
                    }
                }
            } elseif ($type === 'at_table') {
                $tids = array_values(array_filter(array_map('intval', (array) ($r['table_ids'] ?? [])), fn ($t) => isset($this->tables[$t])));
                if ($tids === []) {
                    $skip = 'השולחן שצוין לא קיים במפה';
                } else {
                    $rule['table_ids'] = $tids;
                    foreach ($members as $gid) {
                        foreach ($tids as $tid) {
                            $prefs[$gid][$tid] = ($prefs[$gid][$tid] ?? 0) + self::AT_TABLE_SCORE[$strength];
                        }
                    }
                }
            }

            if ($skip !== null) {
                $unresolved[] = ['request' => $source ?: $explanation, 'reason' => $skip];
                continue;
            }
            $rules[] = $rule;
        }

        return [
            'constraints' => $constraints,
            'prefs'       => $prefs,
            'affinity'    => $affinity,
            'rules'       => $rules,
            'unresolved'  => array_slice($unresolved, 0, 40),
        ];
    }

    /**
     * Check every compiled rule against the final seating. Adds status (met|partial|unmet|not_seated) and counts.
     *
     * @param array $rules       compile()['rules']
     * @param array $assignments final [['guest_id','table_id'], ...] including kept guests
     */
    public function evaluate(array $rules, array $assignments): array
    {
        $at = [];
        foreach ($assignments as $a) {
            $at[(int) $a['guest_id']] = (int) $a['table_id'];
        }
        $out = [];
        foreach ($rules as $r) {
            $seated = array_values(array_filter($r['members'], fn ($gid) => isset($at[$gid])));
            $ok = 0;
            $total = count($seated);
            switch ($r['type']) {
                case 'together':
                    $tables = array_count_values(array_map(fn ($gid) => $at[$gid], $seated));
                    $ok = $tables ? max($tables) : 0; // members on the biggest shared table
                    break;
                case 'apart':
                    $clash = [];
                    foreach ($this->crossPairs($r['sides'] ?? []) as [$a, $b]) {
                        if (isset($at[$a], $at[$b]) && $at[$a] === $at[$b]) {
                            $clash[$a] = $clash[$b] = true;
                        }
                    }
                    $ok = $total - count($clash);
                    break;
                case 'near':
                    $ok = count(array_filter($seated, fn ($gid) => in_array($at[$gid], $r['near_table_ids'], true)));
                    break;
                case 'away_from':
                    $ok = count(array_filter($seated, fn ($gid) => !in_array($at[$gid], $r['near_table_ids'], true)));
                    break;
                case 'at_table':
                    $ok = count(array_filter($seated, fn ($gid) => in_array($at[$gid], $r['table_ids'], true)));
                    break;
            }
            $status = $total === 0 ? 'not_seated' : ($ok === $total ? 'met' : ($ok > 0 ? 'partial' : 'unmet'));
            $out[] = [
                'id'          => $r['id'],
                'type'        => $r['type'],
                'strength'    => $r['strength'],
                'target'      => $r['target'],
                'guest_ids'   => array_slice($r['members'], 0, 60),
                'group_ids'   => $r['group_ids'],
                'table_ids'   => $r['table_ids'] ?: ($r['near_table_ids'] ?? []),
                'people'      => count($r['members']),
                'source'      => $r['source'],
                'explanation' => $r['explanation'] ?: $this->describe($r),
                'status'      => $status,
                'ok'          => $ok,
                'total'       => $total,
                'dropped_ids' => $r['dropped_ids'],
            ];
        }

        return $out;
    }

    /** Short Hebrew tag for the per-guest reason ("ליד הכניסה"), for the rules this guest's table satisfies. */
    public function reasonTags(array $rules, int $guest_id, int $table_id): array
    {
        $tags = [];
        foreach ($rules as $r) {
            if (!in_array($guest_id, $r['members'], true)) {
                continue;
            }
            if ($r['type'] === 'near' && in_array($table_id, $r['near_table_ids'], true)) {
                $tags[] = 'ליד ' . self::TARGET_LABELS[$r['target']];
            } elseif ($r['type'] === 'away_from' && !in_array($table_id, $r['near_table_ids'], true)) {
                $tags[] = 'רחוק מ' . self::TARGET_LABELS[$r['target']];
            } elseif ($r['type'] === 'at_table' && in_array($table_id, $r['table_ids'], true)) {
                $tags[] = 'לפי בקשה לשולחן';
            } elseif ($r['type'] === 'together' && $r['strength'] === 'must') {
                $tags[] = 'לפי בקשה לשבת יחד';
            }
        }

        return array_values(array_unique($tags));
    }

    /** Code-side stats on the result: whole groups, side matches. */
    public function stats(array $assignments): array
    {
        $at = [];
        foreach ($assignments as $a) {
            $at[(int) $a['guest_id']] = (int) $a['table_id'];
        }
        $groups_total = 0;
        $groups_whole = 0;
        foreach ($this->groupMembers as $ids) {
            $seated = array_filter($ids, fn ($gid) => isset($at[$gid]));
            if (count($seated) < 2) {
                continue;
            }
            $groups_total++;
            if (count(array_unique(array_map(fn ($gid) => $at[$gid], $seated))) === 1) {
                $groups_whole++;
            }
        }
        $side_checked = 0;
        $side_match = 0;
        foreach ($at as $gid => $tid) {
            $gs = $this->guests[$gid]['side'] ?? null;
            $ts = $this->tables[$tid]['side'] ?? null;
            if ($gs && $ts) {
                $side_checked++;
                $side_match += ($gs === $ts || $ts === 'shared' || $gs === 'shared') ? 1 : 0;
            }
        }

        return [
            'groups_total' => $groups_total, 'groups_whole' => $groups_whole,
            'side_checked' => $side_checked, 'side_match' => $side_match,
        ];
    }

    /**
     * Tables closest to the fixtures of this kind, nearest first. The zone is the closest third of the tables,
     * grown until it has room for the people of the rule (x1.3), never more than half the tables.
     */
    private function nearSet(string $target, array $members): array
    {
        $key = $target . ':' . count($members);
        if (isset($this->nearSets[$key])) {
            return $this->nearSets[$key];
        }
        $fixtures = array_values(array_filter($this->problem['fixtures'] ?? [], fn ($f) => ($f['kind'] ?? '') === $target));
        if ($fixtures === [] || $this->tables === []) {
            return $this->nearSets[$key] = [];
        }
        $dist = [];
        foreach ($this->tables as $tid => $t) {
            $d = INF;
            foreach ($fixtures as $f) {
                // distance from the table centre to the fixture rectangle
                $dx = max($f['x'] - $t['x'], 0, $t['x'] - ($f['x'] + $f['w']));
                $dy = max($f['y'] - $t['y'], 0, $t['y'] - ($f['y'] + $f['h']));
                $d = min($d, hypot($dx, $dy));
            }
            $dist[$tid] = $d;
        }
        asort($dist);
        $ordered = array_keys($dist);
        $people = array_sum(array_map(fn ($gid) => max(1, (int) ($this->guests[$gid]['party'] ?? 1)), $members));
        $n = count($ordered);
        $min = max(1, (int) ceil($n / 3));
        $max = max(1, (int) ceil($n / 2));
        $set = [];
        $seats = 0;
        foreach ($ordered as $i => $tid) {
            if ($i >= $max || ($i >= $min && $seats >= $people * 1.3)) {
                break;
            }
            $set[] = $tid;
            $seats += (int) $this->tables[$tid]['seats'];
        }

        return $this->nearSets[$key] = $set;
    }

    private function people(array $ids): int
    {
        return array_sum(array_map(fn ($gid) => max(1, (int) ($this->guests[$gid]['party'] ?? 1)), $ids));
    }

    private function maxSeats(): int
    {
        return $this->tables ? max(array_map(fn ($t) => (int) $t['seats'], $this->tables)) : 0;
    }

    /** All guest pairs that are on different sides. */
    private function crossPairs(array $sides): array
    {
        $pairs = [];
        $count = count($sides);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                foreach ($sides[$i] as $a) {
                    foreach ($sides[$j] as $b) {
                        if ($a !== $b) {
                            $pairs[] = [$a, $b];
                        }
                    }
                }
            }
        }

        return array_slice($pairs, 0, 5000);
    }

    private function describe(array $r): string
    {
        return match ($r['type']) {
            'together'  => 'לשבת יחד',
            'apart'     => 'לא באותו שולחן',
            'near'      => 'ליד ' . self::TARGET_LABELS[$r['target']],
            'away_from' => 'רחוק מ' . self::TARGET_LABELS[$r['target']],
            'at_table'  => 'בשולחן שנבחר',
            default     => '',
        };
    }

    private function clip(mixed $v, int $n): string
    {
        return mb_substr(trim((string) $v), 0, $n);
    }

    /**
     * The model sometimes splits one request into a rule per person
     * ("grandma near the door", "grandpa near the door"). For placement rules
     * the union means the same thing, so merge them and show the host one line.
     * together/apart are never merged: their sides matter.
     */
    private function mergeDuplicates(array $rules): array
    {
        $out = [];
        $index = [];
        foreach ($rules as $r) {
            if (!is_array($r)) {
                continue;
            }
            $type = (string) ($r['type'] ?? '');
            if (!in_array($type, ['near', 'away_from', 'at_table'], true)) {
                $out[] = $r;
                continue;
            }
            $tables = array_map('intval', (array) ($r['table_ids'] ?? []));
            sort($tables);
            $key = implode('|', [
                $type, ($r['strength'] ?? 'prefer') === 'must' ? 'must' : 'prefer',
                (string) ($r['target'] ?? ''), implode(',', $tables), trim((string) ($r['explanation'] ?? '')),
            ]);
            if (!isset($index[$key])) {
                $index[$key] = count($out);
                $out[] = $r;
                continue;
            }
            $i = $index[$key];
            foreach (['guest_ids', 'group_ids'] as $f) {
                $out[$i][$f] = array_values(array_unique(array_merge(
                    array_map('intval', (array) ($out[$i][$f] ?? [])),
                    array_map('intval', (array) ($r[$f] ?? []))
                )));
            }
        }
        return $out;
    }
}
