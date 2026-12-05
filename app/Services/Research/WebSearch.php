<?php

namespace App\Services\Research;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Keyless web search through DuckDuckGo's HTML endpoint. Gemini's built-in
 * Google Search grounding has a tiny free quota, so search is done here and
 * the results are handed to the model as plain evidence.
 */
class WebSearch
{
    private const ENDPOINTS = [
        'https://html.duckduckgo.com/html/',
        'https://lite.duckduckgo.com/lite/',
    ];

    /**
     * @return list<array{title: string, url: string, snippet: string}>
     */
    public function search(string $query, int $limit = 10): array
    {
        foreach (self::ENDPOINTS as $endpoint) {
            try {
                $response = Http::asForm()
                    ->timeout(20)
                    ->withHeaders([
                        'User-Agent' => (string) config('services.research.user_agent'),
                        'Accept-Language' => 'en-IN,en;q=0.9',
                    ])
                    ->post($endpoint, ['q' => $query, 'kl' => 'in-en']);
            } catch (Throwable) {
                continue;
            }

            if (! $response->successful()) {
                continue;
            }

            $results = str_contains($endpoint, 'lite') ? $this->parseLite($response->body()) : $this->parseHtml($response->body());
            if ($results !== []) {
                return array_slice($results, 0, $limit);
            }
        }

        return [];
    }

    /**
     * @return list<array{title: string, url: string, snippet: string}>
     */
    public function parseHtml(string $html): array
    {
        $xpath = $this->xpath($html);
        $results = [];

        foreach ($xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " result ")]') ?: [] as $node) {
            if (str_contains((string) $node->getAttribute('class'), 'result--ad')) {
                continue;
            }
            $link = $xpath->query('.//a[contains(@class, "result__a")]', $node)->item(0);
            if ($link === null) {
                continue;
            }
            $snippet = $xpath->query('.//*[contains(@class, "result__snippet")]', $node)->item(0);
            $url = $this->unwrap($link->getAttribute('href'));
            if ($url === null) {
                continue;
            }
            $results[] = [
                'title' => $this->clean($link->textContent),
                'url' => $url,
                'snippet' => $this->clean($snippet?->textContent ?? ''),
            ];
        }

        return $this->dedupe($results);
    }

    /**
     * @return list<array{title: string, url: string, snippet: string}>
     */
    public function parseLite(string $html): array
    {
        $xpath = $this->xpath($html);
        $results = [];
        $links = $xpath->query('//a[contains(@class, "result-link")]') ?: [];
        $snippets = $xpath->query('//td[contains(@class, "result-snippet")]') ?: [];

        foreach ($links as $i => $link) {
            $url = $this->unwrap($link->getAttribute('href'));
            if ($url === null) {
                continue;
            }
            $results[] = [
                'title' => $this->clean($link->textContent),
                'url' => $url,
                'snippet' => $this->clean($snippets->item($i)?->textContent ?? ''),
            ];
        }

        return $this->dedupe($results);
    }

    /**
     * DuckDuckGo wraps result links in a redirect (//duckduckgo.com/l/?uddg=...).
     */
    private function unwrap(string $href): ?string
    {
        if (str_contains($href, 'duckduckgo.com/l/')) {
            parse_str((string) parse_url(str_starts_with($href, '//') ? 'https:'.$href : $href, PHP_URL_QUERY), $query);
            $href = (string) ($query['uddg'] ?? '');
        }

        if (str_contains($href, 'duckduckgo.com/y.js') || ! preg_match('#^https?://#', $href)) {
            return null;
        }

        return $href;
    }

    /**
     * @param  list<array{title: string, url: string, snippet: string}>  $results
     * @return list<array{title: string, url: string, snippet: string}>
     */
    private function dedupe(array $results): array
    {
        $seen = [];

        return array_values(array_filter($results, function (array $r) use (&$seen): bool {
            $key = rtrim(strtolower(preg_replace('#^https?://(www\.)?#', '', $r['url']) ?? ''), '/');
            if (isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;

            return true;
        }));
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($doc);
    }

    private function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }
}
