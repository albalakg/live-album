<?php

namespace App\Jobs;

use App\Services\FaceRecognition\EventPeopleService;
use App\Services\Helpers\LogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DeleteEventFaceCollectionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        protected int $eventId,
    ) {}

    public function handle(EventPeopleService $peopleService): void
    {
        LogService::init()->info('Face collection delete started', [
            'event_id' => $this->eventId,
        ]);

        $peopleService->purgeEventFaceData($this->eventId);
    }

    public function failed(Throwable $exception): void
    {
        LogService::init()->error($exception, [
            'event_id' => $this->eventId,
            'message' => 'Face collection delete failed',
        ]);
    }
}
