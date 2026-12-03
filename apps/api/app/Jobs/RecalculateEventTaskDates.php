<?php

namespace App\Jobs;

use App\Models\Event;
use App\Services\Tasks\TaskTemplateService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecalculateEventTaskDates implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(protected int $eventId)
    {
    }

    public function handle(TaskTemplateService $templates): int
    {
        $event = Event::find($this->eventId);
        if (!$event) {
            return 0;
        }

        return $templates->recalculateDueDates($event);
    }
}
