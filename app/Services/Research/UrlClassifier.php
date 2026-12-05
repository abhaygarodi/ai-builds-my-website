<?php

namespace App\Services\Research;

/**
 * Knows which sites are which, and which ones are known to refuse automated
 * reading, so we can tell the owner up front instead of failing silently.
 */
class UrlClassifier
{
    /**
     * host suffix => platform
     *
     * @var array<string, string>
     */
    private const PLATFORMS = [
        'instagram.com' => 'instagram',
        'facebook.com' => 'facebook',
        'fb.com' => 'facebook',
        'm.facebook.com' => 'facebook',
        'x.com' => 'x',
        'twitter.com' => 'x',
        'linkedin.com' => 'linkedin',
        'youtube.com' => 'youtube',
        'youtu.be' => 'youtube',
        'maps.app.goo.gl' => 'google_maps',
        'goo.gl' => 'google_maps',
        'g.co' => 'google_maps',
        'g.page' => 'google_maps',
        'share.google' => 'google_maps',
        'business.site' => 'google_site',
        'justdial.com' => 'justdial',
        'zomato.com' => 'zomato',
        'swiggy.com' => 'swiggy',
        'tripadvisor.com' => 'tripadvisor',
        'tripadvisor.in' => 'tripadvisor',
        'indiamart.com' => 'indiamart',
        'magicpin.in' => 'magicpin',
        'practo.com' => 'practo',
        'sulekha.com' => 'sulekha',
        'district.in' => 'district',
        'wa.me' => 'whatsapp',
        'api.whatsapp.com' => 'whatsapp',
    ];

    /**
     * Platforms that require login or block bots for plain HTTP requests.
     *
     * @var array<string, string>
     */
    public const KNOWN_BLOCKERS = [
        'instagram' => 'Instagram only shows profiles to logged-in visitors, so the app cannot read it.',
        'facebook' => 'Facebook blocks automated reading of pages.',
        'linkedin' => 'LinkedIn requires login to view pages.',
        'x' => 'X (Twitter) requires login to view profiles.',
        'justdial' => 'Justdial blocks automated reading.',
        'google_maps' => 'Google does not let apps read Business Profiles without a paid Places API key.',
    ];

    /**
     * Social profiles are kept as links on the site even if we can't read them.
     *
     * @var list<string>
     */
    public const SOCIAL = ['instagram', 'facebook', 'x', 'linkedin', 'youtube', 'whatsapp'];

    public function platform(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (($host === 'google.com' || str_starts_with($host, 'google.') || $host === 'maps.google.com') && (str_starts_with($path, '/maps') || $host === 'maps.google.com')) {
            return 'google_maps';
        }

        if ($host === 'goo.gl' && ! str_starts_with($path, '/maps')) {
            return 'website';
        }

        foreach (self::PLATFORMS as $suffix => $platform) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return $platform;
            }
        }

        return 'website';
    }

    public function isSocial(string $platform): bool
    {
        return in_array($platform, self::SOCIAL, true);
    }

    public function blockReason(string $platform): ?string
    {
        return self::KNOWN_BLOCKERS[$platform] ?? null;
    }

    /**
     * Normalise user-typed links ("instagram.com/foo" → "https://instagram.com/foo").
     */
    public function clean(string $url): ?string
    {
        $url = trim($url, " \t\n\r\0\x0B,;");
        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '@') && preg_match('/^@[A-Za-z0-9._]{2,30}$/', $url)) {
            return null;
        }

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    /**
     * Pull the place name and coordinates out of a long Google Maps URL.
     *
     * @return array{name: ?string, lat: ?float, lng: ?float}
     */
    public function parseGoogleMapsUrl(string $url): array
    {
        $decoded = urldecode($url);
        $name = null;
        $lat = null;
        $lng = null;

        if (preg_match('#/maps/place/([^/@]+)#', $decoded, $m)) {
            $name = trim(str_replace('+', ' ', $m[1]));
        } elseif (preg_match('/[?&]q(?:uery)?=([^&]+)/', $decoded, $m)) {
            $name = trim(str_replace('+', ' ', $m[1]));
        }

        if (preg_match('/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', $decoded, $m) || preg_match('/@(-?\d+\.\d+),(-?\d+\.\d+)/', $decoded, $m)) {
            $lat = (float) $m[1];
            $lng = (float) $m[2];
        }

        return ['name' => $name ?: null, 'lat' => $lat, 'lng' => $lng];
    }
}
