<?php

namespace App\Services\Ai;

/** Resolved settings of one feature (config ai.defaults + ai.features.<name>). */
final class AiFeature
{
    public function __construct(public readonly string $name, private array $cfg)
    {
    }

    public static function fromConfig(string $name): ?self
    {
        $features = (array) config('ai.features', []);
        if (!isset($features[$name])) {
            return null;
        }
        // A key present in the feature wins, even when null (null temperature = "leave to the model").
        $cfg = array_merge((array) config('ai.defaults', []), $features[$name]);

        return new self($name, $cfg);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->cfg[$key] ?? $default;
    }

    public function enabled(): bool
    {
        return (bool) ($this->cfg['enabled'] ?? true);
    }

    public function tier(): string
    {
        return (string) ($this->cfg['tier'] ?? 'fast');
    }

    /** Env/feature override > tier model. */
    public function model(?string $tier = null): string
    {
        if (!$tier && !empty($this->cfg['model'])) {
            return (string) $this->cfg['model'];
        }
        $models = (array) config('ai.models', []);

        return (string) ($models[$tier ?? $this->tier()] ?? $models['fast'] ?? 'grok-4.20-0309-non-reasoning');
    }

    public function hasModelOverride(): bool
    {
        return !empty($this->cfg['model']);
    }

    public function systemAllowed(): bool
    {
        return (bool) ($this->cfg['system'] ?? false);
    }

    /** @return string[] */
    public function tools(): array
    {
        return array_values((array) ($this->cfg['tools'] ?? []));
    }
}
