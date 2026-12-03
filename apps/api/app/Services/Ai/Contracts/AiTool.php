<?php

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Tools\AiToolContext;

/**
 * A capability the model may call. Tools run ONLY through AiToolRegistry, as the signed-in user:
 * authorize() reuses the API's own ownership/role checks, and the event always comes from the context,
 * never from model-supplied arguments.
 */
interface AiTool
{
    /** snake_case, unique. Must also be allowlisted per feature in config/ai.php. */
    public function name(): string;

    public function description(): string;

    /** JSON schema of the arguments. Root must be an object. */
    public function parameters(): array;

    /** true = changes data or sends something: the loop stops and returns it as pending until the user confirms. */
    public function requiresConfirmation(): bool;

    /** @throws \App\Services\Ai\Exceptions\AiAuthorizationException */
    public function authorize(AiToolContext $ctx, array $args): void;

    /** Result for the model (kept small). Only called after authorize(). */
    public function handle(AiToolContext $ctx, array $args): array;
}
