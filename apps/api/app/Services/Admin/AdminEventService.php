<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\Event;
use App\Models\EventAsset;
use App\Models\EventEntitlement;
use App\Models\EventWhatsAppSetting;
use App\Models\User;
use App\Services\Enums\EventAssetTypeEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Messaging\MessagingContext;
use App\Services\Seating\SeatingEntitlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AdminEventService
{
    /** Statuses an archived event may be restored to. */
    public const RESTORABLE = ['pending' => StatusEnum::PENDING, 'ready' => StatusEnum::READY, 'in_progress' => StatusEnum::IN_PROGRESS, 'active' => StatusEnum::ACTIVE];

    public function __construct(private AdminAuditLogger $audit) {}

    private function baseQuery(): Builder
    {
        return Event::query()
            ->with(['user:id,first_name,last_name,email', 'order.subscription'])
            ->withCount([
                'assets as files_count',
                'assets as images_count' => fn ($q) => $q->where('asset_type', EventAssetTypeEnum::IMAGE_ID),
                'assets as videos_count' => fn ($q) => $q->where('asset_type', EventAssetTypeEnum::VIDEO_ID),
            ]);
    }

    /**
     * @param array{q?: string, status?: string, plan?: int, event_type?: string, starts_from?: string, starts_to?: string, user_id?: int, sort?: string, page?: int, per_page?: int} $filters
     */
    public function list(array $filters): array
    {
        $query = $this->baseQuery();

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(function (Builder $w) use ($q, $like) {
                if (ctype_digit($q)) {
                    $w->orWhere('events.id', (int) $q);
                }
                $w->orWhere('events.name', 'like', $like)
                    ->orWhere('events.path', 'like', $like)
                    ->orWhereHas('user', fn (Builder $u) => $u->where(fn (Builder $n) => $n->where('email', 'like', $like)
                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like])));
            });
        }

        if (!empty($filters['status'])) {
            $code = array_search($filters['status'], AdminPresenter::EVENT_STATUS, true);
            if ($code !== false) {
                $query->where('events.status', $code);
            }
        }
        if (!empty($filters['plan'])) {
            $plan = (int) $filters['plan'];
            $query->whereIn('events.order_id', fn ($o) => $o->select('id')->from('orders')->where('subscription_id', $plan));
        }
        if (!empty($filters['event_type'])) {
            $query->where('events.event_type', $filters['event_type']);
        }
        if (!empty($filters['user_id'])) {
            $query->where('events.user_id', (int) $filters['user_id']);
        }
        if (!empty($filters['starts_from'])) {
            $query->where('events.starts_at', '>=', $filters['starts_from'] . ' 00:00:00');
        }
        if (!empty($filters['starts_to'])) {
            $query->where('events.starts_at', '<=', $filters['starts_to'] . ' 23:59:59');
        }

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('events.id'),
            'starts_at' => $query->orderByDesc('events.starts_at')->orderByDesc('events.id'),
            'name' => $query->orderBy('events.name'),
            default => $query->orderByDesc('events.id'),
        };

        $page = $query->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 25))), ['events.*'], 'page', max(1, (int) ($filters['page'] ?? 1)));

        return [
            'items' => $this->present(collect($page->items())),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ];
    }

    /** @param array<int, int> $ids */
    public function presentMany(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        return $this->present($this->baseQuery()->whereIn('events.id', $ids)->orderByDesc('events.id')->get());
    }

    private function present($events): array
    {
        $ids = $events->pluck('id')->all();
        $ents = EventEntitlement::whereIn('event_id', $ids)->get()->keyBy('event_id');
        $was = EventWhatsAppSetting::whereIn('event_id', $ids)->get()->keyBy('event_id');

        return $events->map(fn (Event $e) => AdminPresenter::event($e, $ents->get($e->id), $was->get($e->id)))->values()->all();
    }

    public function find(int $event_id): Event
    {
        $event = $this->baseQuery()->find($event_id);
        if (!$event) {
            throw new AdminActionException('Event not found', 404);
        }

        return $event;
    }

    public function detail(int $event_id): array
    {
        $event = $this->find($event_id);
        $ent = EventEntitlement::where('event_id', $event->id)->first();
        $wa = EventWhatsAppSetting::where('event_id', $event->id)->first();

        $audit = AdminAuditLog::with('admin:id,first_name,last_name,email')
            ->where('target_type', 'event')->where('target_id', $event->id)
            ->orderByDesc('id')->limit(20)->get()
            ->map(fn ($log) => AdminAuditLogger::format($log))->values()->all();

        $last_upload = EventAsset::where('event_id', $event->id)->max('created_at');

        return [
            'event' => AdminPresenter::event($event, $ent, $wa) + [
                'last_upload_at' => $last_upload ? \Illuminate\Support\Carbon::parse($last_upload)->toIso8601String() : null,
            ],
            'features' => [
                'seating' => [
                    'addon_unlocked' => (bool) $ent?->seating_unlocked_at,
                    'paid_purchase_id' => $ent?->seating_purchase_id,
                    'feature_enabled' => (bool) config('seating.enabled', false),
                    'paywall_enabled' => (bool) config('seating.paywall.enabled', false),
                    'effective' => SeatingEntitlement::enabled((int) $event->id),
                ],
                'messaging' => [
                    'pro_addon' => (bool) $wa?->pro_addon,
                    'feature_enabled' => MessagingContext::enabled(),
                ],
            ],
            'audit' => $audit,
        ];
    }

    private function assertMutable(int $event_id): void
    {
        if (in_array($event_id, (array) config('admin.protected_event_ids', []), true)) {
            throw new AdminActionException('This event is protected and cannot be changed from the admin app', 423);
        }
    }

    /** @param array{seating_addon?: bool, messaging_pro?: bool} $data */
    public function setFeatures(User $admin, int $event_id, array $data): array
    {
        $this->assertMutable($event_id);
        $this->find($event_id);

        DB::transaction(function () use ($admin, $event_id, $data) {
            $before = [];
            $after = [];

            if (array_key_exists('seating_addon', $data)) {
                $ent = EventEntitlement::lockForUpdate()->firstOrCreate(['event_id' => $event_id]);
                $was = (bool) $ent->seating_unlocked_at;
                $want = (bool) $data['seating_addon'];
                if ($was !== $want) {
                    $ent->seating_unlocked_at = $want ? now() : null;
                    $ent->save();
                    $before['seating_addon'] = $was;
                    $after['seating_addon'] = $want;
                    if ($ent->seating_purchase_id) {
                        $before['seating_purchase_id'] = (int) $ent->seating_purchase_id;
                    }
                }
            }

            if (array_key_exists('messaging_pro', $data)) {
                $s = MessagingContext::settings($event_id);
                $was = (bool) $s->pro_addon;
                $want = (bool) $data['messaging_pro'];
                if ($was !== $want) {
                    $s->pro_addon = $want;
                    $s->save();
                    $before['messaging_pro'] = $was;
                    $after['messaging_pro'] = $want;
                }
            }

            if ($after) {
                $this->audit->record($admin, 'event.features', 'event', $event_id, $before, $after);
            }
        });

        return $this->detail($event_id);
    }

    /** Archive = status INACTIVE (the event goes offline). Unlike EventService::disable, files are NOT deleted. */
    public function archive(User $admin, int $event_id): array
    {
        $this->assertMutable($event_id);

        DB::transaction(function () use ($admin, $event_id) {
            $event = Event::lockForUpdate()->find($event_id);
            if (!$event) {
                throw new AdminActionException('Event not found', 404);
            }
            if ((int) $event->status === StatusEnum::INACTIVE) {
                throw new AdminActionException('Event is already archived', 409);
            }
            $before = AdminPresenter::eventStatus($event->status);
            $event->status = StatusEnum::INACTIVE;
            $event->save();
            $this->audit->record($admin, 'event.archive', 'event', $event->id, ['status' => $before], ['status' => 'inactive']);
        });

        return $this->detail($event_id);
    }

    /** Restore an archived event to the status it had before the last archive (or the one given). */
    public function unarchive(User $admin, int $event_id, ?string $status): array
    {
        $this->assertMutable($event_id);

        DB::transaction(function () use ($admin, $event_id, $status) {
            $event = Event::lockForUpdate()->find($event_id);
            if (!$event) {
                throw new AdminActionException('Event not found', 404);
            }
            if ((int) $event->status !== StatusEnum::INACTIVE) {
                throw new AdminActionException('Event is not archived', 409);
            }

            if ($status === null) {
                $last = AdminAuditLog::where('target_type', 'event')->where('target_id', $event->id)
                    ->where('action', 'event.archive')->orderByDesc('id')->first();
                $status = $last?->before['status'] ?? 'pending';
            }
            if (!array_key_exists($status, self::RESTORABLE)) {
                $status = 'pending';
            }

            $event->status = self::RESTORABLE[$status];
            $event->save();
            $this->audit->record($admin, 'event.unarchive', 'event', $event->id, ['status' => 'inactive'], ['status' => $status]);
        });

        return $this->detail($event_id);
    }
}
