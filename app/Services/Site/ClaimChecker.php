<?php

namespace App\Services\Site;

use App\Services\Research\Normalizer;
use Illuminate\Support\Str;

/**
 * Second line of defence after the prompt: scans AI-written copy and drops
 * any sentence containing a number, contact detail, superlative or claim
 * that does not appear in the confirmed facts.
 */
class ClaimChecker
{
    /**
     * Marketing claims that are only allowed when the facts say so.
     *
     * @var list<string>
     */
    private const GUARDED_WORDS = ['best', 'no. 1', 'no.1', 'number one', '#1', 'award', 'awarded', 'award-winning', 'famous', 'renowned', 'leading', 'top-rated', 'world-class', 'finest', 'premier', 'trusted', 'legendary', 'iconic', 'authentic', 'certified', 'guaranteed', 'cheapest', 'lowest', 'largest', 'oldest', 'first', 'only', 'official', 'organic', 'handmade', 'homemade', 'fresh', 'freshly', 'expert', 'experienced', 'professional', 'licensed', 'years', 'generations', 'decades', 'thousands', 'hundreds', 'millions', 'rated', 'reviews', 'delicious', 'luxury', 'affordable'];

    /**
     * Ordinary website words that never carry a factual claim.
     *
     * @var list<string>
     */
    private const GENERIC_WORDS = ['welcome', 'offer', 'offers', 'offering', 'provide', 'provides', 'providing', 'serve', 'serves', 'serving', 'served', 'visit', 'today', 'customers', 'customer', 'discover', 'explore', 'enjoy', 'find', 'call', 'contact', 'book', 'order', 'located', 'place', 'here', 'more', 'range', 'variety', 'available', 'also', 'team', 'business', 'local', 'come', 'get', 'make', 'help', 'need', 'needs', 'every', 'everyone', 'people', 'can', 'will', 'just', 'like', 'what', 'who', 'when', 'where', 'how', 'look', 'forward', 'touch', 'happy', 'stop', 'drop', 'reach', 'out', 'know', 'about', 'learn', 'see', 'take', 'check', 'details', 'information', 'below', 'above', 'list', 'menu', 'prices', 'price', 'services', 'service', 'products', 'product', 'items', 'selection', 'choose', 'pick', 'whether', 'looking', 'want', 'wide', 'many', 'great', 'good', 'friendly', 'warm', 'neighbourhood', 'neighborhood', 'heart', 'right', 'way', 'ways', 'things', 'including', 'such', 'well', 'each', 'other', 'one', 'two', 'open', 'hours', 'opening', 'address', 'phone', 'email', 'whatsapp', 'message', 'chat', 'directions', 'map', 'near', 'nearby', 'city', 'area', 'town', 'there', 'their', 'they', 'them', 'these', 'those', 'which', 'while', 'then', 'than', 'very', 'much', 'into', 'onto', 'over', 'under', 'between', 'through'];

    public function __construct(private Normalizer $normalizer) {}

    /**
     * @param  string  $factsCorpus  All confirmed fact values (and evidence), concatenated.
     * @return array{text: string, removed: list<string>}
     */
    public function clean(string $text, string $factsCorpus, float $minSupport = 0.5): array
    {
        $kept = [];
        $removed = [];
        foreach ($this->sentences($text) as $sentence) {
            if ($this->problem($sentence, $factsCorpus, $minSupport) === null) {
                $kept[] = $sentence;
            } else {
                $removed[] = $sentence;
            }
        }

        return ['text' => trim(implode(' ', $kept)), 'removed' => $removed];
    }

    /**
     * Why a piece of copy can't be trusted, or null if it is fine.
     */
    public function problem(string $text, string $factsCorpus, float $minSupport = 0.5): ?string
    {
        $corpus = ' '.$this->normalizer->plain($factsCorpus).' ';
        $corpusDigits = preg_replace('/\D+/', ' ', $factsCorpus) ?? '';
        $lower = Str::lower($text);

        preg_match_all('/\d+(?:[.,:]\d+)*/', $text, $m);
        foreach ($m[0] as $number) {
            $plain = str_replace([',', '.', ':'], '', $number);
            if (! str_contains(' '.str_replace([',', '.', ':'], '', $factsCorpus).' ', $plain) && ! str_contains($corpusDigits, $plain)) {
                return "mentions {$number}, which is not in your facts";
            }
        }

        if (preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/', $text, $email) && ! str_contains(Str::lower($factsCorpus), Str::lower($email[0]))) {
            return 'mentions an email address that is not in your facts';
        }

        foreach (self::GUARDED_WORDS as $word) {
            if (preg_match('/(?<![a-z])'.preg_quote($word, '/').'(?![a-z])/', $lower) && ! str_contains($corpus, ' '.$this->normalizer->plain($word).' ')) {
                return "claims \"{$word}\", which none of your sources say";
            }
        }

        $words = array_unique(array_filter(
            explode(' ', $this->normalizer->plain($text)),
            fn (string $w) => strlen($w) >= 4 && ! ctype_digit($w) && ! in_array($w, self::GENERIC_WORDS, true) && ! in_array($w, ['with', 'from', 'your', 'have', 'that', 'this', 'just', 'like', 'ours', 'what'], true),
        ));
        if (count($words) >= 1) {
            $supported = count(array_filter($words, fn (string $w) => $this->isSupported($w, $corpus)));
            if ($supported / count($words) < $minSupport) {
                return 'is not supported by your facts';
            }
        }

        return null;
    }

    private function isSupported(string $word, string $corpus): bool
    {
        if (str_contains($corpus, ' '.$word) || str_contains($corpus, ' '.rtrim($word, 's').' ') || str_contains($corpus, ' '.Str::singular($word))) {
            return true;
        }

        foreach ($this->verbStems($word) as $stem) {
            if (str_contains($corpus, ' '.$stem)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Simple stems so a change of tense is not read as a new claim
     * ("baked" → "bake", "cooked" → "cook", "baking" → "bake").
     * Stems shorter than four letters are ignored: they match too much.
     *
     * @return list<string>
     */
    private function verbStems(string $word): array
    {
        $stems = [];
        if (str_ends_with($word, 'ed')) {
            $stems[] = substr($word, 0, -1);
            $stems[] = substr($word, 0, -2);
        }
        if (str_ends_with($word, 'ing')) {
            $stems[] = substr($word, 0, -3);
            $stems[] = substr($word, 0, -3).'e';
        }

        return array_values(array_filter(array_unique($stems), fn (string $stem) => strlen($stem) >= 4));
    }

    /**
     * @return list<string>
     */
    private function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?])\s+(?=[A-Z0-9"\'“])/u', trim($text)) ?: [];

        return array_values(array_filter(array_map('trim', $parts)));
    }
}
