<?php

namespace App\Services\Assistant;

/**
 * Per-request scratchpad the assistant's read tools fill while the model runs (vendor cards to render, which
 * data sources were consulted). Bound as a scoped singleton, reset by AssistantService before each turn.
 */
class AssistantTurn
{
    /** @var array<int, array> vendor cards (VendorPresenter::card) */
    public array $vendors = [];

    /** @var string[] Hebrew labels of the data the answer used */
    public array $sources = [];

    public function reset(): void
    {
        $this->vendors = [];
        $this->sources = [];
    }

    public function source(string $label): void
    {
        if (!in_array($label, $this->sources, true)) {
            $this->sources[] = $label;
        }
    }
}
