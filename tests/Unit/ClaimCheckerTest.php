<?php

namespace Tests\Unit;

use App\Services\Research\Normalizer;
use App\Services\Site\ClaimChecker;
use PHPUnit\Framework\TestCase;

class ClaimCheckerTest extends TestCase
{
    private ClaimChecker $checker;

    private string $facts = 'South Indian restaurant in Matunga. Masala dosa, filter coffee, rasam idli. Founded 1940. Vegetarian only.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->checker = new ClaimChecker(new Normalizer);
    }

    public function test_keeps_sentences_grounded_in_facts(): void
    {
        $result = $this->checker->clean('We serve masala dosa, filter coffee and rasam idli in Matunga.', $this->facts);

        $this->assertSame([], $result['removed']);
    }

    public function test_drops_sentences_with_invented_numbers(): void
    {
        $result = $this->checker->clean('A South Indian restaurant in Matunga. Loved by 5000 customers every week.', $this->facts);

        $this->assertSame('A South Indian restaurant in Matunga.', $result['text']);
        $this->assertCount(1, $result['removed']);
    }

    public function test_drops_superlatives_not_in_the_facts(): void
    {
        $this->assertNotNull($this->checker->problem('The best filter coffee in Mumbai.', $this->facts));
        $this->assertNotNull($this->checker->problem('Award-winning masala dosa.', $this->facts));
    }

    public function test_allows_numbers_that_are_facts(): void
    {
        $this->assertNull($this->checker->problem('Serving South Indian food in Matunga since 1940.', $this->facts));
    }

    public function test_drops_unsupported_claims(): void
    {
        $this->assertNotNull($this->checker->problem('Enjoy our rooftop seating, live music and craft cocktails.', $this->facts));
    }

    public function test_a_change_of_tense_is_not_a_new_claim(): void
    {
        $facts = 'A small neighbourhood bakery that bakes breads, croissants and cakes every day.';

        $this->assertNull($this->checker->problem('Baked every day.', $facts));
        $this->assertNull($this->checker->problem('Baking breads and cakes.', $facts));
        $this->assertNotNull($this->checker->problem('Catered weddings and parties.', $facts));
        $this->assertNotNull($this->checker->problem('Freshly baked every day.', $facts));
    }
}
