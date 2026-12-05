<?php

namespace Tests\Unit;

use App\Services\Research\Normalizer;
use PHPUnit\Framework\TestCase;

class NormalizerTest extends TestCase
{
    public function test_phone_numbers_compare_on_last_ten_digits(): void
    {
        $n = new Normalizer;

        $this->assertSame($n->phone('+91 98200 12345'), $n->phone('098200-12345'));
        $this->assertNotSame($n->phone('98200 12345'), $n->phone('98200 54321'));
    }

    public function test_same_address_written_differently(): void
    {
        $n = new Normalizer;

        $this->assertTrue($n->sameAddress('38 B, Circle House, King\'s Circle, Matunga East, Mumbai 400019', '38B Circle House, Kings Circle, Matunga (E), Mumbai'));
        $this->assertFalse($n->sameAddress('12 Hill Road, Bandra West, Mumbai 400050', '38 B, Circle House, King\'s Circle, Matunga East, Mumbai 400019'));
    }

    public function test_plain_is_not_truncated_but_text_is(): void
    {
        $n = new Normalizer;
        $long = str_repeat('word ', 200);

        $this->assertGreaterThan(900, strlen($n->plain($long)));
        $this->assertLessThanOrEqual(250, strlen($n->text($long)));
    }
}
