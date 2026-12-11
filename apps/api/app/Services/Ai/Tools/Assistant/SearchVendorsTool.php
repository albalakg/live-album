<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Services\Assistant\AssistantTurn;
use App\Services\Ai\Tools\AiToolContext;
use App\Services\Ai\Tools\EventTool;
use App\Services\Vendors\VendorAiService;
use App\Services\Vendors\VendorCatalogService;

/**
 * Vendor catalog search for the current event (deterministic: the Hebrew keyword parser + the catalog query, no extra
 * model call). The top 3 cards are also shown to the host as vendor cards.
 */
class SearchVendorsTool extends EventTool
{
    public function name(): string
    {
        return 'search_vendors';
    }

    public function description(): string
    {
        return 'Search the SnapShare vendor catalog for this event. query = what the host asked in Hebrew (e.g. "צלם בשרון"); max_price in ILS optional. Returns the top matches (they are shown to the host as cards).';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 120],
                'max_price' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000000],
            ],
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        $turn = app(AssistantTurn::class);
        $turn->source('ספקים');
        $cards = self::search((int) $ctx->event->id, (int) $ctx->user->id, (string) $args['query'], $args['max_price'] ?? null);
        $turn->vendors = $cards;

        return [
            'vendors' => array_map(fn ($c) => [
                'id' => $c['id'], 'name' => $c['name'], 'category' => $c['category']['name'] ?? null, 'city' => $c['city'] ?? null,
                'price_from' => $c['price_from'] ?? null, 'rating' => $c['rating'] ?? null, 'busy' => (bool) ($c['busy'] ?? false),
            ], $cards),
        ];
    }

    /** @return array<int, array> up to 3 vendor cards */
    public static function search(int $event_id, int $user_id, string $query, ?int $max_price = null): array
    {
        $f = (new VendorAiService())->rules($query);
        if ($max_price) {
            $f['max_price'] = $max_price;
        }
        $f['per_page'] = 6;
        $f['hide_busy'] = true;
        $res = (new VendorCatalogService())->catalog($event_id, $user_id, $f);

        return array_slice(array_values((array) ($res['vendors'] ?? [])), 0, 3);
    }
}
