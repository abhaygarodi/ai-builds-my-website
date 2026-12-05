<?php

namespace App\Services\Research;

use App\Models\Project;
use App\Models\Source;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Works out which real-world business the owner means. Search results for a
 * common name ("Krishna Stores, Pune") usually mix several businesses; we
 * group them and only auto-select when the owner's own material points to
 * exactly one of them. Otherwise the owner is asked.
 */
class EntityResolver
{
    private const SYSTEM = <<<'TXT'
You help identify which real-world business a web search result refers to.
You get (a) material provided by the business owner and (b) numbered web search results.
Group the search results into DISTINCT real businesses that share or closely match the given business name in the given city.
- Two results are the same business only if address/locality, phone or website clearly agree, or one is plainly a listing of the other.
- Branches of a chain at different addresses are DIFFERENT businesses.
- Put results that are not about any business with this name (news, unrelated pages, generic directories) in unrelated_result_ids.
- matches_owner_material = true ONLY if a concrete detail (phone, address, website/handle, unique product) in the owner material matches that business. Same name alone is NOT a match.
- Use only the text provided. Do not invent addresses or details; leave locality empty if not stated.
TXT;

    public function __construct(
        private GeminiClient $ai,
        private Normalizer $normalizer,
    ) {}

    /**
     * @param  Collection<int, Source>  $ownerSources
     * @param  Collection<int, Source>  $searchResults
     * @return list<array{label: string, locality: string, detail: string, result_ids: list<int>, matches_owner: bool, match_reason: string}>
     */
    public function identify(Project $project, Collection $ownerSources, Collection $searchResults): array
    {
        if ($searchResults->isEmpty()) {
            return [];
        }

        $owner = $ownerSources
            ->filter(fn (Source $s) => filled($s->content) || filled($s->url))
            ->map(fn (Source $s) => '- '.$s->describeOrigin().($s->url ? " ({$s->url})" : '').': '.Str::limit((string) $s->content, 1200))
            ->implode("\n");

        $results = $searchResults
            ->map(fn (Source $s) => "[{$s->id}] {$s->title}\n    URL: {$s->url}\n    Snippet: ".Str::limit((string) ($s->meta['snippet'] ?? ''), 400))
            ->implode("\n");

        $prompt = "Business name: {$project->business_name}\nCity: ".($project->city ?: 'not given')
            ."\n\nOWNER MATERIAL:\n".($owner !== '' ? $owner : '(none provided)')
            ."\n\nWEB SEARCH RESULTS:\n{$results}";

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'businesses' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'label' => ['type' => 'STRING', 'description' => 'Business name as shown in results'],
                            'locality' => ['type' => 'STRING', 'description' => 'Area / address as stated in the results, or empty'],
                            'distinguishing_detail' => ['type' => 'STRING', 'description' => 'What tells it apart, quoted from results (e.g. phone, type of business)'],
                            'result_ids' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']],
                            'matches_owner_material' => ['type' => 'BOOLEAN'],
                            'match_reason' => ['type' => 'STRING'],
                        ],
                        'required' => ['label', 'locality', 'distinguishing_detail', 'result_ids', 'matches_owner_material', 'match_reason'],
                    ],
                ],
                'unrelated_result_ids' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']],
            ],
            'required' => ['businesses', 'unrelated_result_ids'],
        ];

        $response = $this->ai->json('identify_business', self::SYSTEM, [GeminiClient::textPart($prompt)], $schema, $project->id, 0.0);

        $validIds = $searchResults->pluck('id')->all();
        $businesses = [];
        foreach ((array) ($response['businesses'] ?? []) as $b) {
            $ids = array_values(array_intersect(array_map('intval', (array) ($b['result_ids'] ?? [])), $validIds));
            if ($ids === []) {
                continue;
            }
            $businesses[] = [
                'label' => Str::limit((string) ($b['label'] ?? $project->business_name), 120),
                'locality' => Str::limit((string) ($b['locality'] ?? ''), 160),
                'detail' => Str::limit((string) ($b['distinguishing_detail'] ?? ''), 200),
                'result_ids' => $ids,
                'matches_owner' => (bool) ($b['matches_owner_material'] ?? false),
                'match_reason' => Str::limit((string) ($b['match_reason'] ?? ''), 200),
            ];
        }

        return $this->applyHardEvidence($businesses, $ownerSources, $searchResults);
    }

    /**
     * Don't rely on the model alone: if an owner link or phone number literally
     * appears in a business's results, that business matches.
     *
     * @param  list<array{label: string, locality: string, detail: string, result_ids: list<int>, matches_owner: bool, match_reason: string}>  $businesses
     * @param  Collection<int, Source>  $ownerSources
     * @param  Collection<int, Source>  $searchResults
     * @return list<array{label: string, locality: string, detail: string, result_ids: list<int>, matches_owner: bool, match_reason: string}>
     */
    private function applyHardEvidence(array $businesses, Collection $ownerSources, Collection $searchResults): array
    {
        $ownerUrls = $ownerSources->pluck('url')->filter()->map(fn ($u) => $this->normalizer->url((string) $u))->all();
        $ownerPhones = [];
        foreach ($ownerSources as $s) {
            preg_match_all('/(?:\+?91[\s-]?)?0?[6-9]\d{4}[\s-]?\d{5}|\b0\d{2,4}[\s-]?\d{6,8}\b/', (string) $s->content, $m);
            foreach ($m[0] as $phone) {
                $ownerPhones[] = $this->normalizer->phone($phone);
            }
        }

        $byId = $searchResults->keyBy('id');
        foreach ($businesses as &$business) {
            foreach ($business['result_ids'] as $id) {
                $result = $byId[$id] ?? null;
                if ($result === null) {
                    continue;
                }
                $url = $this->normalizer->url((string) $result->url);
                $digits = preg_replace('/\D+/', '', (string) ($result->meta['snippet'] ?? '').' '.$result->title) ?? '';
                $urlHit = collect($ownerUrls)->contains(fn (string $u) => $u !== '' && (str_starts_with($url, $u) || str_starts_with($u, $url)));
                $phoneHit = collect($ownerPhones)->contains(fn (string $p) => strlen($p) >= 8 && str_contains($digits, $p));
                if ($urlHit || $phoneHit) {
                    $business['matches_owner'] = true;
                    $business['match_reason'] = $urlHit ? 'Same link as one you provided' : 'Same phone number as your material';
                }
            }
        }

        return $businesses;
    }
}
