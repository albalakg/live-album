<?php

namespace App\Console\Commands;

use App\Services\Ai\Ai;
use App\Services\Ai\Data\AiImage;
use App\Services\Ai\Data\AiMessage;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Support\AiPricing;
use Illuminate\Console\Command;

/**
 * Connectivity check for the AI layer: one tiny real call (a few dozen tokens). Does not touch the database
 * and never prints the API key. Use it after setting XAI_API_KEY / AI_MODEL_* in .env.
 */
class AiPing extends Command
{
    protected $signature = 'ai:ping {--tier=fast : fast|reasoning|strong|vision} {--model= : exact model id (overrides the tier)} {--mode=json : json|text|vision|tool}';

    protected $description = 'Send one tiny request to the configured AI provider and print the model, tokens and cost';

    public function handle(): int
    {
        $tier = (string) $this->option('tier');
        $model = (string) ($this->option('model') ?: config('ai.models.' . $tier));
        $mode = (string) $this->option('mode');
        if ($model === '') {
            $this->error('Unknown tier / no model configured');

            return self::FAILURE;
        }

        $req = new AiRequest($model, [AiMessage::user('Reply with the single word: pong')], max_output_tokens: $tier === 'fast' ? 40 : 400, cache_key: 'snapshare:ping', feature: 'ping');
        if ($mode === 'json') {
            $req->input = [AiMessage::system('Answer with JSON only.'), AiMessage::user('Set ok to true.')];
            $req->json_schema = ['name' => 'ping', 'schema' => ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false]];
        } elseif ($mode === 'vision') {
            $req->input = [AiMessage::userWithImages('What is the dominant color of this image? One word.', [AiImage::fromBinary($this->redSquare(), 'image/png', 'low')])];
        } elseif ($mode === 'tool') {
            $req->input = [AiMessage::user('Call the tool get_time now.')];
            $req->tools = [['name' => 'get_time', 'description' => 'Current time', 'parameters' => ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false]]];
        }

        try {
            $t0 = hrtime(true);
            $res = Ai::client()->complete($req);
        } catch (AiException $e) {
            $this->error('FAILED: ' . $e->errorCode() . ' - ' . $e->getMessage());

            return self::FAILURE;
        }
        $ms = (int) round((hrtime(true) - $t0) / 1e6);
        [$cost, $source] = AiPricing::cost($res->model, $res->usage);

        $this->line('driver:   ' . Ai::client()->name());
        $this->line('model:    ' . $res->model);
        $this->line('answer:   ' . ($res->tool_calls ? 'tool_call ' . $res->tool_calls[0]->name . json_encode($res->tool_calls[0]->arguments) : mb_substr(trim($res->text), 0, 120)));
        $this->line(sprintf('tokens:   in %d (cached %d) / out %d (reasoning %d)', $res->usage->input_tokens, $res->usage->cached_tokens, $res->usage->output_tokens, $res->usage->reasoning_tokens));
        $this->line(sprintf('cost:     $%.6f (%s)   latency: %d ms%s', $cost, $source, $ms, $res->truncated ? '   [truncated]' : ''));

        return self::SUCCESS;
    }

    private function redSquare(): string
    {
        $im = imagecreatetruecolor(48, 48);
        imagefill($im, 0, 0, imagecolorallocate($im, 220, 20, 20));
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }
}
