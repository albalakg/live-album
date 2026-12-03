<?php

namespace App\Services\FaceRecognition;

use App\Jobs\ClusterEventFacesJob;
use App\Jobs\DeleteEventFaceCollectionJob;
use App\Jobs\IndexEventAssetFacesJob;
use App\Models\Event;
use App\Models\EventAsset;
use App\Models\EventFace;
use App\Models\EventFaceCollection;
use App\Models\EventPerson;
use App\Models\EventPersonAsset;
use App\Services\Enums\EventAssetTypeEnum;
use App\Services\Enums\MessagesEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Enums\SubscriptionEnum;
use App\Services\Helpers\LogService;
use Exception;
use App\Services\Helpers\FileService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class EventPeopleService
{
    public function __construct(
        private ?FaceRecognitionService $rekognition = null,
    ) {
        $this->rekognition ??= new FaceRecognitionService();
    }

    public function eventHasFaceRecognition(Event $event): bool
    {
        if (!config('face_recognition.enabled')) {
            return false;
        }

        $event->loadMissing('order');
        $subscriptionId = (int) ($event->order?->subscription_id ?? 0);

        return $subscriptionId === SubscriptionEnum::PREMIUM_ID;
    }

    public function faceRecognitionMeta(Event $event): array
    {
        if (!$this->eventHasFaceRecognition($event)) {
            return [
                'enabled' => false,
                'status' => 'disabled',
            ];
        }

        $collection = EventFaceCollection::where('event_id', $event->id)->first();

        return [
            'enabled' => true,
            'status' => $collection?->status ?? EventFaceCollection::STATUS_INDEXING,
        ];
    }

    public function maybeDispatchIndexForAsset(EventAsset $asset): void
    {
        if ($asset->asset_type !== EventAssetTypeEnum::IMAGE_ID) {
            return;
        }

        if ($asset->status !== StatusEnum::ACTIVE) {
            return;
        }

        $asset->loadMissing('event.order');
        if (!$asset->event || !$this->eventHasFaceRecognition($asset->event)) {
            return;
        }

        IndexEventAssetFacesJob::dispatch($asset->id);
    }

    public function ensureCollection(Event $event): EventFaceCollection
    {
        $existing = EventFaceCollection::where('event_id', $event->id)->first();
        if ($existing) {
            return $existing;
        }

        $collectionId = 'snapshare-event-' . $event->id . '-' . Str::lower(Str::random(6));

        try {
            $this->rekognition->createCollection($collectionId);
        } catch (Throwable $e) {
            // Collection may already exist remotely; continue with DB row.
            LogService::init()->info('createCollection note', [
                'event_id' => $event->id,
                'error' => $e->getMessage(),
            ]);
        }

        return EventFaceCollection::create([
            'event_id' => $event->id,
            'rekognition_collection_id' => $collectionId,
            'status' => EventFaceCollection::STATUS_INDEXING,
        ]);
    }

    public function indexAsset(EventAsset $asset): void
    {
        $asset->loadMissing('event.order');
        $event = $asset->event;
        if (!$event || !$this->eventHasFaceRecognition($event)) {
            return;
        }

        if ($asset->asset_type !== EventAssetTypeEnum::IMAGE_ID || $asset->status !== StatusEnum::ACTIVE) {
            return;
        }

        if (EventFace::where('event_asset_id', $asset->id)->exists()) {
            return;
        }

        $collection = $this->ensureCollection($event);
        $externalImageId = 'asset_' . $asset->id;

        $result = $this->rekognition->indexFaces(
            $collection->rekognition_collection_id,
            $asset->path,
            $externalImageId
        );

        $imageSize = $result['faceRecords'] !== [] ? $this->imagePixelSize($asset->path) : null;

        foreach ($result['faceRecords'] as $record) {
            $detail = $record['detail'] ?? [];
            if (!isset($detail['BoundingBox']) && $record['boundingBox']) {
                $detail['BoundingBox'] = $record['boundingBox'];
            }
            if (!isset($detail['Confidence']) && $record['confidence'] !== null) {
                $detail['Confidence'] = $record['confidence'];
            }
            $quality = FaceQualityScorer::score($detail, $imageSize);

            EventFace::create([
                'event_id' => $event->id,
                'event_asset_id' => $asset->id,
                'rekognition_face_id' => $record['faceId'],
                'confidence' => $record['confidence'],
                'bounding_box' => $record['boundingBox'],
                'quality_score' => $quality['score'],
                'quality' => $quality['metrics'],
                'clustered' => false,
            ]);
        }

        $collection->indexed_assets = (int) $collection->indexed_assets + 1;
        $collection->face_count = EventFace::where('event_id', $event->id)->count();
        $collection->status = EventFaceCollection::STATUS_INDEXING;
        $collection->last_error = null;
        $collection->save();

        ClusterEventFacesJob::dispatch($event->id);
    }

    public function clusterEvent(int $eventId): void
    {
        $collection = EventFaceCollection::where('event_id', $eventId)->first();
        if (!$collection) {
            return;
        }

        $threshold = (float) config('face_recognition.similarity_threshold', 90);
        $unclustered = EventFace::where('event_id', $eventId)
            ->where('clustered', false)
            ->orderBy('id')
            ->limit(50)
            ->get();

        foreach ($unclustered as $face) {
            try {
                $this->clusterOneFace($collection, $face, $threshold);
            } catch (Throwable $e) {
                LogService::init()->error($e, [
                    'event_id' => $eventId,
                    'face_id' => $face->id,
                ]);
                $collection->status = EventFaceCollection::STATUS_FAILED;
                $collection->last_error = $e->getMessage();
                $collection->save();
                throw $e;
            }
        }

        $remaining = EventFace::where('event_id', $eventId)->where('clustered', false)->count();
        if ($remaining > 0) {
            ClusterEventFacesJob::dispatch($eventId);
            return;
        }

        $collection->status = EventFaceCollection::STATUS_READY;
        $collection->face_count = EventFace::where('event_id', $eventId)->count();
        $collection->last_error = null;
        $collection->save();
    }

    private function clusterOneFace(EventFaceCollection $collection, EventFace $face, float $threshold): void
    {
        if ($face->clustered) {
            return;
        }

        $matches = $this->rekognition->searchFaces(
            $collection->rekognition_collection_id,
            $face->rekognition_face_id,
            $threshold,
            20
        );

        // Two faces in the same photo are never the same person.
        $peopleInSamePhoto = EventFace::where('event_asset_id', $face->event_asset_id)
            ->where('id', '!=', $face->id)
            ->whereNotNull('event_person_id')
            ->pluck('event_person_id')
            ->all();

        $matchedFaceIds = array_column($matches, 'faceId');
        $personByFaceId = $matchedFaceIds === [] ? [] : EventFace::where('event_id', $face->event_id)
            ->whereIn('rekognition_face_id', $matchedFaceIds)
            ->whereNotNull('event_person_id')
            ->pluck('event_person_id', 'rekognition_face_id')
            ->all();

        // Matches come back sorted by similarity (best first).
        foreach ($matches as $match) {
            $personId = $personByFaceId[$match['faceId']] ?? null;
            if (!$personId || in_array($personId, $peopleInSamePhoto, true)) {
                continue;
            }
            $person = EventPerson::find($personId);
            if ($person) {
                $this->attachFaceToPerson($collection, $person, $face);
                return;
            }
        }

        $userId = 'person_' . $face->event_id . '_' . $face->id;
        $this->rekognition->createUser($collection->rekognition_collection_id, $userId);
        $this->rekognition->associateFaces(
            $collection->rekognition_collection_id,
            $userId,
            [$face->rekognition_face_id]
        );

        $person = EventPerson::create([
            'event_id' => $face->event_id,
            'rekognition_user_id' => $userId,
            'display_name' => null,
            'is_hidden' => false,
            'cover_face_id' => $face->id,
            'photo_count' => 0,
        ]);

        $face->event_person_id = $person->id;
        $face->clustered = true;
        $face->save();

        EventPersonAsset::firstOrCreate([
            'event_person_id' => $person->id,
            'event_asset_id' => $face->event_asset_id,
        ]);

        $this->refreshPersonPhotoCount($person);
        $this->refreshPersonCover($person);
    }

    private function attachFaceToPerson(EventFaceCollection $collection, EventPerson $person, EventFace $face): void
    {
        if ($person->rekognition_user_id) {
            try {
                $this->rekognition->associateFaces(
                    $collection->rekognition_collection_id,
                    $person->rekognition_user_id,
                    [$face->rekognition_face_id]
                );
            } catch (Throwable $e) {
                LogService::init()->info('associateFaces note', [
                    'person_id' => $person->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $face->event_person_id = $person->id;
        $face->clustered = true;
        $face->save();

        EventPersonAsset::firstOrCreate([
            'event_person_id' => $person->id,
            'event_asset_id' => $face->event_asset_id,
        ]);

        $this->refreshPersonPhotoCount($person);
        $this->refreshPersonCover($person);
    }

    /**
     * Profile picture = the person's clearest face (highest clarity score, then detector confidence).
     */
    public function refreshPersonCover(EventPerson $person): void
    {
        $best = EventFace::where('event_person_id', $person->id)
            ->orderByRaw('quality_score IS NULL')
            ->orderByDesc('quality_score')
            ->orderByDesc('confidence')
            ->orderBy('id')
            ->first();

        $person->cover_face_id = $best?->id;
        $person->best_quality_score = $best?->quality_score;
        $person->save();
    }

    /**
     * Read-only back-fill of clarity scores via DetectFaces (no IndexFaces / DeleteFaces), matched to stored faces by box overlap.
     *
     * @return array{scored:int, unmatched:int, people:int, rows:list<array>}
     */
    public function backfillFaceQuality(int $eventId, bool $force = false): array
    {
        $query = EventFace::with('asset')->where('event_id', $eventId);
        if (!$force) {
            $query->whereNull('quality_score');
        }
        $faces = $query->orderBy('id')->get();

        $scored = 0;
        $unmatched = 0;
        $rows = [];

        foreach ($faces->groupBy('event_asset_id') as $assetFaces) {
            $asset = $assetFaces->first()->asset;
            if (!$asset) {
                continue;
            }

            $details = $this->rekognition->detectFaces($asset->path);
            $imageSize = $this->imagePixelSize($asset->path);

            foreach ($assetFaces as $face) {
                $box = (array) ($face->bounding_box ?? []);
                $bestDetail = null;
                $bestIou = 0.0;
                foreach ($details as $detail) {
                    $iou = $this->boxIou($box, (array) ($detail['BoundingBox'] ?? []));
                    if ($iou > $bestIou) {
                        $bestIou = $iou;
                        $bestDetail = $detail;
                    }
                }

                if (!$bestDetail || $bestIou < 0.5) {
                    $unmatched++;
                    $rows[] = ['person_id' => $face->event_person_id, 'face_id' => $face->id, 'asset_id' => $face->event_asset_id, 'score' => null];
                    continue;
                }

                $quality = FaceQualityScorer::score($bestDetail, $imageSize);
                $face->quality_score = $quality['score'];
                $face->quality = $quality['metrics'];
                $face->save();
                $scored++;
                $rows[] = ['person_id' => $face->event_person_id, 'face_id' => $face->id, 'asset_id' => $face->event_asset_id, 'score' => $quality['score']];
            }
        }

        $people = EventPerson::where('event_id', $eventId)->get();
        foreach ($people as $person) {
            $this->refreshPersonCover($person);
        }

        return ['scored' => $scored, 'unmatched' => $unmatched, 'people' => $people->count(), 'rows' => $rows];
    }

    private function boxIou(array $a, array $b): float
    {
        if (!isset($a['Left'], $a['Top'], $a['Width'], $a['Height'], $b['Left'], $b['Top'], $b['Width'], $b['Height'])) {
            return 0.0;
        }

        $x1 = max((float) $a['Left'], (float) $b['Left']);
        $y1 = max((float) $a['Top'], (float) $b['Top']);
        $x2 = min((float) $a['Left'] + (float) $a['Width'], (float) $b['Left'] + (float) $b['Width']);
        $y2 = min((float) $a['Top'] + (float) $a['Height'], (float) $b['Top'] + (float) $b['Height']);
        $inter = max(0.0, $x2 - $x1) * max(0.0, $y2 - $y1);
        $union = (float) $a['Width'] * (float) $a['Height'] + (float) $b['Width'] * (float) $b['Height'] - $inter;

        return $union > 0 ? $inter / $union : 0.0;
    }

    /**
     * Oriented [width, height] in px (EXIF orientation 5–8 swaps axes, matching Rekognition's corrected boxes).
     *
     * @return array{0:int,1:int}|null
     */
    private function imagePixelSize(string $path): ?array
    {
        try {
            $disk = FileService::getDefaultDisk();
            $driver = config("filesystems.disks.{$disk}.driver");

            if ($driver === 'local') {
                $full = Storage::disk($disk)->path($path);
                $info = @getimagesize($full);
                $exif = function_exists('exif_read_data') ? @exif_read_data($full) : false;
            } else {
                $bytes = FileService::get($path);
                if ($bytes === '') {
                    return null;
                }
                $info = @getimagesizefromstring($bytes);
                $exif = function_exists('exif_read_data')
                    ? @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes))
                    : false;
            }

            if (!$info || empty($info[0]) || empty($info[1])) {
                return null;
            }

            [$w, $h] = [(int) $info[0], (int) $info[1]];
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            if (in_array($orientation, [5, 6, 7, 8], true)) {
                [$w, $h] = [$h, $w];
            }

            return [$w, $h];
        } catch (Throwable $e) {
            return null;
        }
    }

    public function refreshPersonPhotoCount(EventPerson $person): void
    {
        $person->photo_count = EventPersonAsset::where('event_person_id', $person->id)->count();
        $person->save();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPeopleForGuest(Event $event): array
    {
        $meta = $this->faceRecognitionMeta($event);
        if (!$meta['enabled'] || $meta['status'] !== EventFaceCollection::STATUS_READY) {
            return [];
        }

        $minScore = (int) config('face_recognition.min_quality_for_guest', 5);

        return EventPerson::where('event_id', $event->id)
            ->where('is_hidden', false)
            ->where('photo_count', '>=', (int) config('face_recognition.min_faces_for_visible_person', 1))
            // Blurry background faces (best clarity below the bar) stay organizer-only.
            ->where(fn ($q) => $q->whereNull('best_quality_score')->orWhere('best_quality_score', '>=', $minScore))
            ->orderByDesc('photo_count')
            ->orderByDesc('best_quality_score')
            ->get()
            ->map(fn (EventPerson $p) => $this->serializePerson($p, false))
            ->values()
            ->all();
    }

    /**
     * @return array{people: list<array>, face_recognition: array}
     */
    public function listPeopleForOrganizer(Event $event): array
    {
        $meta = $this->faceRecognitionMeta($event);
        $people = [];

        if ($meta['enabled']) {
            $people = EventPerson::where('event_id', $event->id)
                ->orderByDesc('photo_count')
                ->orderByDesc('best_quality_score')
                ->get()
                ->map(fn (EventPerson $p) => $this->serializePerson($p, true))
                ->values()
                ->all();
        }

        return [
            'people' => $people,
            'face_recognition' => $meta,
        ];
    }

    /**
     * Which people appear in which asset, for the organizer's people filter in "all files".
     * Empty when face recognition is off for the event (non-Premium).
     *
     * @return array<string, list<int>> asset id => person ids
     */
    public function assetPeopleMapForOrganizer(Event $event): array
    {
        if (!$this->eventHasFaceRecognition($event)) {
            return [];
        }

        $rows = EventPersonAsset::query()
            ->join('event_people', 'event_people.id', '=', 'event_person_assets.event_person_id')
            ->where('event_people.event_id', $event->id)
            ->orderBy('event_person_assets.event_asset_id')
            ->orderBy('event_person_assets.event_person_id')
            ->get(['event_person_assets.event_asset_id', 'event_person_assets.event_person_id']);

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->event_asset_id][] = (int) $row->event_person_id;
        }

        return $map;
    }

    /**
     * Faces found in one asset (person id + normalized box), for names in the organizer lightbox.
     *
     * @return list<array{person_id: int, box: array|null}>
     */
    public function assetFacesForOrganizer(Event $event, int $assetId): array
    {
        if (!$this->eventHasFaceRecognition($event)) {
            return [];
        }

        return EventFace::where('event_id', $event->id)
            ->where('event_asset_id', $assetId)
            ->whereNotNull('event_person_id')
            ->orderBy('id')
            ->get(['event_person_id', 'bounding_box'])
            ->unique('event_person_id')
            ->map(fn (EventFace $face) => [
                'person_id' => (int) $face->event_person_id,
                'box' => $this->normalizedBox($face->bounding_box),
            ])
            ->values()
            ->all();
    }

    public function personAssetsForGuest(Event $event, int $personId)
    {
        $person = EventPerson::where('event_id', $event->id)
            ->where('id', $personId)
            ->where('is_hidden', false)
            ->first();

        if (!$person) {
            throw new Exception(MessagesEnum::FACE_PERSON_NOT_FOUND);
        }

        return $person->assets()
            ->visibleInGallery()
            ->get(['event_assets.id', 'event_assets.event_id', 'event_assets.asset_type', 'event_assets.path']);
    }

    public function personAssetsForOrganizer(Event $event, int $personId)
    {
        $person = EventPerson::where('event_id', $event->id)->where('id', $personId)->first();
        if (!$person) {
            throw new Exception(MessagesEnum::FACE_PERSON_NOT_FOUND);
        }

        return $person->assets()
            ->get(['event_assets.id', 'event_assets.event_id', 'event_assets.asset_type', 'event_assets.path', 'event_assets.status', 'event_assets.is_displayed']);
    }

    /**
     * @return array{person: array, assets: mixed, similarity: float}
     */
    public function searchSelfie(Event $event, string $bytes): array
    {
        $meta = $this->faceRecognitionMeta($event);
        if (!$meta['enabled']) {
            throw new Exception(MessagesEnum::FACE_RECOGNITION_NOT_AVAILABLE);
        }
        if ($meta['status'] !== EventFaceCollection::STATUS_READY) {
            throw new Exception(MessagesEnum::FACE_RECOGNITION_NOT_READY);
        }

        $collection = EventFaceCollection::where('event_id', $event->id)->first();
        if (!$collection) {
            throw new Exception(MessagesEnum::FACE_RECOGNITION_NOT_READY);
        }

        $match = $this->rekognition->searchUsersByImage(
            $collection->rekognition_collection_id,
            $bytes
        );

        if (!$match['userId']) {
            throw new Exception(MessagesEnum::FACE_NO_MATCH);
        }

        $person = EventPerson::where('event_id', $event->id)
            ->where('rekognition_user_id', $match['userId'])
            ->where('is_hidden', false)
            ->first();

        if (!$person) {
            throw new Exception(MessagesEnum::FACE_NO_MATCH);
        }

        $assets = $person->assets()
            ->visibleInGallery()
            ->get(['event_assets.id', 'event_assets.event_id', 'event_assets.asset_type', 'event_assets.path']);

        return [
            'person' => $this->serializePerson($person, false),
            'assets' => $assets,
            'similarity' => $match['similarity'],
        ];
    }

    public function updatePerson(Event $event, int $personId, array $data): EventPerson
    {
        $person = EventPerson::where('event_id', $event->id)->where('id', $personId)->first();
        if (!$person) {
            throw new Exception(MessagesEnum::FACE_PERSON_NOT_FOUND);
        }

        if (array_key_exists('display_name', $data)) {
            $name = $data['display_name'];
            $person->display_name = is_string($name) ? trim($name) : null;
            if ($person->display_name === '') {
                $person->display_name = null;
            }
        }

        if (array_key_exists('is_hidden', $data)) {
            $person->is_hidden = (bool) $data['is_hidden'];
        }

        $person->save();

        return $person;
    }

    public function mergePeople(Event $event, int $sourceId, int $targetId): EventPerson
    {
        if ($sourceId === $targetId) {
            throw new Exception(MessagesEnum::FACE_MERGE_INVALID);
        }

        $source = EventPerson::where('event_id', $event->id)->where('id', $sourceId)->first();
        $target = EventPerson::where('event_id', $event->id)->where('id', $targetId)->first();
        if (!$source || !$target) {
            throw new Exception(MessagesEnum::FACE_PERSON_NOT_FOUND);
        }

        $collection = EventFaceCollection::where('event_id', $event->id)->first();

        return DB::transaction(function () use ($source, $target, $collection) {
            $faceIds = EventFace::where('event_person_id', $source->id)
                ->pluck('rekognition_face_id')
                ->all();

            if ($collection && $target->rekognition_user_id && $faceIds !== []) {
                try {
                    $this->rekognition->associateFaces(
                        $collection->rekognition_collection_id,
                        $target->rekognition_user_id,
                        $faceIds
                    );
                } catch (Throwable $e) {
                    LogService::init()->info('merge associateFaces note', ['error' => $e->getMessage()]);
                }
            }

            EventFace::where('event_person_id', $source->id)->update([
                'event_person_id' => $target->id,
            ]);

            $assetIds = EventPersonAsset::where('event_person_id', $source->id)->pluck('event_asset_id');
            foreach ($assetIds as $assetId) {
                EventPersonAsset::firstOrCreate([
                    'event_person_id' => $target->id,
                    'event_asset_id' => $assetId,
                ]);
            }
            EventPersonAsset::where('event_person_id', $source->id)->delete();

            if ($collection && $source->rekognition_user_id) {
                $this->rekognition->deleteUser(
                    $collection->rekognition_collection_id,
                    $source->rekognition_user_id
                );
            }

            $source->delete();
            $this->refreshPersonPhotoCount($target);
            $this->refreshPersonCover($target);

            return $target->fresh();
        });
    }

    public function requestRecluster(Event $event): void
    {
        if (!$this->eventHasFaceRecognition($event)) {
            throw new Exception(MessagesEnum::FACE_RECOGNITION_NOT_AVAILABLE);
        }

        $collection = $this->ensureCollection($event);
        $collection->status = EventFaceCollection::STATUS_INDEXING;
        $collection->last_error = null;
        $collection->save();

        EventFace::where('event_id', $event->id)->update(['clustered' => false]);
        ClusterEventFacesJob::dispatch($event->id);
    }

    public function deleteEventFaceData(int $eventId): void
    {
        DeleteEventFaceCollectionJob::dispatch($eventId);
    }

    public function purgeEventFaceData(int $eventId): void
    {
        $collection = EventFaceCollection::where('event_id', $eventId)->first();
        if ($collection) {
            $this->rekognition->deleteCollection($collection->rekognition_collection_id);
        }

        EventPersonAsset::whereIn(
            'event_person_id',
            EventPerson::where('event_id', $eventId)->pluck('id')
        )->delete();

        EventFace::where('event_id', $eventId)->delete();
        EventPerson::where('event_id', $eventId)->delete();
        EventFaceCollection::where('event_id', $eventId)->delete();
    }

    private function serializePerson(EventPerson $person, bool $includeHiddenFlag): array
    {
        $avatar = null;
        $avatarBox = null;
        if ($person->cover_face_id) {
            $cover = EventFace::with('asset')->find($person->cover_face_id);
            $avatar = $cover?->asset?->fullPath;
            $avatarBox = $avatar ? $this->normalizedBox($cover?->bounding_box) : null;
        }
        if (!$avatar) {
            $firstAsset = $person->assets()->first();
            $avatar = $firstAsset?->fullPath;
        }

        $score = $person->best_quality_score !== null ? (int) $person->best_quality_score : null;

        $data = [
            'id' => $person->id,
            'name' => $person->displayLabel(),
            'display_name' => $person->display_name,
            'photo_count' => (int) $person->photo_count,
            // Full photo URL + the face box inside it (0–1, EXIF-corrected). Clients crop the head from it.
            'avatar' => $avatar,
            'avatar_box' => $avatarBox,
            // Clarity of the person's best face, 1–10 (null = not scored yet).
            'quality_score' => $score,
            'is_clear' => $score === null || $score >= (int) config('face_recognition.min_quality_for_guest', 5),
        ];

        if ($includeHiddenFlag) {
            $data['is_hidden'] = (bool) $person->is_hidden;
        }

        return $data;
    }

    /**
     * @return array{left: float, top: float, width: float, height: float}|null
     */
    private function normalizedBox(mixed $box): ?array
    {
        if (!is_array($box) || !isset($box['Left'], $box['Top'], $box['Width'], $box['Height'])) {
            return null;
        }

        $left = max(0.0, (float) $box['Left']);
        $top = max(0.0, (float) $box['Top']);
        $right = min(1.0, (float) $box['Left'] + (float) $box['Width']);
        $bottom = min(1.0, (float) $box['Top'] + (float) $box['Height']);
        if ($right <= $left || $bottom <= $top) {
            return null;
        }

        return [
            'left' => round($left, 5),
            'top' => round($top, 5),
            'width' => round($right - $left, 5),
            'height' => round($bottom - $top, 5),
        ];
    }
}
