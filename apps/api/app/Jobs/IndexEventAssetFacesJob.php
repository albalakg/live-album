<?php

namespace App\Jobs;

use App\Models\EventAsset;
use App\Services\FaceRecognition\EventPeopleService;
use App\Services\Helpers\LogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class IndexEventAssetFacesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 180;

    public function __construct(
        protected int $eventAssetId,
    ) {}

    public function handle(EventPeopleService $peopleService): void
    {
        $asset = EventAsset::find($this->eventAssetId);
        if (!$asset) {
            return;
        }

        LogService::init()->info('Face index job started', [
            'event_asset_id' => $this->eventAssetId,
        ]);

        $peopleService->indexAsset($asset);
    }

    public function failed(Throwable $exception): void
    {
        LogService::init()->error($exception, [
            'event_asset_id' => $this->eventAssetId,
            'message' => 'Face index job failed',
        ]);
    }
}
