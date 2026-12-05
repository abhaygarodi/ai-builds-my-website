<?php

namespace Tests\Unit;

use App\Services\Research\WebSearch;
use PHPUnit\Framework\TestCase;

class WebSearchParsingTest extends TestCase
{
    public function test_parses_duckduckgo_html_results_and_unwraps_redirects(): void
    {
        $html = <<<'HTML'
        <div class="result results_links web-result">
          <a class="result__a" href="//duckduckgo.com/l/?uddg=https%3A%2F%2Fwww.zomato.com%2Fmumbai%2Fcafe-madras&rut=x">Cafe Madras, Matunga</a>
          <a class="result__snippet">South Indian food at King's Circle.</a>
        </div>
        <div class="result result--ad">
          <a class="result__a" href="https://duckduckgo.com/y.js?ad=1">Sponsored</a>
        </div>
        <div class="result results_links web-result">
          <a class="result__a" href="https://www.zomato.com/mumbai/cafe-madras/">Duplicate</a>
        </div>
        HTML;

        $results = (new WebSearch)->parseHtml($html);

        $this->assertCount(1, $results);
        $this->assertSame('https://www.zomato.com/mumbai/cafe-madras', $results[0]['url']);
        $this->assertSame('Cafe Madras, Matunga', $results[0]['title']);
        $this->assertSame("South Indian food at King's Circle.", $results[0]['snippet']);
    }
}
