<?php

namespace Database\Seeders;

use App\Models\BudgetTemplate;
use App\Models\BudgetTemplateItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BudgetTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/budget_templates.json');
        if (!is_file($path)) {
            $this->command?->warn('budget_templates.json missing; skip');

            return;
        }

        $payload = json_decode((string) file_get_contents($path), true);
        if (!is_array($payload)) {
            return;
        }

        $templates = $payload['templates'] ?? [];
        $sources = $payload['sources'] ?? [];
        $regions = $payload['region_factors'] ?? [];

        DB::transaction(function () use ($templates, $sources, $regions) {
            foreach ($templates as $tpl) {
                $eventType = (string) ($tpl['event_type'] ?? '');
                $version = (int) ($tpl['version'] ?? 1);
                if ($eventType === '') {
                    continue;
                }

                BudgetTemplate::where('event_type', $eventType)->update(['is_active' => false]);

                $template = BudgetTemplate::updateOrCreate(
                    ['event_type' => $eventType, 'version' => $version],
                    [
                        'mock_key' => $tpl['mock_key'] ?? null,
                        'name' => (string) ($tpl['name'] ?? $eventType),
                        'is_active' => true,
                        'default_guests' => (int) ($tpl['default_guests'] ?? 100),
                        'icon' => $tpl['icon'] ?? null,
                        'guest_note' => $tpl['guest_note'] ?? null,
                        'totals' => $tpl['totals'] ?? [],
                        'meta' => [
                            'sources' => $sources,
                            'region_factors' => $regions,
                        ],
                    ]
                );

                $template->items()->delete();

                foreach (($tpl['items'] ?? []) as $i => $item) {
                    BudgetTemplateItem::create([
                        'template_id' => $template->id,
                        'key' => (string) $item['key'],
                        'title' => (string) $item['title'],
                        'basis' => (string) ($item['basis'] ?? 'fixed'),
                        'low' => (int) ($item['low'] ?? 0),
                        'mid' => (int) ($item['mid'] ?? 0),
                        'high' => (int) ($item['high'] ?? 0),
                        'sources' => $item['sources'] ?? [],
                        'category' => (string) ($item['category'] ?? 'כללי'),
                        'notes' => $item['notes'] ?? null,
                        'sort' => (int) ($item['sort'] ?? ($i + 1)),
                    ]);
                }
            }
        });
    }
}
