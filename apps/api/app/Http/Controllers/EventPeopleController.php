<?php

namespace App\Http\Controllers;

use App\Http\Requests\MergeEventPeopleRequest;
use App\Http\Requests\SearchSelfieRequest;
use App\Http\Requests\UpdateEventPersonRequest;
use App\Models\Event;
use App\Services\Enums\MessagesEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Events\EventService;
use App\Services\FaceRecognition\EventPeopleService;
use App\Services\Users\UserService;
use Exception;
use Illuminate\Support\Facades\Auth;

class EventPeopleController extends Controller
{
    public function guestIndex(string $event_path, EventPeopleService $peopleService)
    {
        try {
            $event = $this->findPublicEvent($event_path);
            $people = $peopleService->listPeopleForGuest($event);
            return $this->successResponse(MessagesEnum::FACE_PEOPLE_FETCHED, [
                'people' => $people,
                'face_recognition' => $peopleService->faceRecognitionMeta($event),
            ]);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function guestAssets(string $event_path, int $person_id, EventPeopleService $peopleService)
    {
        try {
            $event = $this->findPublicEvent($event_path);
            $assets = $peopleService->personAssetsForGuest($event, $person_id);
            return $this->successResponse(MessagesEnum::FACE_PEOPLE_FETCHED, $assets);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function searchSelfie(string $event_path, SearchSelfieRequest $request, EventPeopleService $peopleService)
    {
        try {
            $event = $this->findPublicEvent($event_path);
            $file = $request->file('selfie');
            $bytes = file_get_contents($file->getRealPath());
            if ($bytes === false || $bytes === '') {
                throw new Exception(MessagesEnum::FACE_NO_MATCH);
            }
            $result = $peopleService->searchSelfie($event, $bytes);
            return $this->successResponse(MessagesEnum::FACE_SELFIE_MATCHED, $result);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function organizerIndex(int $event_id, EventPeopleService $peopleService)
    {
        try {
            $event = $this->assertOrganizerEvent($event_id);
            $payload = $peopleService->listPeopleForOrganizer($event);
            return $this->successResponse(MessagesEnum::FACE_PEOPLE_FETCHED, $payload);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function organizerAssets(int $event_id, int $person_id, EventPeopleService $peopleService)
    {
        try {
            $event = $this->assertOrganizerEvent($event_id);
            $assets = $peopleService->personAssetsForOrganizer($event, $person_id);
            return $this->successResponse(MessagesEnum::FACE_PEOPLE_FETCHED, $assets);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function organizerAssetMap(int $event_id, EventPeopleService $peopleService)
    {
        try {
            $event = $this->assertOrganizerEvent($event_id);
            return $this->successResponse(MessagesEnum::FACE_PEOPLE_FETCHED, [
                'assets' => (object) $peopleService->assetPeopleMapForOrganizer($event),
            ]);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function organizerAssetFaces(int $event_id, int $asset_id, EventPeopleService $peopleService)
    {
        try {
            $event = $this->assertOrganizerEvent($event_id);
            return $this->successResponse(MessagesEnum::FACE_PEOPLE_FETCHED, [
                'faces' => $peopleService->assetFacesForOrganizer($event, $asset_id),
            ]);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function update(int $event_id, int $person_id, UpdateEventPersonRequest $request, EventPeopleService $peopleService)
    {
        try {
            $event = $this->assertOrganizerEvent($event_id);
            $person = $peopleService->updatePerson($event, $person_id, $request->validated());
            return $this->successResponse(MessagesEnum::FACE_PERSON_UPDATED, [
                'id' => $person->id,
                'name' => $person->displayLabel(),
                'display_name' => $person->display_name,
                'is_hidden' => $person->is_hidden,
                'photo_count' => $person->photo_count,
            ]);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function merge(int $event_id, MergeEventPeopleRequest $request, EventPeopleService $peopleService)
    {
        try {
            $event = $this->assertOrganizerEvent($event_id);
            $data = $request->validated();
            $person = $peopleService->mergePeople(
                $event,
                (int) $data['source_id'],
                (int) $data['target_id']
            );
            return $this->successResponse(MessagesEnum::FACE_PERSONS_MERGED, [
                'id' => $person->id,
                'name' => $person->displayLabel(),
                'photo_count' => $person->photo_count,
            ]);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    public function recluster(int $event_id, EventPeopleService $peopleService)
    {
        try {
            $event = $this->assertOrganizerEvent($event_id);
            $peopleService->requestRecluster($event);
            return $this->successResponse(MessagesEnum::FACE_RECLUSTER_STARTED, [
                'face_recognition' => $peopleService->faceRecognitionMeta($event->fresh()),
            ]);
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }

    private function findPublicEvent(string $event_path): Event
    {
        $event = Event::where('path', $event_path)
            ->whereIn('status', [
                StatusEnum::ACTIVE,
                StatusEnum::READY,
                StatusEnum::PENDING,
                StatusEnum::IN_PROGRESS,
            ])
            ->first();

        if (!$event) {
            throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
        }

        return $event;
    }

    private function assertOrganizerEvent(int $event_id): Event
    {
        $service = new EventService(new UserService());
        return $service->assertEventAccess($event_id, Auth::user()->id);
    }
}
