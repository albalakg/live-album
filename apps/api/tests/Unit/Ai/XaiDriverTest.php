<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\Data\AiImage;
use App\Services\Ai\Data\AiMessage;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Drivers\XaiDriver;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class XaiDriverTest extends TestCase
{
    private function driver(array $over = []): XaiDriver
    {
        return new XaiDriver($over + ['api_key' => 'xai-test-key', 'base_url' => 'https://api.x.ai/v1', 'timeout' => 5, 'connect_timeout' => 2, 'retries' => 2, 'backoff_ms' => 0, 'store' => false]);
    }

    private function ok(array $extra = []): array
    {
        return $extra + [
            'id' => 'resp_1', 'status' => 'completed', 'model' => 'grok-4.20-0309-non-reasoning',
            'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => '{"ok":true}']]]],
            'usage' => ['input_tokens' => 200, 'input_tokens_details' => ['cached_tokens' => 128], 'output_tokens' => 5, 'output_tokens_details' => ['reasoning_tokens' => 0], 'cost_in_usd_ticks' => 1756000],
        ];
    }

    private function req(array $over = []): AiRequest
    {
        return new AiRequest(...($over + ['model' => 'grok-4.20-0309-non-reasoning', 'input' => [AiMessage::system('S'), AiMessage::user('U')], 'feature' => 't']));
    }

    public function test_request_body_is_stateless_cache_keyed_and_authenticated(): void
    {
        Http::fake(['api.x.ai/*' => Http::response($this->ok())]);
        $r = $this->driver()->complete($this->req([
            'json_schema' => ['name' => 'my schema!', 'schema' => ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok']]],
            'temperature' => 0.0, 'max_output_tokens' => 50, 'cache_key' => 'snapshare:t:1',
        ]));

        Http::assertSent(function ($req) {
            return $req->url() === 'https://api.x.ai/v1/responses'
                && $req->hasHeader('Authorization', 'Bearer xai-test-key')
                && $req['model'] === 'grok-4.20-0309-non-reasoning'
                && $req['store'] === false
                && $req['max_output_tokens'] === 50
                && $req['temperature'] === 0.0
                && $req['prompt_cache_key'] === 'snapshare:t:1'
                && $req['input'] === [['role' => 'system', 'content' => 'S'], ['role' => 'user', 'content' => 'U']]
                && $req['text']['format']['type'] === 'json_schema'
                && $req['text']['format']['name'] === 'my_schema_'
                && $req['text']['format']['strict'] === true;
        });
        $this->assertSame('{"ok":true}', $r->text);
        $this->assertSame(200, $r->usage->input_tokens);
        $this->assertSame(128, $r->usage->cached_tokens);
        $this->assertEqualsWithDelta(0.0001756, $r->usage->provider_cost_usd, 1e-9);
        $this->assertFalse($r->truncated);
    }

    public function test_images_are_sent_as_input_image_parts(): void
    {
        Http::fake(['api.x.ai/*' => Http::response($this->ok())]);
        $png = base64_encode('not-really-a-png');
        $this->driver()->complete($this->req(['input' => [AiMessage::userWithImages('look', [AiImage::fromBase64($png, 'image/png', 'low'), AiImage::fromUrl('https://example.com/a.jpg')])]]));

        Http::assertSent(function ($req) use ($png) {
            $c = $req['input'][0]['content'];

            return $c[0] === ['type' => 'input_text', 'text' => 'look']
                && $c[1] === ['type' => 'input_image', 'image_url' => 'data:image/png;base64,' . $png, 'detail' => 'low']
                && $c[2]['image_url'] === 'https://example.com/a.jpg' && $c[2]['detail'] === 'high';
        });
    }

    public function test_image_input_is_validated(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        AiImage::fromUrl('http://insecure.example.com/a.jpg');
    }

    public function test_tool_calls_are_parsed_and_tools_sent(): void
    {
        Http::fake(['api.x.ai/*' => Http::response($this->ok(['output' => [
            ['type' => 'function_call', 'call_id' => 'c1', 'name' => 'get_event_summary', 'arguments' => '{"a":1}'],
            ['type' => 'function_call', 'call_id' => 'c2', 'name' => 'x', 'arguments' => 'not json'],
        ]]))]);
        $r = $this->driver()->complete($this->req(['tools' => [['name' => 'get_event_summary', 'description' => 'd', 'parameters' => ['type' => 'object', 'properties' => new \stdClass()]]]]));

        $this->assertCount(2, $r->tool_calls);
        $this->assertSame(['a' => 1], $r->tool_calls[0]->arguments);
        $this->assertFalse($r->tool_calls[1]->arguments_valid);
        $this->assertCount(2, $r->output_items);
        Http::assertSent(fn ($req) => $req['tools'][0]['type'] === 'function' && $req['tools'][0]['name'] === 'get_event_summary'
            && $req['include'] === ['reasoning.encrypted_content'] && str_contains($req->body(), '"properties":{}'));
    }

    public function test_incomplete_response_is_flagged_truncated(): void
    {
        Http::fake(['api.x.ai/*' => Http::response($this->ok(['status' => 'incomplete']))]);
        $this->assertTrue($this->driver()->complete($this->req())->truncated);
    }

    public function test_retries_429_then_succeeds(): void
    {
        Http::fake(['api.x.ai/*' => Http::sequence()->push(['error' => 'slow down'], 429)->push(['error' => 'oops'], 503)->push($this->ok())]);
        $r = $this->driver()->complete($this->req());

        $this->assertSame('{"ok":true}', $r->text);
        Http::assertSentCount(3);
    }

    public function test_gives_up_after_retries_with_a_safe_exception(): void
    {
        Http::fake(['api.x.ai/*' => Http::response(['error' => 'secret upstream detail'], 500)]);
        try {
            $this->driver(['retries' => 1])->complete($this->req());
            $this->fail('expected exception');
        } catch (AiProviderException $e) {
            $this->assertSame('ai_unavailable', $e->errorCode());
            $this->assertSame(503, $e->status());
            $this->assertSame(500, $e->upstreamStatus());
            $this->assertStringNotContainsString('secret', $e->getMessage() . json_encode($e->payload()));
        }
        Http::assertSentCount(2);
    }

    public function test_per_request_retries_override_and_zero_means_one_attempt(): void
    {
        Http::fake(['api.x.ai/*' => Http::response([], 500)]);
        try {
            $this->driver()->complete($this->req(['retries' => 0]));
        } catch (AiProviderException) {
        }
        Http::assertSentCount(1);
    }

    public function test_client_errors_are_not_retried(): void
    {
        Http::fake(['api.x.ai/*' => Http::response(['code' => 'bad'], 400)]);
        try {
            $this->driver()->complete($this->req());
            $this->fail('expected exception');
        } catch (AiProviderException $e) {
            $this->assertSame('ai_bad_request', $e->errorCode());
            $this->assertSame(502, $e->status());
        }
        Http::assertSentCount(1);
    }

    public function test_auth_and_unknown_model_errors_map_to_codes(): void
    {
        Http::fake(['api.x.ai/*' => Http::sequence()->push([], 401)->push([], 404)]);
        foreach (['ai_auth', 'ai_model_not_found'] as $code) {
            try {
                $this->driver()->complete($this->req());
            } catch (AiProviderException $e) {
                $this->assertSame($code, $e->errorCode());
            }
        }
    }

    public function test_missing_key_never_calls_the_network(): void
    {
        Http::fake();
        $this->expectException(AiNotConfiguredException::class);
        try {
            $this->driver(['api_key' => ''])->complete($this->req());
        } finally {
            Http::assertNothingSent();
        }
    }
}
