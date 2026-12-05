<?php

namespace App\Services\Research;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Question;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Collection;

/**
 * Free-text facts can disagree without having different "values": one site
 * says "Pure vegetarian", another says "serves veg and non-veg". Exact
 * comparison can't see that, so one AI pass looks for statements that cannot
 * both be true, and each one becomes a question for the owner.
 */
class ContradictionFinder
{
    private const KEYS = ['highlight', 'description', 'category', 'service', 'area_served', 'owner_name'];

    private const SYSTEM = <<<'TXT'
You check facts about one business, collected from different sources, for CONTRADICTIONS.
A contradiction = two statements that cannot both be true at the same time
(e.g. "pure vegetarian" vs "serves chicken"; "home delivery available" vs "no delivery"; "founded 1940" vs "founded 1962").
NOT contradictions: different wording of the same thing, different items on a menu, one source being more detailed, opinions.
Only report clear contradictions. Return an empty list if there are none.
TXT;

    public function __construct(private GeminiClient $ai) {}

    /**
     * @return int Number of new questions created.
     */
    public function find(Project $project): int
    {
        $facts = $project->facts()
            ->whereIn('key', self::KEYS)
            ->where('status', '!=', Fact::STATUS_REJECTED)
            ->with('source')
            ->orderBy('id')
            ->limit(150)
            ->get();

        // A contradiction needs at least two different sources.
        if ($facts->pluck('source_id')->unique()->count() < 2) {
            return 0;
        }

        $lines = $facts->map(fn (Fact $f) => "F{$f->id} (source S{$f->source_id}) [{$f->key}] {$f->value}")->implode("\n");
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'contradictions' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'topic' => ['type' => 'STRING', 'description' => 'Short question to ask the owner, e.g. "Do you serve non-vegetarian food?"'],
                            'side_a_fact_ids' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']],
                            'side_b_fact_ids' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']],
                        ],
                        'required' => ['topic', 'side_a_fact_ids', 'side_b_fact_ids'],
                    ],
                ],
            ],
            'required' => ['contradictions'],
        ];

        $result = $this->ai->json('find_contradictions', self::SYSTEM, [GeminiClient::textPart("Business: {$project->business_name}\n\nFACTS:\n{$lines}")], $schema, $project->id, 0.0);

        $byId = $facts->keyBy('id');
        $created = 0;
        foreach ((array) ($result['contradictions'] ?? []) as $c) {
            $a = $this->pick($byId, (array) ($c['side_a_fact_ids'] ?? []));
            $b = $this->pick($byId, (array) ($c['side_b_fact_ids'] ?? []));
            if ($a->isEmpty() || $b->isEmpty() || $a->pluck('id')->intersect($b->pluck('id'))->isNotEmpty()) {
                continue;
            }

            $field = 'contradiction:'.min($a->min('id'), $b->min('id'));
            if ($project->questions()->where('field', $field)->exists()) {
                continue;
            }

            $project->questions()->create([
                'type' => Question::TYPE_CONFLICT,
                'field' => $field,
                'prompt' => 'Your sources contradict each other: '.trim((string) ($c['topic'] ?? 'which is true?')),
                'help' => 'Pick the statement that is true, type the correct version, or leave both off the website.',
                'options' => [
                    'multi' => false,
                    'key' => $a->first()->key,
                    'recommended' => null,
                    'choices' => [$this->choice($a), $this->choice($b)],
                ],
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * @param  Collection<int, Fact>  $byId
     * @param  array<int, mixed>  $ids
     * @return Collection<int, Fact>
     */
    private function pick(Collection $byId, array $ids): Collection
    {
        return collect($ids)->map(fn ($id) => $byId[(int) $id] ?? null)->filter()->values();
    }

    /**
     * @param  Collection<int, Fact>  $facts
     * @return array{value: string, fact_ids: list<int>, sources: list<string>}
     */
    private function choice(Collection $facts): array
    {
        $describe = app(ConflictDetector::class);

        return [
            'value' => $facts->pluck('value')->unique()->implode(' / '),
            'fact_ids' => $facts->pluck('id')->all(),
            'sources' => $facts->map(fn (Fact $f) => $describe->describeSource($f->source))->unique()->values()->all(),
        ];
    }
}
