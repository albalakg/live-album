<?php

namespace App\Services\Admin;

use App\Models\Event;
use App\Models\EventEntitlement;
use App\Models\EventWhatsAppSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Enums\SubscriptionEnum;
use App\Services\Events\RetentionService;
use Illuminate\Support\Carbon;

/** Shapes users and events for the admin app. Never includes passwords, tokens or remember_token. */
class AdminPresenter
{
    public const USER_STATUS = [
        StatusEnum::ACTIVE => 'active',
        StatusEnum::PENDING => 'pending',
        StatusEnum::INACTIVE => 'disabled',
    ];

    public const EVENT_STATUS = [
        StatusEnum::INACTIVE => 'inactive',
        StatusEnum::ACTIVE => 'active',
        StatusEnum::PENDING => 'pending',
        StatusEnum::IN_PROGRESS => 'in_progress',
        StatusEnum::READY => 'ready',
        StatusEnum::CLOSED => 'closed',
        StatusEnum::BLOCKED => 'blocked',
    ];

    public static function userStatus(?int $status): string
    {
        return self::USER_STATUS[(int) $status] ?? 'other';
    }

    public static function eventStatus(?int $status): string
    {
        return self::EVENT_STATUS[(int) $status] ?? 'other';
    }

    public static function plan(?Subscription $sub): ?array
    {
        if (!$sub) {
            return null;
        }

        return [
            'id' => (int) $sub->id,
            'slug' => match ((int) $sub->id) {
                SubscriptionEnum::TRIAL_ID => 'trial',
                SubscriptionEnum::CLASSIC_ID => 'classic',
                SubscriptionEnum::PREMIUM_ID => 'premium',
                default => 'other',
            },
            'name' => (string) $sub->name,
            'files_allowed' => (int) $sub->files_allowed,
            'events_allowed' => (int) $sub->events_allowed,
            'storage_days' => intdiv((int) $sub->storage_time, 24),
            'price' => (float) $sub->price,
        ];
    }

    public static function user(User $user): array
    {
        $sub = $user->relationLoaded('order') ? $user->order?->subscription : null;

        return [
            'id' => (int) $user->id,
            'first_name' => (string) $user->first_name,
            'last_name' => (string) $user->last_name,
            'email' => (string) $user->email,
            'role' => (int) $user->role_id === RoleEnum::ADMIN_ID ? 'admin' : 'user',
            'status' => self::userStatus($user->status),
            'status_code' => (int) $user->status,
            'auth_provider' => $user->auth_provider ?: 'email',
            'google_only' => $user->isGoogleOnly(),
            'facebook_only' => $user->isFacebookOnly(),
            'social_only' => $user->isSocialOnly(),
            'events_count' => (int) ($user->events_count ?? 0),
            'plan' => self::plan($sub),
            'created_at' => optional($user->created_at)->toIso8601String(),
            'updated_at' => optional($user->updated_at)->toIso8601String(),
        ];
    }

    /** The audited, comparable subset of a user. */
    public static function userSnapshot(User $user): array
    {
        return [
            'first_name' => (string) $user->first_name,
            'last_name' => (string) $user->last_name,
            'email' => (string) $user->email,
            'status' => self::userStatus($user->status),
        ];
    }

    public static function expiresAt(Event $event, ?Subscription $sub): ?string
    {
        if (!$event->finished_at) {
            return null;
        }
        if ($sub && (int) $sub->id === SubscriptionEnum::TRIAL_ID) {
            return Carbon::parse($event->finished_at)->toIso8601String();
        }

        return optional(RetentionService::until($event->finished_at, $sub ? (int) $sub->id : null))->toIso8601String();
    }

    public static function event(Event $event, ?EventEntitlement $ent = null, ?EventWhatsAppSetting $wa = null): array
    {
        $sub = $event->relationLoaded('order') ? $event->order?->subscription : null;
        $owner = $event->relationLoaded('user') ? $event->user : null;
        $order = $event->relationLoaded('order') ? $event->order : null;

        return [
            'id' => (int) $event->id,
            'name' => (string) ($event->name ?? ''),
            'path' => (string) $event->path,
            'event_type' => $event->event_type,
            'status' => self::eventStatus($event->status),
            'status_code' => (int) $event->status,
            'archived' => (int) $event->status === StatusEnum::INACTIVE,
            'protected' => in_array((int) $event->id, (array) config('admin.protected_event_ids', []), true),
            'owner' => $owner ? [
                'id' => (int) $owner->id,
                'name' => trim($owner->first_name . ' ' . $owner->last_name),
                'email' => (string) $owner->email,
            ] : ['id' => (int) $event->user_id, 'name' => '', 'email' => ''],
            'plan' => self::plan($sub),
            'order' => $order ? [
                'id' => (int) $order->id,
                'order_number' => (string) $order->order_number,
                'status' => (int) $order->status === StatusEnum::ACTIVE ? 'paid' : 'not_paid',
                'price' => (float) $order->price,
                'paid_at' => optional($order->paid_at)->toIso8601String(),
            ] : null,
            'starts_at' => $event->starts_at ? Carbon::parse($event->starts_at)->toIso8601String() : null,
            'finished_at' => $event->finished_at ? Carbon::parse($event->finished_at)->toIso8601String() : null,
            'expires_at' => self::expiresAt($event, $sub),
            'files' => [
                'total' => (int) ($event->files_count ?? 0),
                'images' => (int) ($event->images_count ?? 0),
                'videos' => (int) ($event->videos_count ?? 0),
                'limit' => $sub ? (int) $sub->files_allowed : null,
            ],
            'seating_addon' => (bool) $ent?->seating_unlocked_at,
            'messaging_pro' => (bool) $wa?->pro_addon,
            'created_at' => optional($event->created_at)->toIso8601String(),
        ];
    }
}
