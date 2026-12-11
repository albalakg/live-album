<?php

/*
| AI layer (xAI Grok). One place for the provider, the model tiers, per-feature settings and the usage caps.
| How to add a feature: apps/api/docs/ai.md. The API key lives ONLY in XAI_API_KEY (server side, never sent to a client).
|
| Models are chosen by TIER, not hard-coded in features: change AI_MODEL_* (or one feature via AI_FEATURE_<NAME>_MODEL)
| in the env to switch models without a deploy of code.
*/

// Empty env value (KEY=) counts as "not set".
$int_env = function (string $key, ?int $default): ?int {
    $v = env($key);

    return $v === null || $v === '' ? $default : (int) $v;
};

$feature = function (string $name, array $defaults) use ($int_env): array {
    $key = 'AI_FEATURE_' . strtoupper($name) . '_';

    return array_merge($defaults, [
        // Hard override of the model for this feature (wins over the tier).
        'model' => env($key . 'MODEL') ?: null,
        'max_calls_per_month'  => $int_env($key . 'MAX_CALLS', $defaults['max_calls_per_month'] ?? null),
        'max_calls_per_day'    => $int_env($key . 'MAX_CALLS_PER_DAY', $defaults['max_calls_per_day'] ?? null),
        'max_tokens_per_month' => $int_env($key . 'MAX_TOKENS', $defaults['max_tokens_per_month'] ?? null),
    ]);
};

