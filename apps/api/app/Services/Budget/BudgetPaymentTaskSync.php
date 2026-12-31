<?php

namespace App\Services\Budget;

use App\Models\Event;
use App\Models\EventBudgetExpense;
use App\Models\EventBudgetPayment;
use App\Models\EventTask;
use App\Models\EventVendor;
use App\Services\Tasks\EventTaskService;
use Carbon\Carbon;

class BudgetPaymentTaskSync
{
    /** Prevents infinite recursion during two-way payment <-> task sync. */
    public static bool $syncing = false;

    public function __construct(private ?EventTaskService $tasks = null)
    {
        $this->tasks ??= new EventTaskService();
    }

    public function sync(Event $event, EventBudgetExpense $expense, EventBudgetPayment $payment, int $actorUserId): void
    {
        if (self::$syncing) {
            return;
        }

        // If due_date was cleared on an existing linked payment, detach the task instead of leaving a stale link.
        if (!$payment->due_date) {
            if ($payment->task_id) {
                $payment->task_id = null;
                $payment->save();
            }
            return;
        }

        $ev = EventVendor::where('event_id', $event->id)
            ->where('budget_expense_id', $expense->id)
            ->with('vendor:id,name')
            ->first();

        $vendorName = $ev ? $ev->displayName() : ($expense->vendor_name ?: null);
        $title = mb_substr('תשלום: ' . $expense->title . ' · ' . $payment->label, 0, 255);
        $ownerId = (int) ($event->user_id ?: $actorUserId);
        $pin = Carbon::parse($payment->due_date)->toDateString();
        $status = $payment->isPaid() ? EventTask::STATUS_DONE : EventTask::STATUS_TODO;

        self::$syncing = true;
        try {
            if ($payment->task_id) {
                $existing = EventTask::where('event_id', $event->id)->where('id', (int) $payment->task_id)->first();
                if ($existing) {
                    // Never overwrite user-edited notes, owner, category, priority, or checklist.
                    $patch = [
                        'pinned_due_date' => $pin,
                        'status' => $status,
                        'est_cost' => $payment->amount,
                        'event_vendor_id' => $ev?->id,
                        'vendor_name' => $vendorName,
                        'vendor_link_state' => $ev ? EventTask::LINK_LINKED : ($vendorName ? EventTask::LINK_FREE : null),
                    ];
                    if (str_starts_with((string) $existing->title, 'תשלום:')) {
                        $patch['title'] = $title;
                    }
                    $this->tasks->update($event->id, (int) $payment->task_id, $actorUserId, $patch);
                    return;
                }
            }

            $created = $this->tasks->create($event->id, $actorUserId, [
                'title' => $title,
                'category' => 'plan',
                'owner_user_id' => $ownerId,
                'pinned_due_date' => $pin,
                'offset_value' => 0,
                'offset_unit' => 'day',
                'offset_dir' => 'on',
                'status' => $status,
                'est_cost' => $payment->amount,
                'event_vendor_id' => $ev?->id,
                'vendor_name' => $vendorName,
                'vendor_link_state' => $ev ? EventTask::LINK_LINKED : ($vendorName ? EventTask::LINK_FREE : null),
                'notes' => 'נוצר מתשלום תקציב #' . $payment->id,
                'source' => EventTask::SOURCE_MANUAL,
                'priority' => 'high',
            ]);

            $payment->task_id = (int) $created['id'];
            $payment->save();
        } finally {
            self::$syncing = false;
        }
    }

    /** Syncs task edits (due date, amount, completion) back to the linked budget payment. */
    public function syncFromTask(EventTask $task, array $changedFields): void
    {
        if (self::$syncing) {
            return;
        }

        $payment = EventBudgetPayment::where('task_id', $task->id)->first();
        if (!$payment) {
            return;
        }

        self::$syncing = true;
        try {
            $dirty = false;
            if (array_key_exists('due_date', $changedFields) && $task->due_date) {
                $newDate = $task->due_date->toDateString();
                if ($payment->due_date?->toDateString() !== $newDate) {
                    $payment->due_date = $newDate;
                    $dirty = true;
                }
            }
            if (array_key_exists('est_cost', $changedFields) && $task->est_cost !== null) {
                if ((int) $payment->amount !== (int) $task->est_cost) {
                    $payment->amount = (int) $task->est_cost;
                    $dirty = true;
                }
            }
            if (array_key_exists('status', $changedFields)) {
                $shouldBePaid = $task->status === EventTask::STATUS_DONE;
                if ($shouldBePaid && !$payment->isPaid()) {
                    $payment->paid_at = Carbon::today()->toDateString();
                    $dirty = true;
                } elseif (!$shouldBePaid && $payment->isPaid()) {
                    $payment->paid_at = null;
                    $dirty = true;
                }
            }
            if ($dirty) {
                $payment->save();
            }
        } finally {
            self::$syncing = false;
        }
    }

    public function markPaid(Event $event, EventBudgetPayment $payment, int $actorUserId): void
    {
        if ($payment->task_id && !self::$syncing) {
            self::$syncing = true;
            try {
                $this->tasks->setStatus($event->id, (int) $payment->task_id, $actorUserId, EventTask::STATUS_DONE);
            } finally {
                self::$syncing = false;
            }
        }
    }

    public function markUnpaid(Event $event, EventBudgetPayment $payment, int $actorUserId): void
    {
        if ($payment->task_id && !self::$syncing) {
            self::$syncing = true;
            try {
                $this->tasks->setStatus($event->id, (int) $payment->task_id, $actorUserId, EventTask::STATUS_TODO);
            } finally {
                self::$syncing = false;
            }
        }
    }

    public function destroyLinkedTask(Event $event, EventBudgetPayment $payment, int $actorUserId): void
    {
        if (!$payment->task_id) {
            return;
        }
        $taskId = (int) $payment->task_id;
        $payment->task_id = null;
        $payment->save();
        try {
            $this->tasks->delete($event->id, $taskId, $actorUserId);
        } catch (\Throwable) {
            // Task may already be gone
        }
    }
}
