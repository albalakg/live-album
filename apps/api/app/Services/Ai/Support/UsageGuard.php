<?php

namespace App\Services\Ai\Support;

use App\Models\AiUsageLog;
use App\Services\Ai\AiFeature;
use App\Services\Ai\Exceptions\AiLimitExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Caps are per user and per calendar month (app timezone). Counted from ai_usage_logs, so a failed call that
 * still cost tokens counts. Checked BEFORE the model is called; the call that crosses a cap is the last allowed one.
 */
class UsageGuard
{
    public function assert(int $user_id, AiFeature $feature): void
    {
        $this->assertRate($user_id, $feature);

        $calls_cap = $feature->get('max_calls_per_month');
        $tokens_cap = $feature->get('max_tokens_per_month');
        $user_cap = config('ai.user_monthly_tokens');
        $start = now()->startOfMonth();

        if ($calls_cap !== null || $tokens_cap !== null) {
            $row = AiUsageLog::where('user_id', $user_id)->where('feature', $feature->name)->where('created_at', '>=', $start)
                ->selectRaw('COUNT(*) as calls, COALESCE(SUM(input_tokens + output_tokens), 0) as tokens')->first();

            if ($calls_cap !== null && (int) $row->calls >= (int) $calls_cap) {
                throw $this->exceeded('calls', $feature, (int) $row->calls, (int) $calls_cap);
            }
            if ($tokens_cap !== null && (int) $row->tokens >= (int) $tokens_cap) {
                throw $this->exceeded('tokens', $feature, (int) $row->tokens, (int) $tokens_cap);
            }
        }

        if ($user_cap !== null) {
            $total = (int) AiUsageLog::where('user_id', $user_id)->where('created_at', '>=', $start)->sum(DB::raw('input_tokens + output_tokens'));
            if ($total >= (int) $user_cap) {
                throw $this->exceeded('user_tokens', $feature, $total, (int) $user_cap);
            }
        }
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

    private function exceeded(string $limit, AiFeature $feature, int $used, int $cap): AiLimitExceededException
    {
        return new AiLimitExceededException('Monthly AI limit reached', [
            'limit'     => $limit,
            'feature'   => $feature->name,
            'used'      => $used,
            'cap'       => $cap,
            'resets_at' => now()->startOfMonth()->addMonth()->toIso8601String(),
        ]);
    }
}
