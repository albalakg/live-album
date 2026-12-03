<?php

namespace App\Services\Seating\Layout;

/**
 * Pure geometry for the photo import: normalised image boxes -> canvas tables/fixtures (same units and table sizes as the
 * web builder, apps/web/src/helpers/seating/engine.ts), spread so no two pieces overlap, snapped to the 24px grid.
 */
class LayoutGeometry
{
    public const GRID = 24;
    private const PAD = 26;
    private const PITCH = 28;
    private const REGION_W = 2000;
    private const REGION_H = 1400;
    private const ORIGIN_X = 200;
    private const ORIGIN_Y = 200;
    private const GAP = 30; // free space between two pieces (room for chairs + a walkway)

    public const FIXTURE_LABELS = [
        'dance' => 'רחבת ריקודים', 'stage' => 'במה', 'bar' => 'בר', 'dj' => 'DJ', 'door' => 'כניסה',
        'buffet' => 'מזנון', 'chuppah' => 'חופה', 'label' => 'טקסט',
    ];

    /** Box size for a table with this many seats (mirror of applySize() in the web engine). */
    public static function tableSize(string $shape, int $seats): array
    {
        if ($shape === 'round') {
            $d = max(96, min(260, $seats * self::PITCH / M_PI));
            $box = (int) round($d + self::PAD * 2);

            return [$box, $box];
        }
        $per = $seats * self::PITCH;
        $sw = max(100, min(320, $per * 0.28));
        $sh = max(72, min(200, $per / 2 - $sw));

        return [(int) round($sw + self::PAD * 2), (int) round($sh + self::PAD * 2)];
    }

    /**
     * @param array $ai     validated model output (LayoutImportPrompt::schema)
     * @param int   $width  image width in px (aspect ratio only)
     * @param int   $height image height in px
     * @return array ['tables' => [...], 'fixtures' => [...], 'spread' => float]
     */
    public static function build(array $ai, int $width, int $height, int $default_seats, int $min_seats = 2, int $max_seats = 30): array
    {
        $ar = $height > 0 ? $width / $height : 1.0;
        if ($ar >= self::REGION_W / self::REGION_H) {
            $rw = self::REGION_W;
            $rh = self::REGION_W / $ar;
        } else {
            $rh = self::REGION_H;
            $rw = self::REGION_H * $ar;
        }
        $sx = $rw / 1000;
        $sy = $rh / 1000;

        $default = (int) ($ai['default_seats'] ?? 0) ?: $default_seats;
        $items = [];
        foreach (array_slice($ai['tables'] ?? [], 0, 200) as $t) {
            $shape = ($t['shape'] ?? 'round') === 'rect' ? 'rect' : 'round';
            $seats = (int) ($t['seats'] ?? 0) ?: ($shape === 'rect' && !($ai['default_seats'] ?? 0) ? 8 : $default);
            $seats = max($min_seats, min($max_seats, $seats));
            [$w, $h] = self::tableSize($shape, $seats);
            $rot = (int) ($t['rot'] ?? 0);
            $rot = $shape === 'rect' ? (int) (round($rot / 90) * 90) % 180 : 0; // plans are axis aligned: 0 or 90
            $items[] = [
                'kind' => 'table', 'shape' => $shape, 'seats' => $seats, 'label' => mb_substr(trim((string) ($t['label'] ?? '')), 0, 60),
                'cx' => self::ORIGIN_X + (float) $t['x'] * $sx, 'cy' => self::ORIGIN_Y + (float) $t['y'] * $sy,
                'w' => $w, 'h' => $h, 'rot' => $rot, 'fixed' => false,
            ];
        }
        foreach (self::cleanFixtures(array_slice($ai['fixtures'] ?? [], 0, 40)) as $f) {
            $kind = array_key_exists($f['kind'] ?? '', self::FIXTURE_LABELS) ? $f['kind'] : 'label';
            $items[] = [
                'kind' => 'fixture', 'fkind' => $kind, 'label' => mb_substr(trim((string) ($f['label'] ?? '')), 0, 40) ?: self::FIXTURE_LABELS[$kind],
                'cx' => self::ORIGIN_X + (float) $f['x'] * $sx, 'cy' => self::ORIGIN_Y + (float) $f['y'] * $sy,
                'w' => (int) max(60, min(2000, round((float) $f['w'] * $sx))), 'h' => (int) max(40, min(2000, round((float) $f['h'] * $sy))),
                'rot' => 0, 'fixed' => true,
            ];
        }

        $spread = self::spread($items);
        self::relax($items);

        $tables = [];
        $fixtures = [];
        $table_items = array_values(array_filter($items, fn ($i) => $i['kind'] === 'table'));
        // number unlabelled tables in reading order: rows top -> bottom, right -> left inside a row (Hebrew)
        $order = array_keys($table_items);
        usort($order, function ($a, $b) use ($table_items) {
            $ra = (int) floor($table_items[$a]['cy'] / 200);
            $rb = (int) floor($table_items[$b]['cy'] / 200);

            return [$ra, -$table_items[$a]['cx']] <=> [$rb, -$table_items[$b]['cx']];
        });
        $n = 0;
        $used = [];
        foreach ($table_items as &$t) {
            if (preg_match('/^\d+$/', $t['label'])) {
                $t['label'] = 'שולחן ' . $t['label']; // "12" written on the plan -> "שולחן 12"
            }
            if ($t['label'] !== '') {
                $used[$t['label']] = true;
            }
        }
        unset($t);
        $batch = substr(bin2hex(random_bytes(3)), 0, 6);
        foreach ($order as $idx) {
            $t = $table_items[$idx];
            $label = $t['label'];
            if ($label === '') {
                do {
                    $n++;
                    $label = 'שולחן ' . $n;
                } while (isset($used[$label]));
            }
            $vw = $t['rot'] === 90 ? $t['h'] : $t['w'];
            $vh = $t['rot'] === 90 ? $t['w'] : $t['h'];
            $tables[] = [
                'id' => null, 'key' => 'ai' . $batch . '-' . count($tables), 'label' => $label, 'shape' => $t['shape'],
                'seats' => $t['seats'], 'side' => null,
                // stored box is unrotated, centred on the same point
                'x' => self::snap($t['cx'] - $t['w'] / 2), 'y' => self::snap($t['cy'] - $t['h'] / 2),
                'w' => $t['w'], 'h' => $t['h'], 'rot' => $t['rot'], '_vw' => $vw, '_vh' => $vh,
            ];
        }
        foreach ($items as $i) {
            if ($i['kind'] !== 'fixture') {
                continue;
            }
            $fixtures[] = [
                'id' => 'fai' . $batch . count($fixtures), 'kind' => $i['fkind'], 'label' => $i['label'],
                'x' => self::snap($i['cx'] - $i['w'] / 2), 'y' => self::snap($i['cy'] - $i['h'] / 2),
                'w' => $i['w'], 'h' => $i['h'], 'rot' => 0,
            ];
        }
        $tables = array_map(function ($t) {
            unset($t['_vw'], $t['_vh']);

            return $t;
        }, $tables);

        return ['tables' => $tables, 'fixtures' => $fixtures, 'spread' => round($spread, 2)];
    }

