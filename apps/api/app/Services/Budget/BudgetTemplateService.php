<?php

namespace App\Services\Budget;

use App\Models\BudgetTemplate;
use App\Models\BudgetTemplateItem;
use App\Models\EventBudget;
use App\Models\EventBudgetCategory;
use App\Models\EventBudgetExpense;

class BudgetTemplateService
{
    public const COLORS = [
        '#12100e', '#9a3036', '#8a6a2f', '#1f6b5a', '#3f5f8f',
        '#6b3a6b', '#a8501c', '#5c6b2a', '#5e564e',
    ];

    public function activeTemplate(?string $eventType): ?BudgetTemplate
    {
        if (!$eventType) {
            return null;
        }

        $type = $this->normalizeType($eventType);

        return BudgetTemplate::where('event_type', $type)
            ->where('is_active', true)
            ->with('items')
            ->orderByDesc('version')
            ->first();
    }

    public function normalizeType(string $eventType): string
    {
        return match ($eventType) {
            'bar', 'barmitzvah' => 'barmitzvah',
            'corp', 'corporate' => 'corporate',
            'party' => 'birthday',
            'festival' => 'corporate',
            default => $eventType,
        };
    }

    public function listCatalog(): array
    {
        $templates = BudgetTemplate::where('is_active', true)
            ->with('items')
            ->orderBy('id')
            ->get();

        $meta = $templates->first()?->meta ?? [];
        $sources = $meta['sources'] ?? [];
        $regions = $meta['region_factors'] ?? [
            'center' => ['label' => 'מרכז והשרון', 'factor' => 1.0],
            'jlm' => ['label' => 'ירושלים', 'factor' => 0.95],
            'ns' => ['label' => 'צפון ודרום', 'factor' => 0.85],
        ];

        return [
            'sources' => $sources,
            'region_factors' => $regions,
            'templates' => $templates->map(fn (BudgetTemplate $t) => $this->formatTemplate($t))->values()->all(),
        ];
    }

    public function formatTemplate(BudgetTemplate $t): array
    {
        return [
            'id' => $t->id,
            'event_type' => $t->event_type,
            'mock_key' => $t->mock_key,
            'name' => $t->name,
            'version' => $t->version,
            'default_guests' => $t->default_guests,
            'icon' => $t->icon,
            'guest_note' => $t->guest_note,
            'totals' => $t->totals ?? [],
            'items' => $t->items->map(fn (BudgetTemplateItem $i) => [
                'id' => $i->id,
                'key' => $i->key,
                'title' => $i->title,
                'basis' => $i->basis,
                'low' => $i->low,
                'mid' => $i->mid,
                'high' => $i->high,
                'sources' => $i->sources ?? [],
                'category' => $i->category,
                'notes' => $i->notes,
                'sort' => $i->sort,
            ])->values()->all(),
        ];
    }

    /**
     * @param  array{type?:string,tier?:string,region?:string,guests?:int,overrides?:array}  $opts
     */
    public function apply(EventBudget $budget, array $opts): array
    {
        $type = $this->normalizeType((string) ($opts['type'] ?? $budget->event?->event_type ?? 'wedding'));
        $tier = in_array(($opts['tier'] ?? 'mid'), ['low', 'mid', 'high'], true) ? $opts['tier'] : 'mid';
        $region = (string) ($opts['region'] ?? 'center');
        $template = $this->activeTemplate($type);
        if (!$template) {
            return ['added' => 0, 'skipped' => 0];
        }

        $guests = isset($opts['guests']) ? (int) $opts['guests'] : (int) $template->default_guests;
        $overrides = is_array($opts['overrides'] ?? null) ? $opts['overrides'] : [];
        $regions = $template->meta['region_factors'] ?? [];
        $rf = (float) ($regions[$region]['factor'] ?? 1.0);

        $catsByName = $budget->categories()->get()->keyBy('name');
        $existingTitles = $budget->expenses()->pluck('title')->map(fn ($t) => mb_strtolower((string) $t))->all();

        $rows = [];
        $sub = 0;
        foreach ($template->items as $item) {
            $base = (int) $item->{$tier};
            $regional = ($item->basis === 'head' && in_array($item->key, ['venue', 'food'], true))
                ? (int) (round(($base * $rf) / 5) * 5)
                : $base;
            $overrideKey = $type . ':' . $item->key;
            $val = array_key_exists($overrideKey, $overrides)
                ? (int) $overrides[$overrideKey]
                : (array_key_exists($item->key, $overrides) ? (int) $overrides[$item->key] : $regional);

            if ($item->basis === 'pct') {
                $rows[] = ['item' => $item, 'val' => $val, 'tot' => 0];
                continue;
            }

            $tot = $item->basis === 'head' ? $val * $guests : $val;
            $sub += $tot;
            $rows[] = ['item' => $item, 'val' => $val, 'tot' => $tot];
        }

        foreach ($rows as &$row) {
            if ($row['item']->basis === 'pct') {
                $row['tot'] = (int) round(($sub * $row['val']) / 100);
            }
        }
        unset($row);

        $added = 0;
        $skipped = 0;
        $colorIdx = $catsByName->count();
        $sort = (int) $budget->expenses()->max('sort') + 1;

        foreach ($rows as $row) {
            /** @var BudgetTemplateItem $item */
            $item = $row['item'];
            $isReserve = $item->basis === 'pct' || $item->key === 'reserve';
            $title = $item->title;
            if (in_array(mb_strtolower($title), $existingTitles, true)) {
                $skipped++;
                continue;
            }
            if ($isReserve && $budget->expenses()->where('reserve', true)->exists()) {
                $skipped++;
                continue;
            }

            $catName = $item->category;
            if (!$catsByName->has($catName)) {
                $cat = EventBudgetCategory::create([
                    'budget_id' => $budget->id,
                    'name' => $catName,
                    'color' => self::COLORS[$colorIdx % count(self::COLORS)],
                    'sort' => $colorIdx + 1,
                ]);
                $catsByName[$catName] = $cat;
                $colorIdx++;
            }

            $mode = $item->basis === 'head' ? EventBudgetExpense::MODE_PER_HEAD : EventBudgetExpense::MODE_FIXED;
            EventBudgetExpense::create([
                'budget_id' => $budget->id,
                'category_id' => $catsByName[$catName]->id,
                'title' => $title,
                'mode' => $mode,
                'unit_price' => $mode === EventBudgetExpense::MODE_PER_HEAD ? $row['val'] : null,
                'qty' => $mode === EventBudgetExpense::MODE_PER_HEAD ? $guests : null,
                'planned' => $row['tot'],
                'status' => EventBudgetExpense::STATUS_IDEA,
                'note' => $item->notes,
                'reserve' => $isReserve,
                'scale' => $mode === EventBudgetExpense::MODE_PER_HEAD && in_array($item->key, ['venue', 'food'], true),
                'sort' => $sort++,
            ]);
            $existingTitles[] = mb_strtolower($title);
            $added++;
        }

        $budget->template_key = $type;
        $budget->save();

        return ['added' => $added, 'skipped' => $skipped, 'template' => $this->formatTemplate($template->load('items'))];
    }
}
