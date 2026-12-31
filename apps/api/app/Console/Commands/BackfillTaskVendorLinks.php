<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\Tasks\VendorTaskSyncService;
use Illuminate\Console\Command;

class BackfillTaskVendorLinks extends Command
{
    protected $signature = 'tasks:backfill-vendor-links {--event= : Optional single event ID}';

    protected $description = 'Links existing event tasks with exact vendor_name matches and budget payment tasks to event_vendors without modifying non-matching tasks.';

    public function handle(VendorTaskSyncService $sync): int
    {
        $eventOpt = $this->option('event');
        $eventIds = $eventOpt
            ? [(int) $eventOpt]
            : Event::query()->pluck('id')->all();

        $payTotal = 0;
        $freeTotal = 0;
        foreach ($eventIds as $eventId) {
            $res = $sync->backfillEvent((int) $eventId);
            $payTotal += $res['payment_tasks_linked'];
            $freeTotal += $res['free_tasks_linked'];
        }

        $this->info("Backfill complete across " . count($eventIds) . " events: {$payTotal} payment tasks linked, {$freeTotal} free-text tasks linked.");

        return self::SUCCESS;
    }
}
