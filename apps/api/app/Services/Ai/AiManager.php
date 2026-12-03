<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\AiClient;
use App\Services\Ai\Drivers\FakeDriver;
use App\Services\Ai\Drivers\XaiDriver;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use App\Services\Ai\Tools\AiToolRegistry;

/** Entry point (facade: App\Services\Ai\Ai). See apps/api/docs/ai.md. */
class AiManager
{
    private ?AiClient $override = null;

    private ?FakeDriver $fake = null;

    public function __construct(private AiToolRegistry $registry)
    {
    }

    /** Ai::feature('seating_constraints')->forUser($user)->forEvent($event)->json($schema, $messages) */
    public function feature(string $name): FeatureRunner
    {
        $feature = AiFeature::fromConfig($name);
        if (!$feature) {
            throw new AiNotConfiguredException('Unknown AI feature', 'ai_unknown_feature');
        }

        return new FeatureRunner($this, $feature);
    }

    public function tools(): AiToolRegistry
    {
        return $this->registry;
    }

    public function client(): AiClient
    {
        if ($this->override) {
            return $this->override;
        }

        return match ((string) config('ai.provider', 'xai')) {
            'xai'   => new XaiDriver((array) config('ai.xai', [])),
            'fake'  => $this->fake ??= new FakeDriver(),
            default => throw new AiNotConfiguredException('Unknown AI provider', 'ai_not_configured'),
        };
    }

    /** Use this client instead of the configured one (tests). null resets. */
    public function useClient(?AiClient $client): void
    {
        $this->override = $client;
    }

    /** Switch to the FakeDriver and return it so the test can push() answers and inspect requests. */
    public function fake(): FakeDriver
    {
        $this->fake = new FakeDriver();
        $this->override = $this->fake;

        return $this->fake;
    }

    /** AI can run: switched on, and either the fake driver or a real provider with a key. */
    public function isAvailable(): bool
    {
        return (bool) config('ai.enabled') && ($this->override !== null || config('ai.provider') === 'fake' || $this->hasLiveProvider());
    }

    /** A real xAI key is configured (what "auto" provider selection of legacy features looks at). */
    public function hasLiveProvider(): bool
    {
        return (bool) config('ai.enabled') && config('ai.provider') === 'xai' && (string) config('ai.xai.api_key', '') !== '';
    }
}
