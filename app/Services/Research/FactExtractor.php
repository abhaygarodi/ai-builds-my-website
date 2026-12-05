<?php

namespace App\Services\Research;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Source;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Asks the model to pull atomic facts out of numbered sources, each with a
 * verbatim evidence quote, then hands every fact to the FactVerifier.
 */
class FactExtractor
{
    private const PER_SOURCE_CHARS = 9000;

    private const TOTAL_CHARS = 90000;

    private const SYSTEM = <<<'TXT'
You extract facts about ONE small business from numbered sources, for building its website.
STRICT RULES:
1. Only extract what a source explicitly states about THIS business. Never infer, guess, complete or embellish.
2. Every fact needs source_id (the [S#] number) and evidence: an EXACT, contiguous quote (max 200 chars) copied from that source that contains the fact.
3. If two sources state the same fact, output it once per source. If sources disagree, output both versions — do NOT pick one.
4. Ignore customer reviews' opinions, ads, other businesses, and navigation text. Ignore facts about the listing website itself.
5. Keys:
   - category: the type of business (e.g. "South Indian restaurant", "dental clinic"), as stated.
   - tagline: only a slogan the business itself uses.
   - description: a factual statement about what the business does / offers / its story, close to the source wording.
   - phone / whatsapp / email / address / website: exactly as written. website = the business's own site only, not a listing page.
   - hours: format the value as "Mon–Sat 09:00–21:00; Sun closed" style, but evidence must be the original text.
   - founded_year, owner_name, area_served: only if stated.
   - service: a service, product or dish the business offers (value = its name; put any short stated description after " — ").
   - price_item: value = item name; price = price exactly as written incl. currency/unit (e.g. "₹120", "Rs. 450/kg"); category = the heading it appears under, if any.
   - highlight: a concrete stated feature (e.g. "Pure vegetarian", "Free home delivery", "Open since 1962").
   - social_link: URL of the business's own social profile.
6. At most 80 price_item facts and 25 service facts; prefer the owner's own files.
If a source has nothing useful, output nothing for it.
TXT;

    public function __construct(
        private GeminiClient $ai,
        private FactVerifier $verifier,
        private Normalizer $normalizer,
    ) {}

    /**
     * @param  Collection<int, Source>  $sources
     * @return array{accepted: int, rejected: int}
     */
    public function extract(Project $project, Collection $sources): array
    {
        $sources = $sources->filter(fn (Source $s) => $s->isUsable())->sortByDesc(fn (Source $s) => $s->trustRank())->values();
        if ($sources->isEmpty()) {
            return ['accepted' => 0, 'rejected' => 0];
        }

        $budget = self::TOTAL_CHARS;
        $blocks = [];
        $included = collect();
        foreach ($sources as $source) {
            if ($budget <= 500) {
                break;
            }
            $text = Str::limit((string) $source->content, min(self::PER_SOURCE_CHARS, $budget), ' …');
            $budget -= mb_strlen($text);
            $blocks[] = "=== [S{$source->id}] {$source->describeOrigin()}".($source->url ? " — {$source->url}" : '').($source->original_name ? " — file: {$source->original_name}" : '')." ===\n{$text}";
            $included->push($source);
        }

        $prompt = "Business: {$project->business_name}".($project->city ? ", {$project->city}" : '')
            .($project->entity['label'] ?? null ? "\nIdentified as: {$project->entity['label']} ".($project->entity['locality'] ?? '') : '')
            ."\n\nSOURCES:\n".implode("\n\n", $blocks);

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'facts' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'key' => ['type' => 'STRING', 'enum' => array_keys(Fact::KEYS)],
                            'value' => ['type' => 'STRING'],
                            'source_id' => ['type' => 'INTEGER'],
                            'evidence' => ['type' => 'STRING'],
                            'price' => ['type' => 'STRING'],
                            'category' => ['type' => 'STRING'],
                        ],
                        'required' => ['key', 'value', 'source_id', 'evidence'],
                    ],
                ],
            ],
            'required' => ['facts'],
        ];

        $response = $this->ai->json('extract_facts', self::SYSTEM, [GeminiClient::textPart($prompt)], $schema, $project->id, 0.0);

        $byId = $included->keyBy('id');
        $accepted = 0;
        $rejected = 0;
        $seen = [];

        foreach ((array) ($response['facts'] ?? []) as $raw) {
            $source = $byId[(int) ($raw['source_id'] ?? 0)] ?? null;
            $key = (string) ($raw['key'] ?? '');
            $value = trim((string) ($raw['value'] ?? ''));
            if ($source === null || ! array_key_exists($key, Fact::KEYS) || $value === '') {
                $rejected++;

                continue;
            }

            $meta = null;
            if ($key === 'price_item') {
                $meta = ['price' => trim((string) ($raw['price'] ?? '')), 'category' => trim((string) ($raw['category'] ?? ''))];
            }

            $normalized = $this->normalizer->normalize($key, $value);
            $dedupeKey = $source->id.'|'.$key.'|'.$normalized.'|'.($meta['price'] ?? '');
            if (isset($seen[$dedupeKey])) {
                continue;
            }
            $seen[$dedupeKey] = true;

            $verdict = $this->verifier->verify($key, $value, (string) ($raw['evidence'] ?? ''), (string) $source->content, $meta);

            Fact::create([
                'project_id' => $project->id,
                'source_id' => $source->id,
                'key' => $key,
                'value' => Str::limit($value, 1000),
                'normalized' => $normalized,
                'evidence' => Str::limit((string) ($raw['evidence'] ?? ''), 500),
                'meta' => $meta,
                'status' => $verdict === null ? Fact::STATUS_CANDIDATE : Fact::STATUS_REJECTED,
                'status_reason' => $verdict,
            ]);

            $verdict === null ? $accepted++ : $rejected++;
        }

        foreach ($included as $source) {
            $source->update(['meta' => array_merge($source->meta ?? [], ['extracted' => true])]);
        }

        return ['accepted' => $accepted, 'rejected' => $rejected];
    }
}
