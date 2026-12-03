<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\Contracts\AiTool;
use App\Services\Ai\Exceptions\AiAuthorizationException;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Support\JsonSchemaValidator;

/**
 * The ONLY way a model can touch the application. A tool runs when ALL hold:
 *  1. it is registered here,
 *  2. it is on the feature's allowlist (config ai.features.<f>.tools),
 *  3. its arguments pass the tool's JSON schema,
 *  4. tool->authorize() passes for the signed-in user (policies / ownership / role checks reused from the API),
 *  5. mutating tools (requiresConfirmation) run only with confirmed=true, i.e. after the user said yes.
 */
class AiToolRegistry
{
    /** @var array<string, AiTool> */
    private array $tools = [];

    public function register(AiTool|string $tool): self
    {
        $tool = is_string($tool) ? app($tool) : $tool;
        $this->tools[$tool->name()] = $tool;

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    public function get(string $name): ?AiTool
    {
        return $this->tools[$name] ?? null;
    }

    public function requiresConfirmation(string $name): bool
    {
        return isset($this->tools[$name]) && $this->tools[$name]->requiresConfirmation();
    }

    /** Definitions advertised to the model: registered AND allowlisted only. */
    public function definitions(array $allowlist): array
    {
        $out = [];
        foreach ($allowlist as $name) {
            if ($tool = $this->tools[$name] ?? null) {
                $out[] = ['name' => $tool->name(), 'description' => $tool->description(), 'parameters' => $tool->parameters()];
            }
        }

        return $out;
    }

    /**
     * Checks 1-4 without running anything. Used to vet a mutating call before asking the user to confirm it.
     *
     * @throws AiAuthorizationException unknown / not allowlisted / not permitted for this user
     * @throws AiException 422 invalid arguments
     */
    public function check(string $name, array $args, AiToolContext $ctx, array $allowlist): AiTool
    {
        $tool = $this->tools[$name] ?? null;
        if (!$tool || !in_array($name, $allowlist, true)) {
            throw new AiAuthorizationException('Tool is not available', 'ai_tool_not_allowed');
        }

        $errors = JsonSchemaValidator::validate($args, $tool->parameters());
        if ($errors) {
            throw new AiException('Invalid tool arguments', 422, 'ai_tool_invalid_arguments', ['errors' => array_slice($errors, 0, 5)]);
        }

        $tool->authorize($ctx, $args);

        return $tool;
    }

    /**
     * Run a tool. $confirmed = true only after the user explicitly approved this exact call.
     *
     * @throws AiAuthorizationException|AiException see check(); 409 when a mutating tool is not confirmed
     */
    public function execute(string $name, array $args, AiToolContext $ctx, array $allowlist, bool $confirmed = false): array
    {
        $tool = $this->check($name, $args, $ctx, $allowlist);

        if ($tool->requiresConfirmation() && !$confirmed) {
            throw new AiException('This action needs the user\'s confirmation', 409, 'ai_confirmation_required');
        }

        return $tool->handle($ctx, $args);
    }
}
