<?php

namespace App\Services\Budget;

use App\Models\Event;
use App\Models\EventBudgetExpense;
use App\Models\EventBudgetPayment;
use App\Models\EventTask;
use App\Services\Tasks\EventTaskService;
use Carbon\Carbon;

class BudgetPaymentTaskSync
{
    public function __construct(private ?EventTaskService $tasks = null)
    {
        $this->tasks ??= new EventTaskService();
    }

    public function sync(Event $event, EventBudgetExpense $expense, EventBudgetPayment $payment, int $actorUserId): void
    {
        if (!$payment->due_date) {
            return;
        }

        $title = mb_substr('תשלום: ' . $expense->title . ' · ' . $payment->label, 0, 255);
        $ownerId = (int) ($event->user_id ?: $actorUserId);
        $pin = Carbon::parse($payment->due_date)->toDateString();
        $status = $payment->isPaid() ? EventTask::STATUS_DONE : EventTask::STATUS_TODO;
        $notes = 'נוצר מתשלום תקציב #' . $payment->id;

        if ($payment->task_id) {
            $this->tasks->update($event->id, (int) $payment->task_id, $actorUserId, [
                'title' => $title,
                'category' => 'plan',
                'owner_user_id' => $ownerId,
                'pinned_due_date' => $pin,
                'offset_value' => 0,
                'offset_unit' => 'day',
                'offset_dir' => 'on',
                'status' => $status,
                'est_cost' => $payment->amount,
                'notes' => $notes,
                'source' => EventTask::SOURCE_MANUAL,
            ]);

            return;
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
            'notes' => $notes,
            'source' => EventTask::SOURCE_MANUAL,
            'priority' => 'high',
        ]);

        $payment->task_id = (int) $created['id'];
        $payment->save();
    }

    public function markPaid(Event $event, EventBudgetPayment $payment, int $actorUserId): void
    {
        if ($payment->task_id) {
            $this->tasks->setStatus($event->id, (int) $payment->task_id, $actorUserId, EventTask::STATUS_DONE);
        }
    }

    public function markUnpaid(Event $event, EventBudgetPayment $payment, int $actorUserId): void
    {
        if ($payment->task_id) {
            $this->tasks->setStatus($event->id, (int) $payment->task_id, $actorUserId, EventTask::STATUS_TODO);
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
