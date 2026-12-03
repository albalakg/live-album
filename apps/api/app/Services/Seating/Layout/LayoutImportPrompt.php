<?php

namespace App\Services\Seating\Layout;

use App\Services\Seating\SeatingService;

/** Vision prompt + schema for "hall photo / sketch -> tables" (AI layer feature seating_layout_from_image). */
class LayoutImportPrompt
{
    public const VERSION = 'layout-v2';

    public static function system(): string
    {
        return implode("\n", [
            'You read floor plans of event halls (weddings, bar/bat mitzvahs, parties) and return the furniture layout as JSON.',
            'The image can be a CAD/printed plan, a hand sketch, a photo of a plan on paper or a screen, or a photo of the hall itself.',
            'Return every guest table you can see. For each: shape (round or rect), seats (count the chairs, or use a number written',
            'on/near the table such as "x12"; 0 when you cannot tell), label (the table number or name written on it, else ""; a seat',
            'count like "x12" or "- 20" is seats, not a label),',
            'and its box in IMAGE coordinates normalised 0-1000: x,y = the centre (0,0 = top-left, 1000,1000 = bottom-right),',
            'w,h = the width and height of the table itself (without chairs) as a fraction of the image width/height x1000.',
            'rot = rotation in degrees for long rectangular tables (0 = horizontal, 90 = vertical).',
            'Fixtures (labels may be Hebrew): dance floor / רחבה / רחבת ריקודים -> dance; stage / bima / במה -> stage; bar / בר -> bar;',
            'DJ / speakers / די ג\'יי / רמקולים -> dj; entrance / doors / exit / כניסה / יציאה -> door; buffet / food stations / מזנון / בופה',
            '-> buffet; chuppah / canopy / חופה -> chuppah. Other labelled areas (kitchen, toilets, reception) -> label with their name.',
            'Each real area once (a word written next to a door is the door\'s label, not a second fixture). Give fixtures the same',
            'normalised box. A head/honour table with chairs is a TABLE (rect), not a fixture.',
            'Ignore people, decorations, text blocks and dimensions lines. Do not invent tables that are not drawn.',
            'If the image is not a floor plan or hall at all, set is_floor_plan=false and return empty lists.',
            'default_seats = the typical seats per table in this hall (use the counted chairs; else 10 for round, 8 for rect).',
            'summary = one short Hebrew sentence about what you found. confidence = how sure you are about positions and counts.',
        ]);
    }

    public static function user(int $width, int $height, string $hint): string
    {
        $text = "Image size: {$width}x{$height} px. Return the layout JSON.";
        if (trim($hint) !== '') {
            $text .= "\nNotes from the host: " . mb_substr(trim($hint), 0, 300);
        }

        return $text;
    }

    public static function schema(): array
    {
        $coord = ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000];
        $kinds = array_values(SeatingService::FIXTURE_KINDS);

        return [
            'type' => 'object',
            'properties' => [
                'is_floor_plan' => ['type' => 'boolean'],
                'confidence'    => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                'summary'       => ['type' => 'string'],
                'default_seats' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 30],
                'tables' => ['type' => 'array', 'maxItems' => 200, 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'shape' => ['type' => 'string', 'enum' => ['round', 'rect']],
                        'seats' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 60],
                        'label' => ['type' => 'string'],
                        'x' => $coord, 'y' => $coord, 'w' => $coord, 'h' => $coord,
                        'rot' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 359],
                    ],
                    'required' => ['shape', 'seats', 'label', 'x', 'y', 'w', 'h', 'rot'],
                    'additionalProperties' => false,
                ]],
                'fixtures' => ['type' => 'array', 'maxItems' => 40, 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'kind'  => ['type' => 'string', 'enum' => $kinds],
                        'label' => ['type' => 'string'],
                        'x' => $coord, 'y' => $coord, 'w' => $coord, 'h' => $coord,
                    ],
                    'required' => ['kind', 'label', 'x', 'y', 'w', 'h'],
                    'additionalProperties' => false,
                ]],
            ],
            'required' => ['is_floor_plan', 'confidence', 'summary', 'default_seats', 'tables', 'fixtures'],
            'additionalProperties' => false,
        ];
    }
}
