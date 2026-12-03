<?php

namespace App\Services\Ai;

use App\Services\Ai\Drivers\FakeDriver;
use App\Services\Ai\Tools\AiToolRegistry;
use Illuminate\Support\Facades\Facade;

/**
 * @method static FeatureRunner feature(string $name)
 * @method static AiToolRegistry tools()
 * @method static FakeDriver fake()
 * @method static \App\Services\Ai\Contracts\AiClient client()
 * @method static bool isAvailable()
 * @method static bool hasLiveProvider()
 * @method static void useClient(?\App\Services\Ai\Contracts\AiClient $client)
 */
class Ai extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AiManager::class;
    }
}
