<?php

namespace App\Services\Research;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;

/**
 * Fetches a public URL and reports honestly whether we could read it:
 * ok, partial (only a little), blocked (login wall / bot check) or failed.
 */
class PageFetcher
{
    private const MAX_BYTES = 3_000_000;

    public function __construct(
        private HtmlExtractor $extractor,
        private UrlClassifier $classifier,
    ) {}

    /**
     * @return array{status: string, message: ?string, final_url: string, title: ?string, content: ?string, meta: array<string, mixed>}
     */
    public function fetch(string $url): array
    {
        $platform = $this->classifier->platform($url);

        if (! $this->isPublicHttpUrl($url)) {
            return $this->result('failed', 'Only public http(s) addresses can be read.', $url);
        }

        try {
            $response = Http::timeout((int) config('services.research.fetch_timeout', 15))
                ->withHeaders([
                    'User-Agent' => (string) config('services.research.user_agent'),
                    'Accept' => 'text/html,application/xhtml+xml,application/pdf;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-IN,en;q=0.9',
                ])
                ->withOptions(['allow_redirects' => ['max' => 6, 'track_redirects' => true]])
                ->get($url);
        } catch (ConnectionException $e) {
            return $this->result('failed', 'Could not connect: '.Str::limit($e->getMessage(), 150), $url);
        } catch (Throwable $e) {
            return $this->result('failed', 'Could not fetch: '.Str::limit($e->getMessage(), 150), $url);
        }

        $history = $response->header('X-Guzzle-Redirect-History');
        $finalUrl = $history ? trim((string) Str::afterLast($history, ',')) : $url;
        $finalPlatform = $this->classifier->platform($finalUrl);
        $meta = ['platform' => $finalPlatform, 'http_status' => $response->status()];

        if ($finalPlatform === 'google_maps') {
            $meta['maps'] = $this->classifier->parseGoogleMapsUrl($finalUrl);
        }

        $body = substr($response->body(), 0, self::MAX_BYTES);
        $contentType = strtolower((string) $response->header('Content-Type'));

        if (in_array($response->status(), [401, 403, 407, 429, 451, 999], true) || ($response->status() === 400 && $platform !== 'website')) {
            return $this->result('blocked', $this->blockedMessage($finalPlatform, 'The site refused automated access (HTTP '.$response->status().').'), $finalUrl, meta: $meta);
        }

        if (! $response->successful()) {
            return $this->result('failed', 'The page returned HTTP '.$response->status().'.', $finalUrl, meta: $meta);
        }

        if (str_contains($contentType, 'application/pdf') || str_starts_with($body, '%PDF')) {
            $text = $this->pdfText($body);

            return $text !== ''
                ? $this->result('ok', null, $finalUrl, 'PDF document', Str::limit($text, 15000), $meta)
                : $this->result('partial', 'PDF had no readable text.', $finalUrl, meta: $meta);
        }

        $page = $this->extractor->extract($body, $finalUrl);
        $content = $this->extractor->toContent($page);
        $meta['og_image'] = $page['og']['og:image'] ?? null;
        $meta['social_links'] = $page['social_links'];

        if ($finalPlatform === 'google_maps') {
            $name = $meta['maps']['name'] ?? null;

            return $this->result(
                'partial',
                $this->blockedMessage('google_maps', 'Only the place name/location in the link could be read.'),
                $finalUrl,
                $name,
                $name ? "GOOGLE MAPS LINK FOR: {$name}".(isset($meta['maps']['lat']) ? " (location {$meta['maps']['lat']}, {$meta['maps']['lng']})" : '') : null,
                $meta,
            );
        }

        if ($this->looksBlocked($page, $body, $finalPlatform)) {
            // Some platforms still expose a one-line bio in og:description; keep it.
            $teaser = $page['description'] && ! $this->isGenericDescription($page['description']) ? 'PROFILE SUMMARY: '.$page['description'] : null;

            return $this->result(
                $teaser ? 'partial' : 'blocked',
                $this->blockedMessage($finalPlatform, 'The page needs a login or a human check, so its content could not be read.'),
                $finalUrl,
                $page['title'],
                $teaser,
                $meta,
            );
        }

        return $this->result('ok', null, $finalUrl, $page['title'], $content, $meta);
    }

    /**
     * Block SSRF: users type URLs, so never fetch private or local addresses.
     */
    public function isPublicHttpUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || strtolower($host) === 'localhost') {
            return false;
        }

        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } elseif (config('services.research.resolve_dns', true)) {
            $ips = gethostbynamel($host) ?: [];
            if ($ips === []) {
                return false;
            }
        } else {
            $ips = [];
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    public function pdfText(string $bytes): string
    {
        try {
            $text = (new PdfParser)->parseContent($bytes)->getText();
        } catch (Throwable) {
            return '';
        }

        $text = preg_replace('/[ \t]+/', ' ', $text) ?? '';
        $text = preg_replace('/\n\s*\n+/', "\n", $text) ?? '';

        return trim($text);
    }

    /**
     * @param  array{title: ?string, description: ?string, og: array<string, string>, json_ld: list<string>, phones: list<string>, emails: list<string>, social_links: list<string>, text: string}  $page
     */
    private function looksBlocked(array $page, string $body, string $platform): bool
    {
        // e.g. Justdial answers bots with a 14-byte body.
        if (strlen($body) < 600 && mb_strlen($page['text']) < 120) {
            return true;
        }

        $text = Str::lower($page['text']);
        $signals = ['captcha', 'are you a robot', 'verify you are human', 'access denied', 'unusual traffic', 'enable javascript', 'log in to continue', 'login • instagram', 'please log in', 'attention required'];
        foreach ($signals as $signal) {
            if (str_contains($text, $signal) || str_contains(Str::lower((string) $page['title']), $signal)) {
                return mb_strlen($page['text']) < 3000;
            }
        }

        // Login-walled platforms return a shell page with almost no text.
        if ($this->classifier->blockReason($platform) !== null && $page['json_ld'] === [] && mb_strlen($page['text']) < 1500) {
            return true;
        }

        return mb_strlen($page['text']) < 80 && $page['json_ld'] === [];
    }

    private function isGenericDescription(string $description): bool
    {
        return (bool) preg_match('/^(create an account or log in|log into facebook|see instagram photos and videos|find local businesses)/i', $description);
    }

    private function blockedMessage(string $platform, string $fallback): string
    {
        return $this->classifier->blockReason($platform) ?? $fallback;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{status: string, message: ?string, final_url: string, title: ?string, content: ?string, meta: array<string, mixed>}
     */
    private function result(string $status, ?string $message, string $url, ?string $title = null, ?string $content = null, array $meta = []): array
    {
        return ['status' => $status, 'message' => $message, 'final_url' => $url, 'title' => $title, 'content' => $content, 'meta' => $meta];
    }
}
