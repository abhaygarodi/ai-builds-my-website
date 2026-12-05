<?php

namespace App\Services\Ai;

use App\Models\AiCall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Thin wrapper around the Gemini REST API that always asks for JSON matching
 * a schema, retries on rate limits, and records every call in `ai_calls`.
 */
class GeminiClient
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private ?string $apiKey = null,
        private ?string $model = null,
    ) {
        $this->apiKey ??= config('services.gemini.key');
        $this->model ??= config('services.gemini.model');
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    /**
     * Ask the model for a JSON object that matches $schema.
     *
     * @param  list<array<string, mixed>>  $parts  Gemini content parts (text / inline_data)
     * @param  array<string, mixed>  $schema  OpenAPI-style response schema
     * @return array<string, mixed>
     */
    public function json(string $purpose, string $system, array $parts, array $schema, ?int $projectId = null, float $temperature = 0.2): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('GEMINI_API_KEY is not set. Add it to your .env file.');
        }

        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => [
                'temperature' => $temperature,
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
        ];

        $models = array_values(array_unique(array_filter([$this->model, config('services.gemini.fallback_model')])));
        $lastError = 'unknown error';
        $thinkingLevel = config('services.gemini.thinking_level');

        foreach ($models as $model) {
            $body['generationConfig']['thinkingConfig'] = ['thinkingLevel' => $thinkingLevel];
            if (blank($thinkingLevel)) {
                unset($body['generationConfig']['thinkingConfig']);
            }

            for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
                $started = microtime(true);
                $response = null;

                try {
                    $response = Http::timeout((int) config('services.gemini.timeout', 120))
                        ->withHeaders(['x-goog-api-key' => $this->apiKey])
                        ->acceptJson()
                        ->post(rtrim((string) config('services.gemini.base_url'), '/')."/models/{$model}:generateContent", $body);
                } catch (ConnectionException $e) {
                    $lastError = 'Connection problem: '.$e->getMessage();
                }

                $durationMs = (int) ((microtime(true) - $started) * 1000);

                if ($response?->successful()) {
                    $text = $this->textOf($response);
                    $decoded = $this->decodeJson($text);
                    $this->record($projectId, $purpose, $model, $decoded === null ? 'bad_json' : 'ok', $response, $durationMs, $decoded === null ? Str::limit($text, 500) : null);

                    if ($decoded !== null) {
                        return $decoded;
                    }

                    $lastError = 'The AI returned malformed JSON.';

                    continue;
                }

                if ($response !== null) {
                    $lastError = 'Gemini HTTP '.$response->status().': '.Str::limit((string) $response->json('error.message', $response->body()), 300);
                    $this->record($projectId, $purpose, $model, 'error', $response, $durationMs, $lastError);

                    // Not every model accepts a thinking level; retry once without it.
                    if ($response->status() === 400 && isset($body['generationConfig']['thinkingConfig']) && stripos($lastError, 'thinking') !== false) {
                        unset($body['generationConfig']['thinkingConfig']);
                        $attempt--;

                        continue;
                    }

                    // 4xx other than rate limiting will not get better by retrying.
                    if ($response->clientError() && $response->status() !== 429) {
                        break;
                    }
                } else {
                    $this->record($projectId, $purpose, $model, 'error', null, $durationMs, $lastError);
                }

                if ($attempt < self::MAX_ATTEMPTS) {
                    sleep($this->retryDelay($response, $attempt));
                }
            }
        }

        throw new RuntimeException($lastError);
    }

    /**
     * Build an inline file part (images, PDFs) for multimodal prompts.
     *
     * @return array<string, mixed>
     */
    public static function filePart(string $mime, string $bytes): array
    {
        return ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($bytes)]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function textPart(string $text): array
    {
        return ['text' => $text];
    }

    private function textOf(Response $response): string
    {
        $parts = $response->json('candidates.0.content.parts', []);

        return collect($parts)
            ->reject(fn ($part) => ($part['thought'] ?? false) === true)
            ->pluck('text')
            ->filter()
            ->implode('');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $text) ?? $text;
        $decoded = json_decode($text, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function retryDelay(?Response $response, int $attempt): int
    {
        if ($response !== null && $response->status() === 429) {
            foreach ((array) $response->json('error.details', []) as $detail) {
                if (isset($detail['retryDelay']) && preg_match('/(\d+)/', (string) $detail['retryDelay'], $m)) {
                    return min(40, max(2, (int) $m[1] + 1));
                }
            }

            return min(40, 5 * $attempt);
        }

        return min(20, 2 ** $attempt);
    }

    private function record(?int $projectId, string $purpose, string $model, string $status, ?Response $response, int $durationMs, ?string $error): void
    {
        AiCall::create([
            'project_id' => $projectId,
            'purpose' => $purpose,
            'model' => $model,
            'status' => $status,
            'http_status' => $response?->status(),
            'duration_ms' => $durationMs,
            'input_tokens' => $response?->json('usageMetadata.promptTokenCount'),
            'output_tokens' => $response?->json('usageMetadata.candidatesTokenCount'),
            'error' => $error,
        ]);
    }
}
