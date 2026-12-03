<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\Event;
use App\Models\EventAsset;
use App\Models\Order;
use App\Models\User;
use App\Services\Enums\EventAssetTypeEnum;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;

class AdminDashboardService
{
    public function stats(): array
    {
        $users = User::selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
        $events = Event::selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
        $files = EventAsset::where('status', StatusEnum::ACTIVE)->selectRaw('asset_type, COUNT(*) as c')->groupBy('asset_type')->pluck('c', 'asset_type');

        $by_status = [];
        foreach ($events as $code => $count) {
            $label = AdminPresenter::eventStatus((int) $code);
            $by_status[$label] = ($by_status[$label] ?? 0) + (int) $count;
        }

        $paid30 = Order::where('status', StatusEnum::ACTIVE)->where('paid_at', '>=', now()->subDays(30));

        return [
            'users' => [
                'total' => (int) $users->sum(),
                'active' => (int) ($users[StatusEnum::ACTIVE] ?? 0),
                'pending' => (int) ($users[StatusEnum::PENDING] ?? 0),
                'disabled' => (int) ($users[StatusEnum::INACTIVE] ?? 0),
                'admins' => User::where('role_id', RoleEnum::ADMIN_ID)->count(),
                'new_7d' => User::where('created_at', '>=', now()->subDays(7))->count(),
                'new_30d' => User::where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'events' => [
                'total' => (int) $events->sum(),
                'by_status' => $by_status,
                'live_now' => Event::whereIn('status', [StatusEnum::ACTIVE, StatusEnum::IN_PROGRESS])->count(),
                'upcoming_30d' => Event::whereBetween('starts_at', [now(), now()->addDays(30)])->count(),
            ],
            'files' => [
                'total' => (int) $files->sum(),
                'images' => (int) ($files[EventAssetTypeEnum::IMAGE_ID] ?? 0),
                'videos' => (int) ($files[EventAssetTypeEnum::VIDEO_ID] ?? 0),
            ],
            'orders' => [
                'paid_30d' => (clone $paid30)->count(),
                'revenue_30d' => round((float) (clone $paid30)->sum('price'), 2),
            ],
            'recent_admin_actions' => AdminAuditLog::with('admin:id,first_name,last_name,email')
                ->orderByDesc('id')->limit(8)->get()
                ->map(fn ($log) => AdminAuditLogger::format($log))->values()->all(),
            'server' => [
                'environment' => (string) app()->environment(),
                'time' => now()->toIso8601String(),
            ],
        ];
    }
}