    private const SYNONYMS = [
        'dance'   => '/רחבה|רחבת|dance|dancefloor/iu',
        'stage'   => '/^במה|stage|bima|בימה/iu',
        'bar'     => '/^בר$|^bar$|cocktail/iu',
        'dj'      => '/\bdj\b|די.?ג.?יי|דיג.?יי|רמקול|speaker/iu',
        'door'    => '/כניסה|יציאה|entrance|entry|exit|door/iu',
        'buffet'  => '/מזנון|בופה|buffet|food/iu',
        'chuppah' => '/חופה|chuppah|huppah|canopy/iu',
    ];

    /**
     * "label" fixtures whose text names a known kind become that kind; two fixtures of the same kind whose boxes overlap
     * (or whose centres are very close) are one area drawn twice -> keep the bigger box.
     */
    public static function cleanFixtures(array $fixtures): array
    {
        foreach ($fixtures as &$f) {
            if (($f['kind'] ?? 'label') === 'label') {
                foreach (self::SYNONYMS as $kind => $re) {
                    if (preg_match($re, trim((string) ($f['label'] ?? '')))) {
                        $f['kind'] = $kind;
                        break;
                    }
                }
            }
        }
        unset($f);
        $out = [];
        foreach ($fixtures as $f) {
            $merged = false;
            foreach ($out as &$o) {
                if ($o['kind'] !== $f['kind'] || $f['kind'] === 'label') {
                    continue;
                }
                $ox = min($o['x'] + $o['w'] / 2, $f['x'] + $f['w'] / 2) - max($o['x'] - $o['w'] / 2, $f['x'] - $f['w'] / 2);
                $oy = min($o['y'] + $o['h'] / 2, $f['y'] + $f['h'] / 2) - max($o['y'] - $o['h'] / 2, $f['y'] - $f['h'] / 2);
                $close = hypot($o['x'] - $f['x'], $o['y'] - $f['y']) < 60;
                if (($ox > 0 && $oy > 0) || $close) {
                    if ($f['w'] * $f['h'] > $o['w'] * $o['h']) {
                        $o = array_merge($f, ['label' => $o['label'] ?: $f['label']]);
                    }
                    $merged = true;
                    break;
                }
            }
            unset($o);
            if (!$merged) {
                $out[] = $f;
            }
        }

        return $out;
    }

