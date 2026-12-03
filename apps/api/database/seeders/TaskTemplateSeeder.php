<?php

namespace Database\Seeders;

use App\Models\TaskTemplate;
use App\Models\TaskTemplateItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaskTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/task_templates.json');
        if (!is_file($path)) {
            $this->command?->warn('task_templates.json missing; skip');
            return;
        }

        $templates = json_decode((string) file_get_contents($path), true);
        if (!is_array($templates)) {
            return;
        }

        DB::transaction(function () use ($templates) {
            foreach ($templates as $tpl) {
                $eventType = (string) ($tpl['event_type'] ?? '');
                $version = (int) ($tpl['version'] ?? 1);
                if ($eventType === '') {
                    continue;
                }

                TaskTemplate::where('event_type', $eventType)->update(['is_active' => false]);

                $template = TaskTemplate::updateOrCreate(
                    ['event_type' => $eventType, 'version' => $version],
                    [
                        'name' => (string) ($tpl['name'] ?? $eventType),
                        'is_active' => true,
                        'meta' => [
                            'team' => $tpl['team'] ?? [],
                        ],
                    ]
                );

                $template->items()->delete();

                foreach (($tpl['items'] ?? []) as $i => $item) {
                    TaskTemplateItem::create([
                        'template_id' => $template->id,
                        'key' => (string) $item['key'],
                        'title' => (string) $item['title'],
                        'category' => (string) ($item['category'] ?? 'plan'),
                        'offset_value' => (int) ($item['offset_value'] ?? 0),
                        'offset_unit' => (string) ($item['offset_unit'] ?? 'day'),
                        'offset_dir' => (string) ($item['offset_dir'] ?? 'before'),
                        'priority' => (string) ($item['priority'] ?? 'medium'),
                        'default_owner_slot' => $item['default_owner_slot'] ?? null,
                        'vendor_category' => $item['vendor_category'] ?? null,
                        'est_cost' => $item['est_cost'] ?? null,
                        'checklist' => $item['checklist'] ?? [],
                        'depends_on_keys' => $item['depends_on_keys'] ?? [],
                        'applies_if' => $item['applies_if'] ?? null,
                        'notes' => $item['notes'] ?? null,
                        'sort' => (int) ($item['sort'] ?? ($i + 1)),
                    ]);
                }
            }
        });
    }
}
