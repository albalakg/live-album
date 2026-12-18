<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\Event;
use App\Models\User;
use App\Models\UserResetPassword;
use App\Services\Enums\LogsEnum;
use App\Services\Enums\MailEnum;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Helpers\LogService;
use App\Services\Helpers\MailService;
use App\Services\Helpers\TokenService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AdminUserService
{
    public function __construct(private AdminAuditLogger $audit, private AdminEventService $events) {}

    /**
     * @param array{q?: string, status?: string, role?: string, plan?: int, sort?: string, page?: int, per_page?: int} $filters
     */
    public function list(array $filters): array
    {
        $query = User::query()
            ->with('order.subscription')
            ->withCount('events');

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(function (Builder $w) use ($q, $like) {
                if (ctype_digit($q)) {
                    $w->orWhere('id', (int) $q);
                }
                $w->orWhere('email', 'like', $like)
                    ->orWhere('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like]);
            });
        }

        if (!empty($filters['status'])) {
            $code = array_search($filters['status'], AdminPresenter::USER_STATUS, true);
            if ($code !== false) {
                $query->where('status', $code);
            }
        }

        if (!empty($filters['role'])) {
            $query->where('role_id', $filters['role'] === 'admin' ? RoleEnum::ADMIN_ID : RoleEnum::USER_ID);
        }

        if (!empty($filters['plan'])) {
            $plan = (int) $filters['plan'];
            $query->whereHas('events', fn (Builder $e) => $e->whereIn('order_id', fn ($o) => $o->select('id')->from('orders')->where('subscription_id', $plan)));
        }

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('id'),
            'name' => $query->orderBy('first_name')->orderBy('last_name'),
            'email' => $query->orderBy('email'),
            default => $query->orderByDesc('id'),
        };

        $page = $query->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 25))), ['*'], 'page', max(1, (int) ($filters['page'] ?? 1)));

        return [
            'items' => collect($page->items())->map(fn (User $u) => AdminPresenter::user($u))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ];
    }

    public function find(int $user_id): User
    {
        $user = User::with('order.subscription')->withCount('events')->find($user_id);
        if (!$user) {
            throw new AdminActionException('User not found', 404);
        }

        return $user;
    }

    public function detail(int $user_id): array
    {
        $user = $this->find($user_id);
        $events = Event::where('user_id', $user->id)->orderByDesc('id')->limit(100)->pluck('id')->all();

        $audit = AdminAuditLog::with('admin:id,first_name,last_name,email')
            ->where('target_type', 'user')->where('target_id', $user->id)
            ->orderByDesc('id')->limit(20)->get()
            ->map(fn ($log) => AdminAuditLogger::format($log))->values()->all();

        return [
            'user' => AdminPresenter::user($user),
            'events' => $this->events->presentMany($events),
            'audit' => $audit,
        ];
    }

    /** @param array{first_name?: string, last_name?: string, email?: string} $data */
    public function update(User $admin, int $user_id, array $data): array
    {
        return DB::transaction(function () use ($admin, $user_id, $data) {
            $user = User::lockForUpdate()->find($user_id);
            if (!$user) {
                throw new AdminActionException('User not found', 404);
            }

            $before = AdminPresenter::userSnapshot($user);
            foreach (['first_name', 'last_name', 'email'] as $field) {
                if (array_key_exists($field, $data)) {
                    $user->{$field} = trim((string) $data[$field]);
                }
            }
            $after = AdminPresenter::userSnapshot($user);
            [$b, $a] = AdminAuditLogger::diff($before, $after);

            if ($a) {
                $user->save();
                $this->audit->record($admin, 'user.update', 'user', $user->id, $b, $a);
            }

            return AdminPresenter::user($this->find($user->id));
        });
    }

    /** active | disabled. Disabling also revokes every login token the user holds. */
    public function setStatus(User $admin, int $user_id, string $status): array
    {
        if ($admin->id === $user_id && $status === 'disabled') {
            throw new AdminActionException('You cannot disable your own account', 422);
        }

        return DB::transaction(function () use ($admin, $user_id, $status) {
            $user = User::lockForUpdate()->find($user_id);
            if (!$user) {
                throw new AdminActionException('User not found', 404);
            }

            $before = AdminPresenter::userStatus($user->status);
            $user->status = $status === 'disabled' ? StatusEnum::INACTIVE : StatusEnum::ACTIVE;
            $revoked = 0;

            if ($before !== $status) {
                $user->save();
                if ($status === 'disabled') {
                    $revoked = $user->tokens()->where('revoked', false)->update(['revoked' => true]);
                }
                $after = ['status' => $status] + ($status === 'disabled' ? ['tokens_revoked' => $revoked] : []);
                $this->audit->record($admin, $status === 'disabled' ? 'user.disable' : 'user.enable', 'user', $user->id, ['status' => $before], $after);
            }

            return AdminPresenter::user($this->find($user->id));
        });
    }

    /**
     * Creates a one-hour reset link (same table + page as "forgot password") and returns it to the admin.
     * The token is never written to the audit log.
     */
    public function passwordResetLink(User $admin, int $user_id, bool $send_email): array
    {
        $user = $this->find($user_id);
        if ((int) $user->status !== StatusEnum::ACTIVE) {
            throw new AdminActionException('Only active users can reset their password (the reset page refuses others)', 422);
        }

        // Same as UserService::forgotPassword: older pending links for this email stop working.
        UserResetPassword::where('email', $user->email)->where('status', StatusEnum::PENDING)->update(['status' => StatusEnum::INACTIVE]);

        $reset = UserResetPassword::create([
            'token' => TokenService::generate(),
            'email' => $user->email,
            'status' => StatusEnum::PENDING,
            'created_at' => now(),
        ]);

        $url = rtrim((string) config('app.client_url'), '/') . '/reset-password?token=' . $reset->token;
        $expires = now()->addMinutes((int) config('admin.reset_link_minutes', 60));

        $emailed = false;
        if ($send_email) {
            $emailed = (new MailService())->send($user->email, MailEnum::FORGOT_PASSWORD, [
                'first_name' => $user->first_name,
                'reset_url' => $url,
            ]);
        }

        LogService::init()->info(LogsEnum::FORGOT_PASSWORD_REQUEST, ['user_id' => $user->id, 'by_admin' => $admin->id]);
        $this->audit->record($admin, 'user.password_reset_link', 'user', $user->id, null, [
            'emailed' => $emailed,
            'expires_at' => $expires->toIso8601String(),
        ]);

        return [
            'url' => $url,
            'expires_at' => $expires->toIso8601String(),
            'emailed' => $emailed,
            'google_only' => $user->isGoogleOnly(),
            'facebook_only' => $user->isFacebookOnly(),
            'social_only' => $user->isSocialOnly(),
        ];
    }
}
