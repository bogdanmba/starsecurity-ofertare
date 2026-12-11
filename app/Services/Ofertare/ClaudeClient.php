<?php

namespace App\Services\Ofertare;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Apel minimal la Claude Messages API cu răspuns structurat: forțăm un singur tool,
 * iar argumentele lui (validate de API după input_schema) sunt rezultatul.
 */
class ClaudeClient
{
    /** @var array{input_tokens:int, output_tokens:int} ultimul consum */
    public array $usage = ['input_tokens' => 0, 'output_tokens' => 0];

    /**
     * @param  list<array>  $content  blocuri de conținut ale mesajului utilizatorului (text / document)
     * @return array argumentele tool-ului
     */
    public function structured(string $system, array $content, string $toolName, string $toolDescription, array $schema, string $fixture): array
    {
        if (config('ofertare.anthropic.fake')) {
            return $this->fixture($fixture);
        }

        $key = config('ofertare.anthropic.api_key');
        if (! $key) {
            throw new RuntimeException('Lipsește ANTHROPIC_API_KEY în .env.');
        }

        $resp = Http::withHeaders([
            'x-api-key' => $key,
            'anthropic-version' => '2023-06-01',
        ])
            ->timeout(config('ofertare.anthropic.timeout'))
            ->retry(3, 5000, fn ($e) => $e instanceof ConnectionException
                || in_array(optional($e->response ?? null)->status(), [429, 500, 502, 503, 529], true), throw: false)
            ->post(rtrim(config('ofertare.anthropic.base_url'), '/').'/v1/messages', [
                'model' => config('ofertare.anthropic.model'),
                'max_tokens' => config('ofertare.anthropic.max_tokens'),
                'system' => $system,
                'tools' => [[
                    'name' => $toolName,
                    'description' => $toolDescription,
                    'input_schema' => $schema,
                ]],
                'tool_choice' => ['type' => 'tool', 'name' => $toolName],
                'messages' => [['role' => 'user', 'content' => $content]],
            ]);

        if ($resp->failed()) {
            throw new RuntimeException('Claude API: '.$resp->status().' '.$resp->body());
        }

        $data = $resp->json();
        $this->usage = [
            'input_tokens' => (int) ($data['usage']['input_tokens'] ?? 0),
            'output_tokens' => (int) ($data['usage']['output_tokens'] ?? 0),
        ];

        if (($data['stop_reason'] ?? null) === 'max_tokens') {
            throw new RuntimeException('Răspunsul AI a fost trunchiat (max_tokens). Mărește ANTHROPIC_MAX_TOKENS.');
        }
        foreach ($data['content'] ?? [] as $block) {
            if (($block['type'] ?? null) === 'tool_use' && $block['name'] === $toolName) {
                return $block['input'];
            }
        }

        throw new RuntimeException('Claude API nu a întors rezultatul structurat așteptat.');
    }

    private function fixture(string $name): array
    {
        $path = storage_path("app/fixtures/$name.json");
        if (! is_file($path)) {
            throw new RuntimeException("ANTHROPIC_FAKE=true, dar lipsește $path");
        }

        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