    /** Scale the whole drawing up (about its centre, max x2.2) until tables are not packed tighter than their real size. */
    private static function spread(array &$items): float
    {
        $tables = array_values(array_filter(array_keys($items), fn ($k) => $items[$k]['kind'] === 'table'));
        if (count($tables) < 2) {
            return 1.0;
        }
        $ratios = [];
        foreach ($tables as $i) {
            // nearest neighbour only: one tight pair in a messy sketch should not blow up the whole plan
            $best = INF;
            $ratio = 1.0;
            foreach ($tables as $j) {
                if ($i === $j) {
                    continue;
                }
                $d = hypot($items[$i]['cx'] - $items[$j]['cx'], $items[$i]['cy'] - $items[$j]['cy']);
                if ($d < $best) {
                    $best = $d;
                    $min = (max($items[$i]['w'], $items[$i]['h']) + max($items[$j]['w'], $items[$j]['h'])) / 2 + self::GAP;
                    $ratio = $d > 1 ? $min / $d : 2.2;
                }
            }
            $ratios[] = $ratio;
        }
        sort($ratios);
        // the median pair decides (robust to a few outliers); relax() fixes the rest
        $need = max(1.0, min(2.2, $ratios[(int) floor(count($ratios) / 2)]));
        if ($need <= 1.0) {
            return 1.0;
        }
        $cx = self::ORIGIN_X + self::REGION_W / 2;
        $cy = self::ORIGIN_Y + self::REGION_H / 2;
        foreach ($items as &$it) {
            $it['cx'] = $cx + ($it['cx'] - $cx) * $need;
            $it['cy'] = $cy + ($it['cy'] - $cy) * $need;
            if ($it['kind'] === 'fixture') {
                $it['w'] = (int) min(2000, round($it['w'] * $need));
                $it['h'] = (int) min(2000, round($it['h'] * $need));
            }
        }
        unset($it);
        // keep the top-left corner on the canvas
        $minx = min(array_map(fn ($i) => $i['cx'] - $i['w'] / 2, $items));
        $miny = min(array_map(fn ($i) => $i['cy'] - $i['h'] / 2, $items));
        $dx = $minx < 48 ? 48 - $minx : 0;
        $dy = $miny < 48 ? 48 - $miny : 0;
        foreach ($items as &$it) {
            $it['cx'] += $dx;
            $it['cy'] += $dy;
        }
        unset($it);

        return $need;
    }

    /** Push overlapping pieces apart along the shorter axis. Fixtures stay put; tables move. */
    private static function relax(array &$items): void
    {
        $keys = array_keys($items);
        for ($iter = 0; $iter < 60; $iter++) {
            $moved = false;
            foreach ($keys as $a) {
                foreach ($keys as $b) {
                    if ($b <= $a || ($items[$a]['fixed'] && $items[$b]['fixed'])) {
                        continue;
                    }
                    [$aw, $ah] = self::visual($items[$a]);
                    [$bw, $bh] = self::visual($items[$b]);
                    $gap = ($items[$a]['fixed'] || $items[$b]['fixed']) ? self::GAP / 2 : self::GAP;
                    $ox = ($aw + $bw) / 2 + $gap - abs($items[$a]['cx'] - $items[$b]['cx']);
                    $oy = ($ah + $bh) / 2 + $gap - abs($items[$a]['cy'] - $items[$b]['cy']);
                    if ($ox <= 0 || $oy <= 0) {
                        continue;
                    }
                    $moved = true;
                    $axis = $ox < $oy ? 'cx' : 'cy';
                    $push = ($ox < $oy ? $ox : $oy) + 1;
                    $dir = $items[$a][$axis] <= $items[$b][$axis] ? -1 : 1;
                    if ($items[$a]['fixed']) {
                        $items[$b][$axis] -= $dir * $push;
                    } elseif ($items[$b]['fixed']) {
                        $items[$a][$axis] += $dir * $push;
                    } else {
                        $items[$a][$axis] += $dir * $push / 2;
                        $items[$b][$axis] -= $dir * $push / 2;
                    }
                }
            }
            if (!$moved) {
                break;
            }
        }
    }

    private static function visual(array $i): array
    {
        return ($i['rot'] ?? 0) === 90 ? [$i['h'], $i['w']] : [$i['w'], $i['h']];
    }

    private static function snap(float $v): int
    {
        return (int) (round($v / self::GRID) * self::GRID);
    }
}
