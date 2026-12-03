<?php

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\AiResponse;

interface AiClient
{
    /** Driver name for logs: xai | fake. */
    public function name(): string;

    /**
     * One model round trip.
     *
     * @throws \App\Services\Ai\Exceptions\AiProviderException after the driver's own retries are exhausted
     */
    public function complete(AiRequest $request): AiResponse;
}
