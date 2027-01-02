<?php

namespace App\Services\Events;

use App\Models\EventConfig;
use App\Services\ActionGates\EventActionsGate;
use DateTime;
use Exception;
use ZipArchive;
use App\Models\Event;
use App\Models\Order;
use App\Models\EventAsset;
use App\Services\Enums\LogsEnum;
use App\Models\EventAssetDownload;
use App\Services\Enums\StatusEnum;
use App\Services\Users\UserService;
use App\Services\Enums\MessagesEnum;
use App\Services\Helpers\LogService;
use App\Services\Helpers\EventAuditLogger;
use App\Services\Helpers\FileService;
use App\Services\Helpers\MailService;
use App\Services\Orders\StoreService;
use App\Services\Helpers\TokenService;
use App\Http\Requests\UploadFileRequest;
use App\Models\User;
use App\Services\Enums\EventAssetTypeEnum;
use App\Services\Enums\EventGalleryTypeEnum;
use App\Services\Enums\SubscriptionEnum;
use App\Services\Trivia\TriviaService;
use App\Jobs\ModerateEventAssetJob;
use App\Jobs\RecalculateEventTaskDates;
use App\Services\FaceRecognition\EventPeopleService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Event Life Cycle:
 * Pending -> Ready -> In Progress -> Active -> Inactive
 * 
 * 1. Creates automatically with pending status while creating an order
 * 2. User moves the status for ready before the start date
 * 3. When the event starts the status turns to active via a job
 * 4. After 30 days the event becomes disabled and all assets are removed
 */
class EventService
{
    public function __construct(
        private ?UserService $user_service = null,
        private ?StoreService $order_service = null,
        private ?MailService $mail_service = null,
    ) {
        // Controllers usually resolve EventService via the container; some
        // callers (e.g. TriviaService) still `new EventService()` without DI.
        $this->user_service ??= new UserService();
        $this->order_service ??= new StoreService();
        $this->mail_service ??= new MailService();
    }

    /**
     * @return Collection
     */
    public function get(): Collection
    {
        return Event::with('user')->get();
    }

    /**
     * @param string $event_path
     * @return ?Event
     */
    public function getBaseInfo(string $event_path): ?Event
    {
        $event = Event::where('path', $event_path)
            ->select('id', 'image', 'name', 'starts_at', 'user_id', 'status', 'order_id')
            ->whereIn('status', [StatusEnum::ACTIVE, StatusEnum::READY, StatusEnum::PENDING, StatusEnum::IN_PROGRESS])
            ->with('config:' . $this->eventConfigSelectColumns())
            ->first();

        if ($event) {
            $event->loadMissing('order');
            $event->setAttribute(
                'face_recognition',
                (new EventPeopleService())->faceRecognitionMeta($event)
            );
        }

        return $event;
    }

    /**
     * @param string $event_path
     * @return ?Event
     */
    public function getBaseGallery(string $event_path): ?Event
    {
        $event = Event::where('path', $event_path)
            ->select('id', 'image', 'name', 'starts_at', 'user_id', 'status', 'order_id')
            ->whereIn('status', [StatusEnum::ACTIVE, StatusEnum::READY, StatusEnum::PENDING, StatusEnum::IN_PROGRESS])
            ->with(
                'displayedAssets:id,event_id,asset_type,path',
                'config:' . $this->eventConfigSelectColumns()
            )
            ->first();

        if ($event) {
            $event->setAttribute(
                'trivia_screen',
                (new TriviaService())->publicScreen($event, $event_path)
            );
            $event->loadMissing('order');
            $event->setAttribute(
                'face_recognition',
                (new EventPeopleService())->faceRecognitionMeta($event)
            );
        }

        return $event;
    }

    /**
     * @param int $id
     * @return ?Event
     */
    public function find(int $id): ?Event
    {
        $event = Event::with('assets')->first($id);
        if (!$event) {
            return null;
        }

        if (!$event->isActive()) {
            throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
        }

        return $event;
    }

    /**
     * @param int $user_id
     * @return ?Event
     */
    public function getEventByUser(int $user_id): ?Event
    {
        return Event::where('user_id', $user_id)
            ->where('status', '!=', StatusEnum::INACTIVE)
            ->select('id', 'order_id', 'path', 'image', 'name', 'event_type', 'status', 'starts_at', 'finished_at')
            ->with('assets:id,event_id,asset_type,path,is_displayed',
                'activeDownloadProcess:id,path,status,event_id',
                'config:' . $this->eventConfigSelectColumns())
            ->first();
    }

    /**
     * Get active download process for an event
     * 
     * @param int $event_id
     * @param int $user_id
     * @return ?EventAssetDownload
     */
    public function getActiveDownloadProcess(int $event_id, int $user_id): ?EventAssetDownload
    {
        if (!$event = Event::find($event_id)) {
            throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
        }

        if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
            throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
        }

