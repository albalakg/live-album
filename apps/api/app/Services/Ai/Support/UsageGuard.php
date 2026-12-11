<?php

namespace App\Services\Ai\Support;

use App\Models\AiUsageLog;
use App\Services\Ai\AiFeature;
use App\Services\Ai\Exceptions\AiLimitExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Caps are per user, per feature, per calendar day / month (app timezone). Counted from ai_usage_logs, so a failed
 * call that still cost tokens counts. Checked BEFORE the model is called; the call that crosses a cap is the last allowed.
 * A feature with `tiers` gets the caps of the plan of the event in scope (AiPlanResolver: free unless proven paid).
 */
class UsageGuard
{
    public function assert(int $user_id, AiFeature $feature, ?int $event_id = null): void
    {
        $this->assertRate($user_id, $feature);

        $caps = $this->limits($feature, $event_id);
        $calls_cap = $caps['max_calls_per_month'];
        $day_cap = $caps['max_calls_per_day'];
        $tokens_cap = $caps['max_tokens_per_month'];
        $user_cap = config('ai.user_monthly_tokens');
        $start = now()->startOfMonth();

        if ($day_cap !== null) {
            $today = $this->calls($user_id, $feature, now()->startOfDay());
            if ($today >= (int) $day_cap) {
                throw $this->exceeded('calls_day', $feature, $today, (int) $day_cap, $caps['tier'], now()->startOfDay()->addDay()->toIso8601String());
            }
        }

        if ($calls_cap !== null || $tokens_cap !== null) {
            $row = AiUsageLog::where('user_id', $user_id)->where('feature', $feature->name)->where('created_at', '>=', $start)
                ->selectRaw('COUNT(*) as calls, COALESCE(SUM(input_tokens + output_tokens), 0) as tokens')->first();

            if ($calls_cap !== null && (int) $row->calls >= (int) $calls_cap) {
                throw $this->exceeded('calls', $feature, (int) $row->calls, (int) $calls_cap, $caps['tier']);
            }
            if ($tokens_cap !== null && (int) $row->tokens >= (int) $tokens_cap) {
                throw $this->exceeded('tokens', $feature, (int) $row->tokens, (int) $tokens_cap, $caps['tier']);
            }
        }

        if ($user_cap !== null) {
            $total = (int) AiUsageLog::where('user_id', $user_id)->where('created_at', '>=', $start)->sum(DB::raw('input_tokens + output_tokens'));
            if ($total >= (int) $user_cap) {
                throw $this->exceeded('user_tokens', $feature, $total, (int) $user_cap, $caps['tier']);
            }
        }
    }

    /**
     * Effective caps for this feature (+ the event's plan when the feature has tiers).
     *
     * @return array{tier: ?string, max_calls_per_day: ?int, max_calls_per_month: ?int, max_tokens_per_month: ?int}
     */
    public function limits(AiFeature $feature, ?int $event_id = null): array
    {
        $caps = [
            'tier'                 => null,
            'max_calls_per_day'    => $feature->get('max_calls_per_day'),
            'max_calls_per_month'  => $feature->get('max_calls_per_month'),
            'max_tokens_per_month' => $feature->get('max_tokens_per_month'),
        ];
        $tiers = $feature->get('tiers');
        if (is_array($tiers) && $tiers) {
            $tier = app(AiPlanResolver::class)->tier($event_id);
            $tier = isset($tiers[$tier]) ? $tier : AiPlanResolver::FREE;
            $caps['tier'] = $tier;
            foreach ((array) ($tiers[$tier] ?? []) as $k => $v) {
                if (array_key_exists($k, $caps) && $k !== 'tier') {
                    $caps[$k] = $v;
                }
            }
        }

        return $caps;
    }

    /** What the host has used of this feature (for the quota badge). Never throws, never counts. */
    public function usage(int $user_id, AiFeature $feature, ?int $event_id = null): array
    {
        $caps = $this->limits($feature, $event_id);

        return [
            'tier'          => $caps['tier'],
            'used_today'    => $this->calls($user_id, $feature, now()->startOfDay()),
            'limit_day'     => $caps['max_calls_per_day'] !== null ? (int) $caps['max_calls_per_day'] : null,
            'used_month'    => $this->calls($user_id, $feature, now()->startOfMonth()),
            'limit_month'   => $caps['max_calls_per_month'] !== null ? (int) $caps['max_calls_per_month'] : null,
            'resets_day_at' => now()->startOfDay()->addDay()->toIso8601String(),
        ];
    }

    /** Answered calls (daily cap + quota badge). A provider failure is not charged to the host's quota. */
    private function calls(int $user_id, AiFeature $feature, $since): int
    {
        return (int) AiUsageLog::where('user_id', $user_id)->where('feature', $feature->name)->where('created_at', '>=', $since)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'error'))
            ->count();
    }

    private function assertRate(int $user_id, AiFeature $feature): void
    {
        $max = $feature->get('calls_per_minute');
        if ($max === null) {
            return;
        }
        $key = 'ai:' . $feature->name . ':' . $user_id;
        if (RateLimiter::tooManyAttempts($key, (int) $max)) {
            $wait = RateLimiter::availableIn($key);
            throw new AiLimitExceededException('Too many AI requests, try again in a moment', [
                'limit' => 'rate', 'feature' => $feature->name, 'cap' => (int) $max, 'retry_after' => $wait,
            ]);
        }
        RateLimiter::hit($key, 60);
    }

    private function exceeded(string $limit, AiFeature $feature, int $used, int $cap, ?string $tier = null, ?string $resets_at = null): AiLimitExceededException
    {
        $data = [
            'limit'     => $limit,
            'feature'   => $feature->name,
            'used'      => $used,
            'cap'       => $cap,
            'resets_at' => $resets_at ?? now()->startOfMonth()->addMonth()->toIso8601String(),
        ];
        if ($tier !== null) {
            $data['tier'] = $tier;
        }

        return new AiLimitExceededException($limit === 'calls_day' ? 'Daily AI limit reached' : 'Monthly AI limit reached', $data);
    }
}
