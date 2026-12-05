<?php

namespace App\Services\Research;

use Illuminate\Support\Str;

/**
 * The "never invent facts" gate. An extracted fact survives only if the
 * source it cites really contains it. Returns null when the fact is
 * supported, or a human-readable rejection reason.
 */
class FactVerifier
{
    public function __construct(private Normalizer $normalizer) {}

    /**
     * @param  array<string, string>|null  $meta
     */
    public function verify(string $key, string $value, string $evidence, string $sourceText, ?array $meta = null): ?string
    {
        if (trim($sourceText) === '') {
            return 'Source has no text to check against.';
        }

        return match ($key) {
            'phone', 'whatsapp' => $this->verifyPhone($value, $sourceText),
            'email' => str_contains(Str::lower($sourceText), Str::lower(trim($value))) ? null : 'Email address not found in the source.',
            'website', 'social_link' => $this->verifyUrl($value, $sourceText),
            'founded_year' => $this->verifyNumbers($value, $sourceText) ?? $this->verifyEvidence($value, $evidence, $sourceText),
            'price_item' => $this->verifyPrice($value, (string) ($meta['price'] ?? ''), $sourceText),
            'hours' => $this->verifyHours($evidence, $sourceText),
            default => $this->verifyEvidence($value, $evidence, $sourceText),
        };
    }

    private function verifyPhone(string $value, string $sourceText): ?string
    {
        $wanted = $this->normalizer->phone($value);
        if (strlen($wanted) < 6) {
            return 'Not a valid phone number.';
        }

        preg_match_all('/\+?\d[\d\s().\-\/]{5,20}\d/', $sourceText, $matches);
        foreach ($matches[0] as $candidate) {
            if ($this->normalizer->phone($candidate) === $wanted) {
                return null;
            }
        }

        // Numbers are sometimes split across tags/lines; compare digit streams.
        $digits = preg_replace('/\D+/', '', $sourceText) ?? '';

        return str_contains($digits, $wanted) ? null : 'Phone number not found in the source.';
    }

    private function verifyUrl(string $value, string $sourceText): ?string
    {
        $needle = $this->normalizer->url($value);
        $haystack = Str::lower($sourceText);

        return $needle !== '' && (str_contains($haystack, $needle) || str_contains($haystack, explode('/', $needle)[0])) ? null : 'Link not found in the source.';
    }

    private function verifyPrice(string $item, string $price, string $sourceText): ?string
    {
        $numbers = $this->numbersIn($price);
        if ($numbers === []) {
            return 'Price has no amount.';
        }

        $sourceNumbers = $this->numbersIn($sourceText);
        foreach ($numbers as $n) {
            if (! in_array($n, $sourceNumbers, true)) {
                return "Price {$price} not found in the source.";
            }
        }

        return $this->coverage($item, $sourceText) >= 0.6 ? null : 'Item name not found in the source.';
    }

    private function verifyHours(string $evidence, string $sourceText): ?string
    {
        $missing = array_diff($this->numbersIn($evidence), $this->numbersIn($sourceText));
        if ($missing !== []) {
            return 'Opening times not found in the source.';
        }

        return $this->containsQuote($evidence, $sourceText) || $this->coverage($evidence, $sourceText) >= 0.8 ? null : 'Opening hours quote not found in the source.';
    }

    private function verifyNumbers(string $value, string $sourceText): ?string
    {
        $missing = array_diff($this->numbersIn($value), $this->numbersIn($sourceText));

        return $missing === [] ? null : 'Number '.implode(', ', $missing).' not found in the source.';
    }

    /**
     * Text facts pass if the quote is really in the source, or if (nearly)
     * all meaningful words of the value are, and any numbers in it are too.
     */
    private function verifyEvidence(string $value, string $evidence, string $sourceText): ?string
    {
        if ($this->verifyNumbers($value, $sourceText) !== null) {
            return 'Contains a number that is not in the source.';
        }

        if ($evidence !== '' && $this->containsQuote($evidence, $sourceText) && $this->coverage($value, $evidence.' '.$sourceText) >= 0.7) {
            return null;
        }

        return $this->coverage($value, $sourceText) >= 0.85 ? null : 'Not stated in the source.';
    }

    private function containsQuote(string $quote, string $sourceText): bool
    {
        $q = $this->normalizer->plain($quote);

        return $q !== '' && str_contains($this->normalizer->plain($sourceText), $q);
    }

    /**
     * Share of the value's meaningful words that appear in the text.
     */
    public function coverage(string $value, string $text): float
    {
        $stop = ['the', 'and', 'for', 'with', 'our', 'are', 'from', 'all', 'you', 'your', 'has', 'have', 'was', 'its', 'that', 'this', 'any', 'per', 'inr', 'rs'];
        $words = array_unique(array_filter(
            explode(' ', $this->normalizer->plain($value)),
            fn (string $w) => strlen($w) >= 3 && ! in_array($w, $stop, true) && ! ctype_digit($w),
        ));

        if ($words === []) {
            return 1.0;
        }

        $haystack = ' '.$this->normalizer->plain($text).' ';
        $found = 0;
        foreach ($words as $word) {
            if (str_contains($haystack, ' '.$word) || str_contains($haystack, $word.' ')) {
                $found++;
            }
        }

        return $found / count($words);
    }

    /**
     * @return list<string>
     */
    private function numbersIn(string $text): array
    {
        preg_match_all('/\d+(?:[.,]\d+)*/', $text, $m);

        return array_values(array_unique(array_map(
            fn (string $n) => ltrim(preg_replace('/[.,]00$/', '', str_replace(',', '', $n)) ?? $n, '0') ?: '0',
            $m[0],
        )));
    }
}