return [

    // Global kill switch. false = every feature refuses (503 ai_disabled).
    'enabled' => filter_var(env('AI_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    // xai = real calls to api.x.ai. fake = deterministic stub (tests / local work without a key).
    'provider' => env('AI_PROVIDER', 'xai'),

    'xai' => [
        'api_key'         => env('XAI_API_KEY'),
        'base_url'        => env('XAI_BASE_URL', 'https://api.x.ai/v1'),
        'timeout'         => (int) env('AI_TIMEOUT', 45),
        'connect_timeout' => (int) env('AI_CONNECT_TIMEOUT', 5),
        // Retries on 429 / 5xx / connection errors (exponential backoff with jitter; honours Retry-After).
        'retries'         => (int) env('AI_RETRIES', 2),
        'backoff_ms'      => (int) env('AI_BACKOFF_MS', 500),
        'max_backoff_ms'  => (int) env('AI_MAX_BACKOFF_MS', 8000),
        // false = xAI does not keep the conversation (privacy). Requests are stateless; tool loops resend the items.
        'store'           => filter_var(env('AI_STORE_RESPONSES', false), FILTER_VALIDATE_BOOLEAN),
    ],

    // Model tiers. Pick the cheapest tier that does the job well.
    'models' => [
        'fast'      => env('AI_MODEL_FAST', 'grok-4.20-0309-non-reasoning'),
        'reasoning' => env('AI_MODEL_REASONING', 'grok-4.20-0309-reasoning'),
        'strong'    => env('AI_MODEL_STRONG', 'grok-4.7'),
        'vision'    => env('AI_MODEL_VISION', 'grok-4.7'),
        // Images without long thinking. Live test on 3 hall plans (Dec 2026): grok-4.20 non-reasoning read every table and
        // fixture in ~5 s for ~$0.005; grok-4.7 took ~180 s and ~16k reasoning tokens (~$0.10) for the same plan.
        'vision_fast' => env('AI_MODEL_VISION_FAST', 'grok-4.20-0309-non-reasoning'),
    ],

    // USD per 1M tokens (https://docs.x.ai/docs/models). Used only when the API does not report a cost itself.
    // long_context: rates for requests whose prompt reaches `long_context_at` tokens. Unknown models use "default".
    'pricing' => [
        'grok-4.20-0309-non-reasoning' => ['input' => 1.25, 'cached' => 0.20, 'output' => 2.50, 'long_context_at' => 200000, 'long_context' => ['input' => 2.50, 'cached' => 0.40, 'output' => 5.00]],
        'grok-4.20-0309-reasoning'     => ['input' => 1.25, 'cached' => 0.20, 'output' => 2.50, 'long_context_at' => 200000, 'long_context' => ['input' => 2.50, 'cached' => 0.40, 'output' => 5.00]],
        'grok-4.3'                     => ['input' => 1.25, 'cached' => 0.20, 'output' => 2.50, 'long_context_at' => 200000, 'long_context' => ['input' => 2.50, 'cached' => 0.40, 'output' => 5.00]],
        'grok-4.5'                     => ['input' => 2.00, 'cached' => 0.30, 'output' => 6.00, 'long_context_at' => 200000, 'long_context' => ['input' => 4.00, 'cached' => 0.60, 'output' => 12.00]],
        'grok-4.6'                     => ['input' => 2.00, 'cached' => 0.50, 'output' => 6.00, 'long_context_at' => 200000, 'long_context' => ['input' => 4.00, 'cached' => 1.00, 'output' => 12.00]],
        'grok-4.7'                     => ['input' => 2.00, 'cached' => 0.50, 'output' => 6.00, 'long_context_at' => 200000, 'long_context' => ['input' => 4.00, 'cached' => 1.00, 'output' => 12.00]],
        'default'                      => ['input' => 2.00, 'cached' => 0.50, 'output' => 6.00],
    ],

    // Defaults every feature inherits.
    'defaults' => [
        'tier'                 => 'fast',
        'max_output_tokens'    => 1024,   // reasoning models spend part of this on thinking
        'temperature'          => 0,      // null = leave to the model (use null for reasoning tiers)
        'timeout'              => null,   // seconds; null = xai.timeout
        'retries'              => null,   // null = xai.retries
        'max_calls_per_month'  => null,   // per user, this feature. null = unlimited
        'max_calls_per_day'    => null,   // per user, this feature, calendar day (app timezone). null = unlimited
        // Optional per-plan caps: ['free' => [...caps], 'paid' => [...caps]]. The plan comes from the event in scope
        // (App\Services\Ai\Support\AiPlanResolver); anything unknown counts as free. Tier keys override the caps above.
        'tiers'                => null,
        'max_tokens_per_month' => null,   // per user, this feature (input + output)
        'calls_per_minute'     => 20,     // per user, this feature. null = unlimited
        'system'               => false,  // true = may run without a signed-in user (webhooks); logged to the event owner, no caps
        'tools'                => [],     // allowlist of tool names (see App\Providers tool registration)
        'enabled'              => true,
    ],

    // Subscriptions (orders.subscription_id) that count as a paid plan for per-plan AI caps. Default: Classic (2), Premium (3).
    'paid_subscriptions' => array_values(array_filter(array_map('intval', explode(',', (string) env('AI_PAID_SUBSCRIPTIONS', '2,3'))))),

    // Per-user ceiling across ALL features (user-initiated runs only). null = off.
    'user_monthly_tokens' => $int_env('AI_USER_MONTHLY_TOKENS', 3000000),

    'features' => [
        // Smart arrange (existing feature, runs through App\Services\Seating\Ai\AiSeatingProvider).
        // It has its own per-event quota (config/seating.php), so the monthly numbers are just a safety net.
        // Since seat-rules-v1 the model only turns the instructions + guest notes into rules (~3k in / ~1k out for 60 invitations,
        // ~5 s); code seats the guests. 16000 output tokens still leaves room for the legacy "direct" strategy.
        'seating_arrange' => $feature('seating_arrange', [
            'tier' => 'fast', 'max_output_tokens' => 16000, 'timeout' => 90, 'max_calls_per_month' => 200,
        ]),
        // Free-text instructions ("keep the exes apart") -> structured seating rules.
        'seating_constraints' => $feature('seating_constraints', [
            'tier' => 'fast', 'max_output_tokens' => 2000, 'max_calls_per_month' => 150,
        ]),
        // Hall drawing / photo -> tables on the canvas.
        // vision_fast by default (see models above). For very messy photos: AI_FEATURE_SEATING_LAYOUT_FROM_IMAGE_MODEL=grok-4.7
        // (and raise its timeout: it thinks for minutes).
        'seating_layout_from_image' => $feature('seating_layout_from_image', [
            'tier' => 'vision_fast', 'max_output_tokens' => 8000, 'temperature' => 0, 'timeout' => 60,
            'max_calls_per_month' => 30, 'calls_per_minute' => 4,
        ]),
        // In-app assistant that acts through allowlisted tools, as the signed-in user.
        'assistant' => $feature('assistant', [
            'tier' => 'fast', 'max_output_tokens' => 2000, 'temperature' => 0.2, 'timeout' => 60,
            'max_calls_per_month' => 300, 'max_tokens_per_month' => 1500000,
            'tools' => ['get_event_summary', 'get_seating_overview'],
        ]),
        // Event AI assistant ("ליאור · מפיקת האירוע שלך", App\Services\Assistant). Deterministic answers (insights, numeric fast
        // path) never reach this feature, so they never count. Caps per host by the plan of the event in scope.
        'event_assistant' => $feature('event_assistant', [
            'tier' => 'fast', 'max_output_tokens' => 900, 'temperature' => 0.2, 'timeout' => 45, 'retries' => 1,
            'calls_per_minute' => 8,
            'max_tokens_per_month' => 2000000,
            'enabled' => filter_var(env('AI_ASSISTANT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'tiers' => [
                'free' => [
                    'max_calls_per_day'   => $int_env('AI_ASSISTANT_FREE_PER_DAY', 25),
                    'max_calls_per_month' => $int_env('AI_ASSISTANT_FREE_PER_MONTH', 150),
                ],
                'paid' => [
                    'max_calls_per_day'   => $int_env('AI_ASSISTANT_PAID_PER_DAY', 100),
                    'max_calls_per_month' => $int_env('AI_ASSISTANT_PAID_PER_MONTH', 1000),
                ],
            ],
            'tools' => [
                // read
                'get_event_summary', 'get_seating_overview', 'lookup_guest', 'search_vendors', 'get_budget_breakdown', 'list_overdue_tasks',
                // write: always returned as a card; run only after the host confirms
                'add_guest', 'add_task', 'add_budget_item', 'draft_guest_message', 'save_vendor', 'open_seating_autotables',
            ],
        ]),
        // WhatsApp free-text reply parser (App\Services\Messaging\Ai\AiReplyClassifier). Runs from a webhook: no user,
        // no caps (the WhatsApp quota governs it), short timeout and no retries so a slow model never stalls the inbox.
        'guest_parser' => $feature('guest_parser', [
            'tier' => 'fast', 'max_output_tokens' => 400, 'timeout' => (int) env('WHATSAPP_AI_TIMEOUT', 8), 'retries' => 0,
            'system' => true, 'calls_per_minute' => null,
        ]),
        // Planned (future) features: config is ready, code comes later.
        'task_recommendations' => $feature('task_recommendations', [
            'tier' => 'fast', 'max_output_tokens' => 2500, 'max_calls_per_month' => 60,
        ]),
        // Vendors (App\Services\Vendors\VendorAiService): "why this vendor fits", 2-3 sentences from code-computed facts.
        // Cached a day per event+vendor+facts, so a host reopening a vendor page does not call again.
        'vendor_recommendations' => $feature('vendor_recommendations', [
            'tier' => 'fast', 'max_output_tokens' => 400, 'max_calls_per_month' => 300, 'timeout' => 20, 'retries' => 1,
        ]),
        // Vendors: free-text search -> filters JSON (code runs the query). Falls back to a Hebrew keyword parser.
        'vendor_search' => $feature('vendor_search', [
            'tier' => 'fast', 'max_output_tokens' => 300, 'max_calls_per_month' => 300, 'timeout' => 15, 'retries' => 1,
        ]),
    ],

    'agent' => [
        'max_steps'              => 6,
        'tool_output_max_chars'  => 12000,
    ],
];
