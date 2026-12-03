# AI layer (xAI Grok)

One place for every model call in the API: `App\Services\Ai`. Provider: xAI Grok through the Responses API.
Settings: `config/ai.php`. Key: `XAI_API_KEY` in the server `.env` (never in the browser, never committed, no endpoint returns it).

## Add a feature in 4 steps

1. **Config** - add it to `features` in `config/ai.php`:
   ```php
   'trivia_ideas' => $feature('trivia_ideas', ['tier' => 'fast', 'max_output_tokens' => 1500, 'max_calls_per_month' => 40]),
   ```
   `tier`: `fast` | `reasoning` | `strong` | `vision`. Env override without a deploy: `AI_FEATURE_TRIVIA_IDEAS_MODEL`, `_MAX_CALLS`, `_MAX_TOKENS`.
2. **Call it** from a service (the controller passes the signed-in user):
   ```php
   use App\Services\Ai\Ai;
   use App\Services\Ai\Data\AiMessage;

   $result = Ai::feature('trivia_ideas')
       ->forUser($user)->forEvent($event)             // checks the user may use this event, applies caps, logs usage
       ->json($schema, [
           AiMessage::system(TriviaPrompt::system()),  // static text first = prompt-cache hits
           AiMessage::user(json_encode($data)),        // per-request data last
       ]);
   $result->data;      // validated array (matches $schema, or AiInvalidOutputException)
   $result->cost_usd;  // $result->usage->input_tokens / output_tokens / cached_tokens
   ```
   Other entry points: `->text($messages)`, `->json(null, $messages)` (any JSON object, validate yourself),
   `->agent($messages)` (tool loop), `->model('grok-4.7')` (one-off model), `->cacheKey($conversationId)`.
3. **Images** (vision tier is picked automatically when a message has an image):
   ```php
   AiMessage::userWithImages('Find the tables', [AiImage::fromPath($file)])   // or fromUrl('https://...'), fromBase64($b64, 'image/png')
   ```
4. **Errors** - everything thrown extends `AiException` (which extends `SeatingHttpException`, so `respond()` in the
   controllers already turns it into JSON with the right status): `AiLimitExceededException` 429 (`data.limit` =
   `calls|tokens|user_tokens|rate`, `data.resets_at` / `Retry-After`), `AiAuthorizationException` 403, `AiProviderException`
   502/503 (generic message, upstream body is never exposed), `AiInvalidOutputException` 502, `AiNotConfiguredException` 503.
   Fall back gracefully where it makes sense (the WhatsApp reply classifier falls back to the Hebrew rules).

## Choosing a model

| tier | default | use for |
|---|---|---|
| `fast` | `grok-4.20-0309-non-reasoning` | the default: extraction, rules, recommendations, chat, simple tool use |
| `reasoning` | `grok-4.20-0309-reasoning` | hard constraint problems. Same price per token but it *thinks*: a trivial prompt used ~1,100 output tokens and 8 s |
| `strong` | `grok-4.7` | long multi-step assistant runs, difficult reasoning |
| `vision` | `grok-4.7` | hard images. Used automatically when a message contains an image and the feature's tier cannot see |
| `vision_fast` | `grok-4.20-0309-non-reasoning` | images that need reading, not thinking (hall plans: ~5 s, ~$0.005 vs ~180 s, ~$0.10 on 4.7) |

Reasoning tokens are billed as output - leave headroom in `max_output_tokens`. All four tiers accepted `temperature` in live checks (set it to `null` to leave it to the model).
Change models in `.env` (`AI_MODEL_*`), not in code.

## Caps and cost (per user)

* `max_calls_per_month` / `max_tokens_per_month` per feature, `calls_per_minute` (default 20), and `ai.user_monthly_tokens` across all features (default 3M).
  Counted from `ai_usage_logs` for the current month; checked *before* the model call. `null` = unlimited.
* Every run writes one row to `ai_usage_logs`: user, event, feature, tier, model, input/cached/output/reasoning tokens, cost (the provider's own figure when
  it reports one, else `config('ai.pricing')`), latency, steps, status, error code. **No prompts and no answers are stored.**
  Requests are sent with `store=false`, so xAI does not keep the conversation either.
* Webhook features (`'system' => true`, e.g. `guest_parser`) run with `->asSystem()`, are logged to the event owner and have no caps.
* Cost report: `SELECT feature, COUNT(*), SUM(cost_usd) FROM ai_usage_logs WHERE created_at >= '2026-12-01' GROUP BY feature;`

## Tools (assistant / MCP-style actions)

A model can only act through `AiToolRegistry`. A tool runs when it is registered (`AppServiceProvider`), on the feature's `tools` allowlist,
its arguments pass the tool's JSON schema, and `authorize()` passes for **the signed-in user** (`EventTool` reuses
`EventService::assertEventAccess`: owner of an active event, or admin). The event comes from `->forEvent()`, never from model arguments.

```php
class RenameEventTool extends EventTool {            // App\Services\Ai\Tools\EventTool
    public function name(): string { return 'rename_event'; }
    public function description(): string { return 'Rename the current event'; }
    public function parameters(): array { return ['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'maxLength' => 80]], 'required' => ['name'], 'additionalProperties' => false]; }
    public function requiresConfirmation(): bool { return true; }       // changes data -> never runs on the model's say-so
    public function handle(AiToolContext $ctx, array $args): array { /* call the SAME service the REST endpoint uses */ }
}
```
Register it, add the name to `ai.features.assistant.tools`, then `Ai::feature('assistant')->forUser($u)->forEvent($e)->agent($messages)`.
A `requiresConfirmation` tool is **not executed**: the result has `needsConfirmation()` and `pending` (tool + arguments). Show the user a confirm button; when
they accept, call `Ai::tools()->execute($name, $args, new AiToolContext($user, $event, 'assistant'), $allowlist, confirmed: true)` (it re-checks everything).
Examples shipped: `get_event_summary`, `get_seating_overview` (read-only, counts only, no guest names/phones).

## Features already on the layer

* `seating_arrange` - `Seating\Ai\AiSeatingProvider` (smart arrange). Same prompt, same validation/repair as before.
* `guest_parser` - `Messaging\Ai\AiReplyClassifier` (WhatsApp free-text replies). Same prompt and `sanitize()`; 8 s timeout, no retries, falls back to rules.
* Provider selection (`SEATING_AI_PROVIDER`, `WHATSAPP_AI_PROVIDER`): `auto` = the AI layer when `XAI_API_KEY` is set, else the legacy OpenAI provider if its key exists, else mock/rules. `ai` forces the layer, `openai` the legacy one.

## Local setup and checks

```
# apps/api/.env
XAI_API_KEY=...            # the only secret; see .env.example for the other (optional) keys
php artisan migrate        # creates ai_usage_logs
php artisan ai:ping                       # tiny real call: model, tokens, cost (no DB, never prints the key)
php artisan ai:ping --mode=vision --tier=vision    # also: --mode=tool, --tier=reasoning|strong
php artisan config:clear   # after changing .env on a server that cached config
```
Tests never reach the network: `phpunit.xml` forces `AI_PROVIDER=fake` and an empty key. In a test: `$fake = Ai::fake(); $fake->push(['rules' => []]);`
(array = JSON answer, string = text, `['tool' => 'name', 'args' => [...]]` = tool call, an exception = failure) and inspect `$fake->requests`.
With `AI_PROVIDER=fake` and no queued answer the driver returns a minimal valid object for the schema, so UI work does not need a key.
