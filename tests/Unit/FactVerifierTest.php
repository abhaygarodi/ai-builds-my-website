<?php

namespace Tests\Unit;

use App\Services\Research\FactVerifier;
use App\Services\Research\Normalizer;
use PHPUnit\Framework\TestCase;

class FactVerifierTest extends TestCase
{
    private FactVerifier $verifier;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verifier = new FactVerifier(new Normalizer);
        // Long enough that a fact near the end would be missed by a truncated search.
        $this->source = str_repeat('Lorem ipsum dolor sit amet. ', 40)
            ."Call us on +91 98200-12345 or mail hello@ravisweets.in.\n"
            ."Kaju Katli ₹1,200/kg\nMotichoor Laddu Rs. 480\n"
            .'Open Mon-Sat 9am to 9pm. Pure vegetarian sweets since 1962.';
    }

    public function test_accepts_phone_written_in_a_different_format(): void
    {
        $this->assertNull($this->verifier->verify('phone', '098200 12345', '', $this->source));
    }

    public function test_rejects_phone_that_is_not_in_the_source(): void
    {
        $this->assertNotNull($this->verifier->verify('phone', '98200 99999', '', $this->source));
    }

    public function test_rejects_invented_email(): void
    {
        $this->assertNull($this->verifier->verify('email', 'hello@ravisweets.in', '', $this->source));
        $this->assertNotNull($this->verifier->verify('email', 'orders@ravisweets.in', '', $this->source));
    }

    public function test_price_must_match_the_source(): void
    {
        $this->assertNull($this->verifier->verify('price_item', 'Kaju Katli', 'Kaju Katli ₹1,200/kg', $this->source, ['price' => '₹1200/kg']));
        $this->assertNotNull($this->verifier->verify('price_item', 'Kaju Katli', 'Kaju Katli ₹1,200/kg', $this->source, ['price' => '₹1100/kg']));
        $this->assertNotNull($this->verifier->verify('price_item', 'Rasgulla', 'Rasgulla Rs. 480', $this->source, ['price' => 'Rs. 480']));
    }

    public function test_text_fact_needs_supporting_quote_even_far_into_the_document(): void
    {
        $this->assertNull($this->verifier->verify('highlight', 'Pure vegetarian sweets', 'Pure vegetarian sweets since 1962', $this->source));
    }

    public function test_rejects_embellished_text_and_wrong_numbers(): void
    {
        $this->assertNotNull($this->verifier->verify('highlight', 'Award-winning sweets loved by thousands', 'Pure vegetarian sweets', $this->source));
        $this->assertNotNull($this->verifier->verify('description', 'Serving Mumbai since 1950', 'since 1962', $this->source));
    }

    public function test_hours_are_checked_against_the_original_quote(): void
    {
        $this->assertNull($this->verifier->verify('hours', 'Mon–Sat 09:00–21:00', 'Open Mon-Sat 9am to 9pm', $this->source));
        $this->assertNotNull($this->verifier->verify('hours', 'Mon–Sat 10:00–22:00', 'Open Mon-Sat 10am to 10pm', $this->source));
    }
}
