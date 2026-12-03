<?php

namespace App\Console\Commands;

use App\Models\EventTask;
use App\Models\User;
use App\Services\Enums\MailEnum;
use App\Services\Helpers\LogService;
use App\Services\Helpers\MailService;
use Carbon\Carbon;
use Exception;
use Illuminate\Console\Command;
class SendTaskReminders extends Command
{
    protected $signature = 'tasks:send-reminders';

    protected $description = 'Email digests for open event tasks due soon or overdue';

    public function handle(): int
    {
        $mail = new MailService();
        $today = Carbon::today();
        $sent = 0;

        // Candidate open tasks: due today-or-earlier (overdue / due today) or within reminder_days
        $tasks = EventTask::query()
            ->with(['event.user:id,first_name,email', 'owner:id,first_name,email'])
            ->where('status', '!=', EventTask::STATUS_DONE)
            ->whereNotNull('due_date')
            ->where(function ($q) use ($today) {
                $q->whereDate('due_date', '<=', $today)
                    ->orWhereRaw('DATE(due_date) <= DATE_ADD(?, INTERVAL reminder_days DAY)', [$today->toDateString()]);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('last_reminded_on')
                    ->orWhereDate('last_reminded_on', '<', $today);
            })
            ->orderBy('event_id')
            ->get()
            ->filter(function (EventTask $t) use ($today) {
                if (!$t->due_date) {
                    return false;
                }
                $daysUntil = $today->diffInDays($t->due_date, false);
                // overdue or due today => remind; or daysUntil <= reminder_days
                return $daysUntil <= (int) $t->reminder_days;
            });

        $groups = $tasks->groupBy(function (EventTask $t) {
            $uid = $t->owner_user_id ?: $t->event?->user_id;

            return ($uid ?: 0) . ':' . $t->event_id;
        });

        foreach ($groups as $group) {
            /** @var \Illuminate\Support\Collection<int,EventTask> $group */
            $first = $group->first();
            $event = $first->event;
            if (!$event) {
                continue;
            }

            $user = $first->owner_user_id
                ? ($first->owner ?: User::find($first->owner_user_id))
                : $event->user;
            if (!$user || empty($user->email)) {
                continue;
            }

            $rows = $group->map(fn (EventTask $t) => [
                'title' => $t->title,
                'due_date' => $t->due_date?->format('d.m.Y'),
                'is_late' => $t->isLate(),
            ])->values()->all();

            $lateCount = $group->filter(fn (EventTask $t) => $t->isLate())->count();
            $tasksUrl = rtrim((string) config('app.client_url'), '/') . '/event/tasks';

            try {
                $mail->send($user->email, MailEnum::TASK_REMINDERS, [
                    'first_name' => $user->first_name,
                    'event_name' => $event->name,
                    'count' => count($rows),
                    'late_count' => $lateCount,
                    'tasks' => $rows,
                    'tasks_url' => $tasksUrl,
                ]);

                EventTask::whereIn('id', $group->pluck('id'))->update([
                    'last_reminded_on' => $today->toDateString(),
                ]);
                $sent++;
            } catch (Exception $ex) {
                LogService::init()->error($ex, [
                    'event_id' => $event->id,
                    'method' => 'tasks:send-reminders',
                ]);
            }
        }

        $this->info("Sent {$sent} task reminder digests");

        return self::SUCCESS;
    }
}