        return EventAssetDownload::where('event_id', $event_id)
            ->where('status', '!=', StatusEnum::INACTIVE)
            ->select('id', 'path', 'status', 'event_id')
            ->latest()
            ->first();
    }

    /**
     * @param int $id
     * @param int $user_id
     * @return Collection
     */
    public function getEventAssets(int $id, int $user_id, bool $includeBlocked = true): array
    {
        if (!$event = Event::find($id)) {
            throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
        }

        if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
            throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
        }

        $statuses = [StatusEnum::ACTIVE, StatusEnum::PENDING];
        if ($includeBlocked) {
            $statuses[] = StatusEnum::BLOCKED;
        }

        $assets = EventAsset::where('event_id', $id)
            ->whereIn('status', $statuses)
            ->select('id', 'event_id', 'asset_type', 'path', 'is_displayed', 'is_favorite', 'status', 'moderation_labels', 'created_at', 'device_id')
            ->get();

        $blockedCount = EventAsset::where('event_id', $id)
            ->where('status', StatusEnum::BLOCKED)
            ->count();

        return [
            'assets' => $assets,
            'blocked_count' => $blockedCount,
        ];
    }
    
    /**
     * @param string $token
     * @return Event
    */
    public function getEventByToken(string $token): ?Event
    {
        return Event::whereIn('status', [StatusEnum::ACTIVE, StatusEnum::IN_PROGRESS, StatusEnum::READY])
                      ->where('path', $token)
                      ->first();
    }
    
    /**
     * @param int $id
     * @param int $user_id
     * @return array{assets: Collection, config: array<string, mixed>}
     */
    public function getEventAssetsForGallery(int $id, int $user_id): array
    {
        if (!$event = Event::find($id)) {
            throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
        }

        if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
            throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
        }

        $event->load('config');
        $config = $event->config;

        
        $query = EventAsset::where('event_id', $id)
            ->visibleInGallery();
        
        if ($config && (!$config->preview_guests_assets_in_gallery || !$config->preview_owners_assets_in_gallery)) {
            $query = $query->where('created_by_guest', boolval($config->preview_guests_assets_in_gallery));
        }
        
        $assets = $query->select('id', 'event_id', 'asset_type', 'path')
                     ->get();

        return [
            'assets' => $assets,
            'config' => [
                'displayed_gallery' => $config?->displayed_gallery,
                'image_display_time' => $config?->image_display_time,
                'video_display_time' => $config?->video_display_time,
                'preview_guests_assets_in_gallery' => (bool) ($config?->preview_guests_assets_in_gallery),
                'preview_owners_assets_in_gallery' => (bool) ($config?->preview_owners_assets_in_gallery),
                'preview_qr_in_gallery' => (bool) ($config?->preview_qr_in_gallery),
            ],
        ];
    }

    /**
     * @param int $id
     * @param array $data
     * @param int $user_id
     * @return bool
     */
    public function deleteEventAssets(int $id, array $data, int $user_id)
    {
        return $this->auditAction('assets.delete', $id, function () use ($id, $data, $user_id) {
            if (!$event = Event::find($id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $event_assets = EventAsset::whereIn('id', $data['assets'])
                ->select('id', 'event_id', 'path')
                ->get();

            foreach ($event_assets as $event_asset) {
                try {
                    FileService::delete($event_asset->path);
                } catch (Exception $ex) {
                    LogService::init()->error($ex, ['error' => LogsEnum::FAILED_TO_DELETE_EVENT_ASSET]);
                }
            }

            return EventAsset::whereIn('id', $data['assets'])->delete();
        }, [
            'user_id' => $user_id,
            'assets_count' => count($data['assets'] ?? []),
        ]);
    }

    /**
     * @param int $id
     * @param array $data
     * @param int $user_id
     * @return bool
     */
    public function hideEventAssets(int $id, array $data, int $user_id): bool
    {
        return $this->auditAction('assets.hide', $id, function () use ($id, $data, $user_id) {
            if (!$event = Event::find($id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            foreach($data['assets'] as $event_asset_id) {
                $event_asset = EventAsset::find($event_asset_id);
                $event_asset->is_displayed = !$event_asset->is_displayed;
                $event_asset->save();
            }

            (new \App\Services\EventHub\EventHubCacheService())->forgetForEvent($id);

            return true;
        }, [
            'user_id' => $user_id,
            'assets_count' => count($data['assets'] ?? []),
        ]);
    }

    /**
     * @param int $id
     * @param array $data
     * @param int $user_id
     * @return bool
     */
    public function blockEventAssets(int $id, array $data, int $user_id): bool
    {
        return $this->auditAction('assets.block', $id, function () use ($id, $data, $user_id) {
            if (!$event = Event::find($id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $blockableCount = EventAsset::whereIn('id', $data['assets'])
                ->where('event_id', $id)
                ->whereIn('status', [StatusEnum::ACTIVE, StatusEnum::PENDING])
                ->count();

            if ($blockableCount !== count($data['assets'])) {
                throw new Exception(MessagesEnum::EVENTS_ASSETS_NOT_FOUND);
            }

            EventAsset::whereIn('id', $data['assets'])
                ->where('event_id', $id)
                ->whereIn('status', [StatusEnum::ACTIVE, StatusEnum::PENDING])
                ->update([
                    'status' => StatusEnum::BLOCKED,
                    'is_displayed' => false,
                    'moderation_labels' => [
                        'reasons' => ['Manually blocked'],
                        'labels' => [],
                    ],
                ]);

            (new \App\Services\EventHub\EventHubCacheService())->forgetForEvent($id);

            return true;
        }, [
            'user_id' => $user_id,
            'assets_count' => count($data['assets'] ?? []),
        ]);
    }

    /**
     * @param int $id
     * @param array $data
     * @param int $user_id
     * @return bool
     */
    public function unblockEventAssets(int $id, array $data, int $user_id): bool
    {
        return $this->auditAction('assets.unblock', $id, function () use ($id, $data, $user_id) {
            if (!$event = Event::find($id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            // Approve/unblock: blocked assets and pending manual-approval assets.
            $approvableCount = EventAsset::whereIn('id', $data['assets'])
                ->where('event_id', $id)
                ->whereIn('status', [StatusEnum::BLOCKED, StatusEnum::PENDING])
                ->count();

            if ($approvableCount !== count($data['assets'])) {
                throw new Exception(MessagesEnum::EVENTS_ASSETS_NOT_FOUND);
            }

            EventAsset::whereIn('id', $data['assets'])
                ->where('event_id', $id)
                ->whereIn('status', [StatusEnum::BLOCKED, StatusEnum::PENDING])
                ->update([
                    'status' => StatusEnum::ACTIVE,
                    'is_displayed' => true,
                    'moderation_labels' => null,
                ]);

            (new \App\Services\EventHub\EventHubCacheService())->forgetForEvent($id);

            return true;
        }, [
            'user_id' => $user_id,
            'assets_count' => count($data['assets'] ?? []),
        ]);
    }

    public function favoriteEventAssets(int $id, array $data, int $user_id): bool
    {
        return $this->auditAction('assets.favorite', $id, function () use ($id, $data, $user_id) {
            if (!$event = Event::find($id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $ids = $data['assets'] ?? [];
            $favorite = array_key_exists('is_favorite', $data)
                ? filter_var($data['is_favorite'], FILTER_VALIDATE_BOOLEAN)
                : true;

            $count = EventAsset::whereIn('id', $ids)
                ->where('event_id', $id)
                ->count();

            if ($count !== count($ids)) {
                throw new Exception(MessagesEnum::EVENTS_ASSETS_NOT_FOUND);
            }

            EventAsset::whereIn('id', $ids)
                ->where('event_id', $id)
                ->update(['is_favorite' => $favorite]);

            return true;
        }, [
            'user_id' => $user_id,
            'assets_count' => count($data['assets'] ?? []),
        ]);
    }

    public function updateGallerySettings(int $event_id, array $data, int $user_id): ?EventConfig
    {
        return $this->auditAction('gallery.settings.update', $event_id, function () use ($event_id, $data, $user_id) {
            if (!$event = Event::find($event_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $event_config = EventConfig::where('event_id', $event_id)->first();
            if (!$event_config) {
                throw new Exception(MessagesEnum::EVENT_CONFIG_NOT_FOUND);
            }

            $event_config->displayed_gallery = $data['selectedAlbum'];
            if (array_key_exists('live_screen_options', $data)) {
                $event_config->live_screen_options = $this->normalizeLiveScreenOptions(
                    $data['live_screen_options']
                );
            }
            $event_config->save();

            return $event_config;
        }, [
            'user_id' => $user_id,
            'selected_album' => $data['selectedAlbum'] ?? null,
        ]);
    }

    public function updateQrCardSettings(int $event_id, array $data, int $user_id): ?EventConfig
    {
        return $this->auditAction('qr_card.settings.update', $event_id, function () use ($event_id, $data, $user_id) {
            if (!$event = Event::find($event_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $event_config = EventConfig::where('event_id', $event_id)->first();
            if (!$event_config) {
                throw new Exception(MessagesEnum::EVENT_CONFIG_NOT_FOUND);
            }

            if (array_key_exists('design', $data)) {
                $event_config->qr_card_design = $data['design'];
            }

            if (array_key_exists('text', $data)) {
                $event_config->qr_card_text = $data['text'];
            }

            if (array_key_exists('style', $data)) {
                $event_config->qr_card_style = $this->normalizeQrCardStyle($data['style']);
            }

            $event_config->save();

            return $event_config;
        }, [
            'user_id' => $user_id,
        ]);
    }

    /**
     * @param int $id
     * @param array $data
     * @param int $user_id
     * @return ?array
     */
    public function downloadEventAssets(int $id, array $data, int $user_id): ?array
    {
        return $this->auditAction('assets.download', $id, function () use ($id, $data, $user_id) {
            LogService::init()->info(MessagesEnum::EVENT_DOWNLOAD_PROCESS, ['event_id' => $id, 'step' => 1]);
            if (!$event = Event::find($id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $download_job = new ZipEventAssetsForDownload(
                $event,
                $data['assets'],
                $user_id,
                $this->mail_service
            );
            LogService::init()->info(MessagesEnum::EVENT_DOWNLOAD_PROCESS, ['event_id' => $id, 'step' => 2]);

            if (!$download_job->canStartNewProcess($event)) {
                throw new Exception(MessagesEnum::FAILED_TO_START_DOWNLOAD_PROCESS);
            }

            LogService::init()->info(MessagesEnum::EVENT_DOWNLOAD_PROCESS, ['event_id' => $id, 'step' => 3]);

            return $download_job->zip()->only(['id', 'event_id', 'status', 'path']) ?? null;
        }, [
            'user_id' => $user_id,
            'assets_count' => count($data['assets'] ?? []),
        ]);
    }

    /**
     * Created automatically with the order
     * 
     * @param Order $order
     * @return ?Event
     */
    public function create(Order $order): ?Event
    {
        $event = new Event;
        $event->order_id = $order->id;
        $event->path = TokenService::generate(12);
        $event->user_id = $order->user_id;
        $event->status = StatusEnum::PENDING;
        $event->save();

        $this->createEventConfig($event->id);
        return $event;
    }

    /**
     * @param Order $order
     * @param User $user
     * @return ?Event
     */
    public function createDemo(Order $order, User $user): ?Event
    {
        $event = new Event;
        $event->name = 'האירוע של ' . $user->first_name;
        $event->order_id = $order->id;
        $event->path = TokenService::generate(12);
        $event->user_id = $order->user_id;
        $event->status = StatusEnum::IN_PROGRESS;
        $event->starts_at = now()->format('Y-m-d H:i:s');
        $order->loadMissing('subscription');
        $event->finished_at = now()->addHours((int) $order->subscription->storage_time)->format('Y-m-d H:i:s');
        $event->save();

        $this->createEventConfig($event->id);
        return $event;
    }

    /**
     * @param array $data
     * @return ?Event
     */
    public function createByAdmin(array $data): ?Event
    {
        $event = new Event;
        $event->status = $data['status'] ?? StatusEnum::PENDING;
        $event->order_id = $data['order_id'] ?? null;
        $event->user_id = $data['user_id'];
        $event->name = $data['name'];
        $event->description = $data['description'];
        $event->starts_at = $data['starts_at'];
        if (!empty($data['starts_at'])) {
            $event->finished_at = $this->getEventFinishTime($event->starts_at);
        }
        $event->save();

        $this->createEventConfig($event->id);
        return $event;
    }

    /**
     * @param int $event_id
     * @param array $data
     * @param int $user_id
     * @return ?Event
     */
    public function update(int $event_id, array $data, int $user_id): ?Event
    {
        return $this->auditAction('event.update', $event_id, function () use ($event_id, $data, $user_id) {
            $event = Event::find($event_id);
            if (!$event) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $event->name = $data['name'] ?? $event->name;
            if (array_key_exists('event_type', $data)) {
                $event->event_type = $data['event_type'];
            }
            if (!empty($data['image'])) {
                $event->image = FileService::create($data['image'], "events/$event_id");
            }

            $prevDate = $event->starts_at
                ? Carbon::parse($event->starts_at)->toDateString()
                : null;

            if ($event->isPending()) {
                $event->starts_at = $this->getEventStartTime($data['starts_at'] ?? '') ?? $event->starts_at;
                if (!empty($data['starts_at'])) {
                    $event->finished_at = $this->getEventFinishTime($event->starts_at);
                }
            }

            $event->save();

            $newDate = $event->starts_at
                ? Carbon::parse($event->starts_at)->toDateString()
                : null;
            if ($prevDate !== $newDate) {
                RecalculateEventTaskDates::dispatch($event->id);
            }

            $this->updateEventConfig($event_id, $data['config'] ?? []);
            return $event->load('config');
        }, [
            'user_id' => $user_id,
        ]);
    }

    /**
     * @param int $event_id
     * @param array $data
     * @return ?Event
     */
    public function updateByAdmin(int $event_id, array $data): ?Event
    {
        $event = Event::find($event_id);
        if (!$event) {
            throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
        }

        $prevDate = $event->starts_at
            ? Carbon::parse($event->starts_at)->toDateString()
            : null;

        $event->name = $data['name'] ?? $event->name;
        $event->image = FileService::create($data['image'], "events/$event_id");
        // $event->description = $data['description'] ?? $event->description;
        $event->starts_at = $this->getEventStartTime($data['start_at'] ?? '');
        $event->status = $data['status'] ?? $event->status;
        if (!empty($data['starts_at'])) {
            $event->finished_at = $this->getEventFinishTime($event->starts_at);
        }

        $event->save();

        $newDate = $event->starts_at
            ? Carbon::parse($event->starts_at)->toDateString()
            : null;
        if ($prevDate !== $newDate) {
            RecalculateEventTaskDates::dispatch($event->id);
        }

        return $event;
    }

    /**
     * @param int $status
     * @param int $event_id
     * @return bool
     */
    public function updateStatus(int $status, int $event_id): bool
    {
        $context = ['to' => $status];
        if ($status === StatusEnum::ACTIVE) {
            $context['label'] = LogsEnum::EVENT_SET_ACTIVE;
        } elseif ($status === StatusEnum::INACTIVE) {
            $context['label'] = LogsEnum::EVENT_SET_INACTIVE;
        }

        return $this->auditAction('status.update', $event_id, function (array &$context) use ($status, $event_id) {
            if (!$event = Event::find($event_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            $context['from'] = $event->status;
            EventActionsGate::canUpdateEventStatus($event, $status);

            return $event->update(['status' => $status]);
        }, $context);
    }

    /**
     * @param int $event_id
     * @param ?int $user_id
     * @return bool
     */
    public function disable(int $event_id, ?int $user_id = null): bool
    {
        $context = [];
        if ($user_id !== null) {
            $context['user_id'] = $user_id;
        }

        return $this->auditAction('event.disable', $event_id, function () use ($event_id, $user_id) {
            $event = Event::find($event_id);
            if (!$event) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if($user_id) {
                if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                    throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
                }
            }

            $this->deleteEventsAssetsByEvent($event_id);
            $this->deleteEventsDownloadProcesses($event_id);
            return $this->updateStatus(StatusEnum::INACTIVE, $event->id);
        }, $context);
    }

    /**
     * @param int $event_id
     * @param int $user_id
     * @return bool
     */
    public function delete(int $event_id, int $user_id): bool
    {
        return $this->auditAction('event.delete', $event_id, function () use ($event_id, $user_id) {
            $event = Event::find($event_id);
            if (!$event) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $this->deleteEventsAssetsByEvent($event_id);
            $this->deleteEventsDownloadProcesses($event_id);
            return $event->delete();
        }, [
            'user_id' => $user_id,
        ]);
    }

    /**
     * @param int $event_id
     * @param UploadFileRequest $request
     * @param ?int $user_id
     * @return EventAsset
     */
    public function uploadFile(int $event_id, UploadFileRequest $request, ?int $user_id = null): EventAsset
    {
        $context = ['user_id' => $user_id];

        try {
            $event = Event::find($event_id);
            if (!$event) {
                throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
            }

            if (!$this->isAuthorizedToUploadAsset($event, $user_id)) {
                throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
            }

            $asset_type = $this->getFileType($request);
            if ($asset_type === EventAssetTypeEnum::VIDEO_ID) {
                $event->loadMissing('config');
                if (!$event->config?->video_upload_enabled) {
                    throw new Exception(MessagesEnum::EVENT_VIDEO_UPLOAD_DISABLED);
                }
            }

            $event_asset = new EventAsset;
            $event_asset->path = FileService::create($request->file('file'), "events/$event_id/gallery");
            $event_asset->event_id = $event_id;
            $event_asset->is_displayed = true;
            $event_asset->asset_type = $asset_type;
            $event_asset->user_agent = $request->userAgent();
            $event_asset->ip = $request->ip();
            $event_asset->created_by_guest = !boolval($user_id);
            $device_id = $request->input('device_id');
            if (is_string($device_id) && $device_id !== '') {
                $event_asset->device_id = $device_id;
            }

            $should_auto_moderate = $event_asset->asset_type === EventAssetTypeEnum::IMAGE_ID
                && $this->eventHasAutomaticModeration($event);

            if ($should_auto_moderate) {
                $event_asset->status = StatusEnum::PENDING;
            } else {
                $event_asset->status = StatusEnum::ACTIVE;
            }

            $event_asset->save();

            if ($should_auto_moderate) {
                ModerateEventAssetJob::dispatch($event_asset->id);
            } else {
                (new EventPeopleService())->maybeDispatchIndexForAsset($event_asset);
            }

            if ($user_id) {
                EventAuditLogger::success('asset.upload', $event_id, array_merge($context, [
                    'asset_id' => $event_asset->id,
                    'asset_type' => $event_asset->asset_type,
                ]));
            }

            return $event_asset;
        } catch (Exception $ex) {
            EventAuditLogger::failure('asset.upload', $event_id, array_merge($context, [
                'error' => $ex->getMessage(),
            ]));
            throw $ex;
        }
    }

    /**
     * @param string $starts_at
     * @return ?string
     */
    private function getEventStartTime(string $starts_at): ?string
    {
        $date = new DateTime($starts_at) ?? '';
        return $date ? $date->format('Y-m-d H:i:s') : null;
    }

    /**
     * @param string $starts_at
     * @return string
     */
    private function getEventFinishTime(string $starts_at): string
    {
        $date = new DateTime($starts_at);
        $date->add(new \DateInterval('P1D'));
        return $date->format('Y-m-d H:i:s');
    }

    /**
     * Deletes the records from the DB and removes the entire folder of the event in S3
     * @param int $event_id
     * @return void
     */
    private function deleteEventsAssetsByEvent(int $event_id): void
    {
        $is_deleted = FileService::delete("events/$event_id");
        if(!$is_deleted) {
            LogService::init()->error(MessagesEnum::FAILED_TO_DELETE_EVENT_ASSETS_FOLDER, ['id' => $event_id]);
        }

        (new EventPeopleService())->purgeEventFaceData($event_id);
        EventAsset::where('event_id', $event_id)->delete();
    }

    /**
     * @param int $event_id
     * @return void
     */
    private function deleteEventsDownloadProcesses(int $event_id): void
    {
        EventAssetDownload::where('event_id', $event_id)->delete();
    }

    /**
     * @param int $event_id
     * @param int $user_id
     * @return Event
     * @throws Exception
     */
    public function assertEventAccess(int $event_id, int $user_id): Event
    {
        $event = Event::find($event_id);

        if (!$event) {
            throw new Exception(MessagesEnum::EVENT_NOT_FOUND);
        }

        if (!$this->isAuthorizedToAccessEvent($event, $user_id)) {
            throw new Exception(MessagesEnum::EVENT_NOT_AUTHORIZED);
        }

        return $event;
    }

    /**
     * @param Event $event
     * @param int $user_id
     * @return bool
     */
    private function isAuthorizedToAccessEvent(Event $event, int $user_id): bool
    {
        if ($this->user_service->find($user_id)->isAdmin()) {
            return true;
        }

        if (!$event->isInactive() && $event->user_id === $user_id) {
            return true;
        }

        return false;
    }

    /**
     * Automatic Rekognition moderation is Premium-only.
     */
    private function eventHasAutomaticModeration(Event $event): bool
    {
        if (!config('moderation.enabled')) {
            return false;
        }

        $order = $this->order_service->find($event->order_id);

        return (int) ($order->subscription_id ?? 0) === SubscriptionEnum::PREMIUM_ID;
    }

    /**
     * @param Event $event
     * @param ?int $user_id
     * @return bool
     */
    private function isAuthorizedToUploadAsset(Event $event, ?int $user_id): bool
    {
        $order = $this->order_service->find($event->order_id);
        $has_files_space = $order->subscription->files_allowed === 0 || $this->getEventTotalAssets($event->id) < $order->subscription->files_allowed;
        
        // No Space
        if(!$has_files_space) {
            logService::init()->info('Event files limit reached', ['event_id' => $event->id]);
            return false;
        }

        // Post Event - No one
        if($event->isInactive() || $event->isActive()) {
            LogService::init()->info('Not Authorized to upload file - Event Inactive or Finished', ['user_id' => $user_id, 'event_id' => $event->id, 'status' => $event->status]);
            return false;
        }
        
        // Pre Event - Owner Only
        if($event->isPending() || $event->isReady()) {
            if($user_id === $event->user_id) {
                return true;
            }

            LogService::init()->info('Not Authorized to upload file - Event isPending or Ready', ['user_id' => $user_id, 'event_id' => $event->id, 'status' => $event->status]);
            return false;
        }
        
        // During Event - All
        if($event->isInProgress()) {
            return true;
        } 
        
        LogService::init()->info('Not Authorized to upload file, last validation', ['user_id' => $user_id, 'event_id' => $event->id, 'status' => $event->status]);
        return false;
    }

    /**
     * @param int $event_id
     * @return int
     */
    private function getEventTotalAssets(int $event_id): int
    {
        return EventAsset::where('event_id', $event_id)
            ->whereIn('status', [StatusEnum::ACTIVE, StatusEnum::PENDING])
            ->count();
    }

    /**
     * @param UploadFileRequest $request
     * @return int
     */
    private function getFileType(UploadFileRequest $request): int
    {
        $extension = strtolower($request->file('file')->getClientOriginalExtension());
        return in_array($extension, ['mp4', 'mov', 'avi']) ? EventAssetTypeEnum::VIDEO_ID : EventAssetTypeEnum::IMAGE_ID;
    }

    private function createEventConfig(int $event_id): void
    {
        EventConfig::firstOrCreate(
            ['event_id' => $event_id],
            $this->defaultEventConfigAttributes()
        );
    }

    private function updateEventConfig(int $event_id, array $config): void
    {
        $event_config = EventConfig::firstOrNew(
            ['event_id' => $event_id],
            $this->defaultEventConfigAttributes()
        );

        foreach ($this->booleanEventConfigKeys() as $key) {
            if (array_key_exists($key, $config) && $config[$key] !== null) {
                $event_config->{$key} = $config[$key] === 'true' || $config[$key] === true;
            }
        }

        if (array_key_exists('welcome_text', $config)) {
            $event_config->welcome_text = $config['welcome_text'];
        }
        foreach (['couple_names', 'venue_name', 'venue_address', 'waze_link', 'gift_link'] as $key) {
            if (array_key_exists($key, $config)) {
                $value = trim((string) ($config[$key] ?? ''));
                $event_config->{$key} = $value !== '' ? $value : null;
            }
        }
        if (array_key_exists('image_display_time', $config) && $config['image_display_time'] !== null) {
            $event_config->image_display_time = (int) $config['image_display_time'];
        }
        if (array_key_exists('video_display_time', $config) && $config['video_display_time'] !== null) {
            $event_config->video_display_time = (int) $config['video_display_time'];
        }
        if (array_key_exists('displayed_gallery', $config) && $config['displayed_gallery']) {
            $event_config->displayed_gallery = (string) $config['displayed_gallery'];
        }
        if (array_key_exists('live_screen_options', $config)) {
            $event_config->live_screen_options = $this->normalizeLiveScreenOptions(
                $config['live_screen_options']
            );
        }
        if (array_key_exists('photo_editor_options', $config)) {
            $event_config->photo_editor_options = $this->normalizePhotoEditorOptions(
                $config['photo_editor_options']
            );
        }
        if (array_key_exists('upload_page_options', $config)) {
            $event_config->upload_page_options = $this->normalizeUploadPageOptions(
                $config['upload_page_options']
            );
        }

        // v3 setup choices: only touched when the request actually sends them,
        // so other event/update saves keep the stored values (merge, not overwrite).
        if (array_key_exists('chosen_tools', $config) && $config['chosen_tools'] !== null) {
            $tools = $this->normalizeChosenTools($config['chosen_tools']);
            if ($tools !== null) {
                $event_config->chosen_tools = $tools;
            }
        }
        foreach (['guest_estimate', 'planning_stage'] as $key) {
            if (array_key_exists($key, $config)) {
                $value = trim((string) ($config[$key] ?? ''));
                $event_config->{$key} = $value !== '' ? mb_substr($value, 0, 64) : null;
            }
        }

        $event_config->save();
    }

    private function defaultEventConfigAttributes(): array
    {
        return [
            'preview_site_display_image'        => true,
            'preview_site_display_name'         => true,
            'preview_site_display_date'         => true,
            'preview_guests_assets_in_gallery'  => true,
            'preview_owners_assets_in_gallery'  => true,
            'preview_qr_in_gallery'                          => true,
            'displayed_gallery'                              => EventGalleryTypeEnum::KEN_BURNS_GALLERY,
            'video_upload_enabled'                           => true,
            'preview_link_to_album_page_from_upload_page'    => true,
            'manual_photo_approval'                          => false,
            'image_display_time'                             => 3,
            'video_display_time'                             => 8,
            'live_screen_options'                            => null,
            'photo_editor_options'                           => null,
            'upload_page_options'                            => null,
        ];
    }

    /**
     * Shared eager-load column list for event_configs (host + public live screen).
     */
    private function eventConfigSelectColumns(): string
    {
        return 'id,event_id,preview_site_display_image,preview_site_display_name,preview_site_display_date,preview_guests_assets_in_gallery,preview_owners_assets_in_gallery,preview_qr_in_gallery,displayed_gallery,video_upload_enabled,qr_card_design,qr_card_text,qr_card_style,preview_link_to_album_page_from_upload_page,welcome_text,couple_names,venue_name,venue_address,waze_link,gift_link,image_display_time,video_display_time,live_screen_options,photo_editor_options,upload_page_options,manual_photo_approval,chosen_tools,guest_estimate,planning_stage';
    }

    /**
     * Keep only known live-screen option keys with safe types.
     *
     * @param mixed $options
     * @return array|null
     */
    private function normalizeLiveScreenOptions($options): ?array
    {
        if ($options === null) {
            return null;
        }
        if (!is_array($options)) {
            return null;
        }

        $normalized = [];
        if (isset($options['qr_corner']) && is_string($options['qr_corner'])) {
            $normalized['qr_corner'] = $options['qr_corner'];
        }
        if (isset($options['ken_burns_intensity']) && is_string($options['ken_burns_intensity'])) {
            $normalized['ken_burns_intensity'] = $options['ken_burns_intensity'];
        }
        if (isset($options['mosaic_size']) && is_string($options['mosaic_size'])) {
            $normalized['mosaic_size'] = $options['mosaic_size'];
        }
        if (isset($options['masonry_density']) && is_string($options['masonry_density'])) {
            $normalized['masonry_density'] = $options['masonry_density'];
        }
        if (array_key_exists('polaroid_count', $options) && $options['polaroid_count'] !== null) {
            $normalized['polaroid_count'] = (int) $options['polaroid_count'];
        }
        if (array_key_exists('spotlight_hold_seconds', $options) && $options['spotlight_hold_seconds'] !== null) {
            $normalized['spotlight_hold_seconds'] = (int) $options['spotlight_hold_seconds'];
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * Keep known QR card style keys. NULL / empty = today's default look.
     *
     * @param mixed $style
     * @return array|null
     */
    private function normalizeQrCardStyle($style): ?array
    {
        if ($style === null) {
            return null;
        }
        if (is_string($style)) {
            $style = json_decode($style, true);
        }
        if (!is_array($style)) {
            return null;
        }

        $hex = function ($value) {
            if ($value === null || $value === '') {
                return null;
            }
            if (!is_string($value) || !preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
                return null;
            }
            return strtolower($value);
        };
        $num = function ($value, $min, $max, $fallback) {
            if ($value === null || $value === '') {
                return $fallback;
            }
            if (!is_numeric($value)) {
                return $fallback;
            }
            return max($min, min($max, $value + 0));
        };
        $enum = function ($value, array $allowed, $fallback) {
            return is_string($value) && in_array($value, $allowed, true) ? $value : $fallback;
        };

        return [
            'nameSize' => $num($style['nameSize'] ?? null, 70, 160, 100),
            'taglineSize' => $num($style['taglineSize'] ?? null, 70, 160, 100),
            'textColor' => $hex($style['textColor'] ?? null),
            'taglineColor' => $hex($style['taglineColor'] ?? null),
            'textAlign' => $enum($style['textAlign'] ?? null, ['right', 'center', 'left'], 'center'),
            'textVAlign' => $enum($style['textVAlign'] ?? null, ['start', 'center', 'end'], 'center'),
            'qrVPos' => $enum($style['qrVPos'] ?? null, ['top', 'center', 'bottom'], 'center'),
            'qrHPos' => $this->normalizeQrHPos($style['qrHPos'] ?? null),
            'qrSize' => $num($style['qrSize'] ?? null, 36, 72, 52),
            'fontFamily' => $enum($style['fontFamily'] ?? null, ['inherit', 'heebo', 'outfit', 'frank', 'amatic'], 'inherit'),
            'bold' => array_key_exists('bold', $style) ? (bool) $style['bold'] : true,
            'qrForeground' => $hex($style['qrForeground'] ?? null),
            'overlayColor' => $hex($style['overlayColor'] ?? null) ?: '#12100e',
            'overlayOpacity' => $num($style['overlayOpacity'] ?? null, 0, 70, 0),
            'cornerRadius' => $num($style['cornerRadius'] ?? null, 0, 48, 22),
            'padding' => $num($style['padding'] ?? null, 8, 24, 15),
        ];
    }

    /**
     * Physical QR side. Legacy start/end came from the RTL labels התחלה/סוף.
     *
     * @param mixed $value
     */
    private function normalizeQrHPos($value): string
    {
        if ($value === 'start' || $value === 'right') {
            return 'right';
        }
        if ($value === 'end' || $value === 'left') {
            return 'left';
        }
        return 'center';
    }

    /** Tool ids the guest photo editor knows (apps/web photo-editor/editorData.ts). */
    private const PHOTO_EDITOR_TOOLS = ['crop', 'rotate', 'filters', 'adjust', 'text', 'draw', 'stickers', 'frames'];

    /**
     * v3 chosen tools: array or JSON string -> unique list of known tool keys.
     * Returns null when the value cannot be read as a list.
     *
     * @param mixed $tools
     * @return array<int, string>|null
     */
    private function normalizeChosenTools($tools): ?array
    {
        if (is_string($tools)) {
            $tools = json_decode($tools, true);
        }
        if (!is_array($tools)) {
            return null;
        }
        $allowed = ['guests', 'tasks', 'budget', 'vendors', 'page', 'std', 'msg', 'seat', 'album', 'live', 'qr', 'trivia'];
        $normalized = [];
        foreach ($tools as $tool) {
            if (is_string($tool) && in_array($tool, $allowed, true) && !in_array($tool, $normalized, true)) {
                $normalized[] = $tool;
            }
        }
        return $normalized;
    }

    /**
     * Keep only known tool ids. NULL = every tool on.
     *
     * @param mixed $options JSON string or array: {"disabled_tools": ["draw", ...]}
     * @return array|null
     */
    private function normalizePhotoEditorOptions($options): ?array
    {
        if (is_string($options)) {
            $options = json_decode($options, true);
        }
        if (!is_array($options)) {
            return null;
        }
        $disabled = $options['disabled_tools'] ?? [];
        if (!is_array($disabled)) {
            $disabled = [];
        }
        $disabled = array_values(array_unique(array_filter(
            $disabled,
            fn ($id) => is_string($id) && in_array($id, self::PHOTO_EDITOR_TOOLS, true)
        )));

        return $disabled === [] ? null : ['disabled_tools' => $disabled];
    }

    /** Where the cover name/date can sit on the guest upload page. */
    private const UPLOAD_PAGE_TEXT_POSITIONS = ['top', 'bottom'];

    /**
     * Cover text layout for the guest upload page. NULL = defaults (bottom, white).
     *
     * @param mixed $options JSON string or array:
     *   {"name":{"position":"top|bottom","color":"#rrggbb"},"date":{...}}
     * @return array|null
     */
    private function normalizeUploadPageOptions($options): ?array
    {
        if (is_string($options)) {
            $options = json_decode($options, true);
        }
        if (!is_array($options)) {
            return null;
        }
        $normalized = [];
        foreach (['name', 'date'] as $key) {
            $item = $options[$key] ?? null;
            if (!is_array($item)) {
                continue;
            }
            $out = [];
            $position = $item['position'] ?? null;
            if (is_string($position) && in_array($position, self::UPLOAD_PAGE_TEXT_POSITIONS, true)) {
                $out['position'] = $position;
            }
            $color = $item['color'] ?? null;
            if (is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                $out['color'] = strtolower($color);
            }
            if ($out !== []) {
                $normalized[$key] = $out;
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    private function booleanEventConfigKeys(): array
    {
        return [
            'preview_site_display_image',
            'preview_site_display_name',
            'preview_site_display_date',
            'preview_guests_assets_in_gallery',
            'preview_owners_assets_in_gallery',
            'preview_qr_in_gallery',
            'video_upload_enabled',
            'preview_link_to_album_page_from_upload_page',
            'manual_photo_approval',
        ];
    }

    private function auditAction(string $action, int $event_id, callable $callback, array $context = [])
    {
        try {
            $result = $callback($context);
            EventAuditLogger::success($action, $event_id, $context);
            return $result;
        } catch (Exception $ex) {
            EventAuditLogger::failure($action, $event_id, array_merge($context, [
                'error' => $ex->getMessage(),
            ]));
            throw $ex;
        }
    }
}
