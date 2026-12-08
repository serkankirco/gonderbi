<?php

namespace Tests\Unit\Supply;

use Anthropic\Client;
use App\Domain\Supply\Ai\ClaudeCategorySuggester;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class ClaudeCategorySuggesterTest extends TestCase
{
    public function test_request_shape_and_response_parsing(): void
    {
        $history = [];
        $answer = ['suggestions' => [
            ['map_id' => 7, 'category_id' => 3, 'new_path' => '', 'confidence' => 0.88, 'reason' => 'Kulaklık'],
        ]];
        $stack = HandlerStack::create(new MockHandler([new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => json_encode($answer)]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ]))]));
        $stack->push(Middleware::history($history));

        $suggester = new ClaudeCategorySuggester(
            new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]),
            'claude-opus-5-5',
        );

        $out = $suggester->suggest([['id' => 7, 'path' => 'Ses > Kulaklık', 'samples' => ['X1 Kulaklık']]], [3 => 'Elektronik > Ses > Kulaklık']);

        $this->assertCount(1, $out);
        $this->assertSame(3, $out[0]->categoryId);
        $this->assertSame(0.88, $out[0]->confidence);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('claude-opus-5-5', $body['model']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertSame('ephemeral', $body['system'][1]['cache_control']['type']);
        $this->assertStringContainsString('3: Elektronik > Ses > Kulaklık', $body['system'][1]['text']);
        $this->assertStringContainsString('X1 Kulaklık', $body['messages'][0]['content']);
    }
}
