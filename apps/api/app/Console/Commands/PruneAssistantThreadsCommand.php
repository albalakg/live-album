<?php

namespace App\Console\Commands;

use App\Services\Assistant\AssistantService;
use Illuminate\Console\Command;

class PruneAssistantThreadsCommand extends Command
{
    protected $signature = 'assistant:prune';

    protected $description = 'Delete event assistant chats with no activity for config(assistant.retention_days) days';

    public function handle(): int
    {
        $this->info('Pruned ' . AssistantService::prune() . ' assistant threads');

        return self::SUCCESS;
    }
}
