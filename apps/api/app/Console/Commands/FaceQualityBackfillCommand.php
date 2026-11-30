<?php

namespace App\Console\Commands;

use App\Services\FaceRecognition\EventPeopleService;
use Illuminate\Console\Command;

class FaceQualityBackfillCommand extends Command
{
    protected $signature = 'faces:quality {event_id : Event id} {--force : Re-score faces that already have a score}';

    protected $description = 'Score face clarity (1-10) for an event via Rekognition DetectFaces (read-only) and pick each person\'s best face as cover';

    public function handle(EventPeopleService $peopleService): int
    {
        $eventId = (int) $this->argument('event_id');
        $result = $peopleService->backfillFaceQuality($eventId, (bool) $this->option('force'));

        $this->info("Scored {$result['scored']} faces, unmatched {$result['unmatched']}, people refreshed {$result['people']}.");
        foreach ($result['rows'] as $row) {
            $this->line(sprintf(
                '  person %s · face %d · asset %d · score %s',
                $row['person_id'] ?? '-',
                $row['face_id'],
                $row['asset_id'],
                $row['score'] ?? 'n/a'
            ));
        }

        return self::SUCCESS;
    }
}
