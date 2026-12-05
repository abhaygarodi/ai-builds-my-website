<?php

namespace App\Services\Research;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * Reduces an HTML page to the parts that carry business facts: title,
 * meta/OpenGraph tags, schema.org JSON-LD, tel:/mailto: links and visible text.
 */
class HtmlExtractor
{
    private const MAX_TEXT = 12000;

    /**
     * @return array{title: ?string, description: ?string, og: array<string, string>, json_ld: list<string>, phones: list<string>, emails: list<string>, social_links: list<string>, text: string}
     */
    public function extract(string $html, string $baseUrl = ''): array
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($doc);

        $title = $this->clean($xpath->evaluate('string(//title)'));

        $og = [];
        foreach ($xpath->query('//meta[@property or @name]') ?: [] as $meta) {
            $name = strtolower($meta->getAttribute('property') ?: $meta->getAttribute('name'));
            $content = $this->clean($meta->getAttribute('content'));
            if ($content !== '' && (str_starts_with($name, 'og:') || in_array($name, ['description', 'twitter:description', 'twitter:title'], true))) {
                $og[$name] = $content;
            }
        }

        $jsonLd = [];
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            $data = json_decode(trim($script->textContent), true);
            if (is_array($data)) {
                $flat = $this->flattenJsonLd($data);
                if ($flat !== '') {
                    $jsonLd[] = Str::limit($flat, 4000);
                }
            }
        }

        $phones = [];
        $emails = [];
        $social = [];
        foreach ($xpath->query('//a[@href]') ?: [] as $a) {
            $href = trim($a->getAttribute('href'));
            if (stripos($href, 'tel:') === 0) {
                $phones[] = rawurldecode(substr($href, 4));
            } elseif (stripos($href, 'mailto:') === 0) {
                $emails[] = strtok(substr($href, 7), '?') ?: '';
            } elseif (preg_match('#^https?://(www\.)?(instagram\.com|facebook\.com|youtube\.com|x\.com|twitter\.com|linkedin\.com|wa\.me)/[^\s"\']+#i', $href)) {
                $social[] = $href;
            }
        }

        foreach ($xpath->query('//script|//style|//noscript|//svg|//template|//iframe') ?: [] as $node) {
            $node->parentNode?->removeChild($node);
        }

        // Keep block boundaries as line breaks so menus and price lists stay readable.
        foreach ($xpath->query('//br|//p|//div|//li|//tr|//h1|//h2|//h3|//h4|//h5|//h6|//section|//article|//td|//th') ?: [] as $node) {
            $node->appendChild($doc->createTextNode("\n"));
        }

        $body = $xpath->query('//body')->item(0);
        $text = $body ? $body->textContent : $doc->textContent;
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', (string) $text) ?? '';
        $text = preg_replace('/\s*\n\s*/', "\n", $text) ?? '';
        $text = preg_replace('/\n{2,}/', "\n", trim($text)) ?? '';

        return [
            'title' => $title !== '' ? $title : null,
            'description' => $og['og:description'] ?? $og['description'] ?? null,
            'og' => $og,
            'json_ld' => $jsonLd,
            'phones' => array_values(array_unique(array_filter($phones))),
            'emails' => array_values(array_unique(array_filter($emails))),
            'social_links' => array_values(array_unique($social)),
            'text' => Str::limit($text, self::MAX_TEXT, ' …'),
        ];
    }

    /**
     * Render the extraction as the plain-text "evidence" stored on the source.
     *
     * @param  array{title: ?string, description: ?string, og: array<string, string>, json_ld: list<string>, phones: list<string>, emails: list<string>, social_links: list<string>, text: string}  $page
     */
    public function toContent(array $page): string
    {
        $lines = [];
        if ($page['title']) {
            $lines[] = 'PAGE TITLE: '.$page['title'];
        }
        if ($page['description']) {
            $lines[] = 'PAGE DESCRIPTION: '.$page['description'];
        }
        foreach ($page['json_ld'] as $block) {
            $lines[] = 'STRUCTURED DATA: '.$block;
        }
        if ($page['phones']) {
            $lines[] = 'PHONE LINKS: '.implode(', ', $page['phones']);
        }
        if ($page['emails']) {
            $lines[] = 'EMAIL LINKS: '.implode(', ', $page['emails']);
        }
        if ($page['social_links']) {
            $lines[] = 'SOCIAL LINKS: '.implode(', ', array_slice($page['social_links'], 0, 8));
        }
        $lines[] = "PAGE TEXT:\n".$page['text'];

        return implode("\n", $lines);
    }

    /**
     * Turn schema.org JSON-LD into "key: value" lines, keeping only useful keys.
     *
     * @param  array<mixed>  $data
     */
    private function flattenJsonLd(array $data, string $prefix = ''): string
    {
        $useful = ['@type', 'name', 'description', 'telephone', 'email', 'address', 'streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry',
            'openingHours', 'openingHoursSpecification', 'dayOfWeek', 'opens', 'closes', 'priceRange', 'servesCuisine', 'url', 'sameAs', 'geo', 'latitude', 'longitude',
            'aggregateRating', 'ratingValue', 'reviewCount', 'foundingDate', 'founder', 'areaServed', 'menu', 'hasMenu', 'slogan', '@graph', 'itemListElement', 'offers', 'price', 'priceCurrency'];

        $lines = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && ! in_array($key, $useful, true)) {
                continue;
            }
            $label = is_int($key) ? $prefix : ltrim($prefix.'.'.$key, '.');
            if (is_array($value)) {
                $nested = $this->flattenJsonLd($value, $label);
                if ($nested !== '') {
                    $lines[] = $nested;
                }
            } elseif (is_scalar($value) && (string) $value !== '') {
                $lines[] = $label.': '.$this->clean((string) $value);
            }
        }

        return implode('; ', $lines);
    }

    private function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }
}
