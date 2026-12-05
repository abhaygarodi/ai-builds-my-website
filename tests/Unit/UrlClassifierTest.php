<?php

namespace Tests\Unit;

use App\Services\Research\UrlClassifier;
use PHPUnit\Framework\TestCase;

class UrlClassifierTest extends TestCase
{
    public function test_recognises_platforms_and_known_blockers(): void
    {
        $c = new UrlClassifier;

        $this->assertSame('instagram', $c->platform('https://www.instagram.com/someshop/'));
        $this->assertSame('google_maps', $c->platform('https://maps.app.goo.gl/AbC123'));
        $this->assertSame('google_maps', $c->platform('https://www.google.com/maps/place/Cafe+Madras/@19.02,72.85,17z'));
        $this->assertSame('website', $c->platform('https://ravisweets.in'));
        $this->assertNotNull($c->blockReason('instagram'));
        $this->assertNull($c->blockReason('website'));
    }

    public function test_cleans_user_typed_links(): void
    {
        $c = new UrlClassifier;

        $this->assertSame('https://instagram.com/foo', $c->clean(' instagram.com/foo, '));
        $this->assertNull($c->clean('@foo'));
        $this->assertNull($c->clean('not a url'));
    }

    public function test_reads_place_name_and_coordinates_from_maps_links(): void
    {
        $parsed = (new UrlClassifier)->parseGoogleMapsUrl('https://www.google.com/maps/place/Cafe+Madras/@19.0277,72.8553,17z/data=!3m1!4b1!4m6!3m5!1s0x0:0x0!8m2!3d19.0279!4d72.8551');

        $this->assertSame('Cafe Madras', $parsed['name']);
        $this->assertSame(19.0279, $parsed['lat']);
        $this->assertSame(72.8551, $parsed['lng']);
    }
}
