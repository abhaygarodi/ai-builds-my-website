<?php

namespace Tests;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * A Gemini generateContent response whose text is $payload as JSON.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function geminiReply(array $payload): PromiseInterface
    {
        return Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]],
            'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 10],
        ]);
    }

    /**
     * Which pipeline step a faked Gemini request belongs to, read from its system prompt.
     */
    protected function geminiPurpose(Request $request): string
    {
        $system = (string) data_get($request->data(), 'systemInstruction.parts.0.text');

        return match (true) {
            str_contains($system, 'identify which real-world business') => 'identify',
            str_contains($system, 'You extract facts') => 'extract',
            str_contains($system, 'CONTRADICTIONS') => 'contradictions',
            str_contains($system, 'You write the text') => 'write',
            str_contains($system, 'You transcribe') => 'transcribe',
            default => 'unknown',
        };
    }

    protected function geminiPrompt(Request $request): string
    {
        return (string) data_get($request->data(), 'contents.0.parts.0.text');
    }
}
