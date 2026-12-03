<?php

/*
| Internal admin app (apps/admin). Access = users.role_id = RoleEnum::ADMIN_ID (10), enforced by the `admin` middleware.
*/

return [
    // Events the admin API must never change (Gal: never touch event 6). Comma-separated ids.
    'protected_event_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('ADMIN_PROTECTED_EVENT_IDS', '6'))))),

    // Requests per minute per admin on /api/admin/*.
    'rate_limit_per_minute' => (int) env('ADMIN_RATE_LIMIT_PER_MINUTE', 120),

    // Lifetime of a password reset link created by an admin (matches UserService::resetPassword, which accepts 1 hour).
    'reset_link_minutes' => 60,
];
