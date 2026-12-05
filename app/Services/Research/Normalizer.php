<?php

namespace App\Services\Research;

use Illuminate\Support\Str;

/**
 * Turns a fact value into a comparison key, so "+91 98200 12345" and
 * "098200-12345" are recognised as the same phone number while
 * "98200 12345" and "98200 54321" are recognised as a disagreement.
 */
class Normalizer
{
    public function normalize(string $key, string $value): string
    {
        return match ($key) {
            'phone', 'whatsapp' => $this->phone($value),
            'email' => Str::lower(trim($value)),
            'website', 'social_link' => $this->url($value),
            'founded_year' => preg_match('/(1[89]\d\d|20\d\d)/', $value, $m) ? $m[1] : $this->text($value),
            'hours' => $this->hours($value),
            'price_item' => $this->text((string) preg_replace('/[^\pL\s]/u', ' ', $value)),
            default => $this->text($value),
        };
    }

    /**
     * Compare on the last ten digits so country codes and trunk zeros don't
     * create false disagreements.
     */
    public function phone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    /**
     * Readable Indian phone format for display: "+91 98200 12345",
     * "+91 22 2401 4419". Anything else is shown as written.
     */
    public function prettyPhone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) !== 10) {
            return trim($value);
        }

        if (preg_match('/^[6-9]/', $digits)) {
            return '+91 '.substr($digits, 0, 5).' '.substr($digits, 5);
        }

        // Metro landlines have a two-digit area code (Mumbai 22, Delhi 11, ...).
        if (preg_match('/^(11|20|22|33|40|44|79|80)/', $digits)) {
            return '+91 '.substr($digits, 0, 2).' '.substr($digits, 2, 4).' '.substr($digits, 6);
        }

        return '+91 '.substr($digits, 0, 3).' '.substr($digits, 3);
    }

    public function url(string $value): string
    {
        $value = Str::lower(trim($value));
        $value = preg_replace('#^https?://(www\.)?#', '', $value) ?? $value;

        return rtrim($value, '/');
    }

    public function hours(string $value): string
    {
        $value = Str::lower($value);
        $value = str_replace(['–', '—', ' to '], '-', $value);
        $value = preg_replace('/(\d{1,2}):00/', '$1', $value) ?? $value;
        $value = preg_replace('/\s+/', '', $value) ?? $value;

        return Str::limit($value, 250, '');
    }

    /**
     * Short comparison key, sized for the `facts.normalized` column.
     */
    public function text(string $value): string
    {
        return Str::limit($this->plain($value), 250, '');
    }

    /**
     * Lower-case ASCII words separated by single spaces, at full length.
     * Use this when searching inside whole documents.
     */
    public function plain(string $value): string
    {
        $value = Str::lower(Str::ascii($value));
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * Do two addresses describe the same place? Addresses are written in many
     * ways, so treat one as matching when most of its words appear in the other.
     */
    public function sameAddress(string $a, string $b): bool
    {
        $wordsA = $this->addressTokens($a);
        $wordsB = $this->addressTokens($b);

        if ($wordsA === [] || $wordsB === []) {
            return false;
        }

        $shorter = count($wordsA) <= count($wordsB) ? $wordsA : $wordsB;
        $longer = $shorter === $wordsA ? $wordsB : $wordsA;
        $overlap = count(array_intersect($shorter, $longer));

        $pinA = $this->pincode($a);
        $pinB = $this->pincode($b);
        if ($pinA !== null && $pinB !== null && $pinA !== $pinB) {
            return false;
        }

        return $overlap / count($shorter) >= 0.75;
    }

    /**
     * @return list<string>
     */
    private function addressTokens(string $value): array
    {
        $ignore = ['road', 'rd', 'street', 'st', 'near', 'opp', 'opposite', 'the', 'and', 'india', 'no', 'shop', 'floor', 'ground', 'east', 'west', 'nagar', 'marg'];
        // "King's" → "kings", "38 B" → "38b" so common spelling variants line up.
        $value = str_replace(["'", '’'], '', $value);
        $value = preg_replace('/\b(\d+)\s*[-\/]?\s*([a-z])\b/i', '$1$2', $value) ?? $value;
        $tokens = array_map(
            fn (string $t) => strlen($t) > 3 && ! ctype_digit($t) ? rtrim($t, 's') : $t,
            array_filter(explode(' ', $this->plain($value)), fn (string $t) => strlen($t) > 1 && ! in_array($t, $ignore, true)),
        );

        return array_values(array_unique($tokens));
    }

    private function pincode(string $value): ?string
    {
        return preg_match('/\b(\d{6})\b/', $value, $m) ? $m[1] : null;
    }
}
