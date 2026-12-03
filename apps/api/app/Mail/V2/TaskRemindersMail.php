<?php

namespace App\Mail\V2;

class TaskRemindersMail extends SnapMail
{
    public function mailSubject(): string
    {
        $n = (int) ($this->mail_data['count'] ?? 0);
        $name = (string) ($this->mail_data['event_name'] ?? 'האירוע');

        return $n === 1
            ? "תזכורת משימה · {$name}"
            : "{$n} משימות ממתינות · {$name}";
    }

    protected function viewName(): string
    {
        return 'taskReminders';
    }
}
