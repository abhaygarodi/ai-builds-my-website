<?php

namespace Tests\Unit;

use App\Services\Research\HtmlExtractor;
use PHPUnit\Framework\TestCase;

class HtmlExtractorTest extends TestCase
{
    public function test_extracts_structured_data_contact_links_and_visible_text(): void
    {
        $html = <<<'HTML'
        <html><head><title>Ravi Sweets</title>
        <meta property="og:description" content="Sweets in Dadar">
        <script type="application/ld+json">{"@type":"Bakery","name":"Ravi Sweets","telephone":"+91 98200 12345","address":{"streetAddress":"5 Ranade Road"},"tracking":"ignore-me"}</script>
        <script>var secret = 1;</script></head>
        <body><nav>Home</nav><ul><li>Kaju Katli ₹1200</li><li>Laddu ₹480</li></ul>
        <a href="tel:+919820012345">Call</a> <a href="mailto:hi@ravi.in?subject=x">Mail</a>
        <a href="https://instagram.com/ravisweets">IG</a></body></html>
        HTML;

        $page = (new HtmlExtractor)->extract($html);

        $this->assertSame('Ravi Sweets', $page['title']);
        $this->assertSame('Sweets in Dadar', $page['description']);
        $this->assertStringContainsString('telephone: +91 98200 12345', $page['json_ld'][0]);
        $this->assertStringContainsString('address.streetAddress: 5 Ranade Road', $page['json_ld'][0]);
        $this->assertStringNotContainsString('ignore-me', $page['json_ld'][0]);
        $this->assertSame(['+919820012345'], $page['phones']);
        $this->assertSame(['hi@ravi.in'], $page['emails']);
        $this->assertSame(['https://instagram.com/ravisweets'], $page['social_links']);
        $this->assertStringContainsString("Kaju Katli ₹1200\nLaddu ₹480", $page['text']);
        $this->assertStringNotContainsString('secret', $page['text']);
    }
}
