<?php

/*
| Event AI assistant ("ליאור · מפיקת האירוע שלך"). Model, caps and the tool allowlist live in config/ai.php
| (features.event_assistant); this file holds the chat behaviour.
*/

return [
    // Chat turns (user + assistant pairs) sent to the model verbatim; older turns are folded into a short summary.
    'window_turns' => (int) env('ASSISTANT_WINDOW_TURNS', 7),

    // Event snapshot (counts only, no guest names / phones) cache in seconds. Writes through the assistant forget it.
    'snapshot_ttl' => (int) env('ASSISTANT_SNAPSHOT_TTL', 300),

    // Insight cards shown on a fresh chat.
    'max_insights' => 4,

    // Threads with no message for this many days are deleted by `php artisan assistant:prune` (scheduled daily).
    'retention_days' => (int) env('ASSISTANT_RETENTION_DAYS', 90),

    // Max characters of one host message.
    'max_message_chars' => 1000,
];
