<?php

namespace App\Services\Tasks;

use Carbon\Carbon;

/** Relative due dates: day / week / month before|on|after event date (month end-clamp). */
class TaskDueDateService
{
    public function compute(
        Carbon|string $eventDate,
        int $offsetValue,
        string $offsetUnit,
        string $offsetDir,
        ?Carbon $pinnedDueDate = null,
    ): Carbon {
        if ($pinnedDueDate) {
            return $pinnedDueDate->copy()->startOfDay();
        }

        $base = Carbon::parse($eventDate)->startOfDay();
        if ($offsetDir === 'on' || $offsetValue <= 0) {
            return $base;
        }

        $sign = $offsetDir === 'before' ? -1 : 1;
        $n = $sign * $offsetValue;

        return match ($offsetUnit) {
            'month' => $this->addMonthsClamped($base, $n),
            'week' => $base->copy()->addDays($n * 7),
            default => $base->copy()->addDays($n),
        };
    }

    public function parseOffsetCode(string $code): array
    {
        if ($code === '0') {
            return ['offset_value' => 0, 'offset_unit' => 'day', 'offset_dir' => 'on'];
        }
        if (!preg_match('/^([+-])(\d+)([dwm])$/', $code, $m)) {
            return ['offset_value' => 0, 'offset_unit' => 'day', 'offset_dir' => 'on'];
        }

        return [
            'offset_value' => (int) $m[2],
            'offset_unit' => ['d' => 'day', 'w' => 'week', 'm' => 'month'][$m[3]],
            'offset_dir' => $m[1] === '-' ? 'before' : 'after',
        ];
    }

    public function relativeLabel(int $value, string $unit, string $dir): string
    {
        if ($dir === 'on' || $value <= 0) {
            return 'ביום האירוע';
        }
        $when = $dir === 'before' ? 'לפני' : 'אחרי';
        $sing = ['day' => 'יום', 'week' => 'שבוע', 'month' => 'חודש'];
        $dual = ['day' => 'יומיים', 'week' => 'שבועיים', 'month' => 'חודשיים'];
        $plural = ['day' => 'ימים', 'week' => 'שבועות', 'month' => 'חודשים'];
        $u = $unit === 'week' || $unit === 'month' ? $unit : 'day';
        if ($value === 1) {
            return ($sing[$u] ?? 'יום') . ' ' . $when;
        }
        if ($value === 2) {
            return ($dual[$u] ?? 'יומיים') . ' ' . $when;
        }

        return $value . ' ' . ($plural[$u] ?? 'ימים') . ' ' . $when;
    }

    private function addMonthsClamped(Carbon $base, int $months): Carbon
    {
        $day = $base->day;
        $d = $base->copy()->startOfMonth()->addMonthsNoOverflow($months);
        $max = $d->daysInMonth;
        $d->day(min($day, $max));

        return $d->startOfDay();
    }
}
