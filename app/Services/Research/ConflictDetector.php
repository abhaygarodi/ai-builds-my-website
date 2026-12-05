<?php

namespace App\Services\Research;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Question;
use App\Models\Source;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Decides which candidate facts can be confirmed automatically and which
 * need the owner: disagreements between sources, essential info nobody
 * mentioned, and links we were not allowed to read.
 */
class ConflictDetector
{
    /**
     * Keys where a business can legitimately have several values, so the
     * owner may tick more than one option.
     *
     * @var list<string>
     */
    private const MULTI_SELECT = ['phone', 'whatsapp', 'email'];

    public function __construct(private Normalizer $normalizer) {}

    /**
     * @return int Number of open questions after resolving.
     */
    public function resolve(Project $project): int
    {
        // Facts that are part of an open contradiction question wait for the owner.
        $held = $project->questions()
            ->where('status', Question::STATUS_OPEN)
            ->where('field', 'like', 'contradiction:%')
            ->get()
            ->flatMap(fn (Question $q) => collect($q->options['choices'] ?? [])->pluck('fact_ids')->flatten())
            ->map(fn ($id) => (int) $id)
            ->all();

        $facts = $project->facts()->where('status', '!=', Fact::STATUS_REJECTED)->whereNotIn('id', $held ?: [0])->with('source')->get();

        foreach (Fact::SINGLE_VALUE_KEYS as $key) {
            $this->resolveSingleValueKey($project, $facts->where('key', $key)->values());
        }

        $this->resolvePrices($project, $facts->where('key', 'price_item')->values());

        $multi = array_diff(array_keys(Fact::KEYS), Fact::SINGLE_VALUE_KEYS, ['price_item']);
        foreach ($multi as $key) {
            $this->dedupeAndConfirm($facts->where('key', $key)->values());
        }

        $this->askAboutBlockedSources($project);
        $this->askForMissingEssentials($project);

        return $project->questions()->where('status', Question::STATUS_OPEN)->count();
    }

    /**
     * @param  Collection<int, Fact>  $facts
     */
    private function resolveSingleValueKey(Project $project, Collection $facts): void
    {
        if ($facts->where('status', Fact::STATUS_CANDIDATE)->isEmpty()) {
            return;
        }

        $clusters = $this->cluster($facts);

        if (count($clusters) === 1) {
            $this->confirm($clusters[0]);
            $this->closeOpenQuestion($project, $facts->first()->key);

            return;
        }

        // The owner already kept every one of these values (e.g. two phone numbers).
        $isKept = fn (Collection $cluster): bool => $cluster->contains(fn (Fact $f) => $f->status === Fact::STATUS_CONFIRMED);
        if (collect($clusters)->every($isKept)) {
            foreach ($clusters as $cluster) {
                $this->confirm($cluster);
            }

            return;
        }

        // Something the owner typed into this app beats every other source.
        $ownerTyped = collect($clusters)->filter(fn (Collection $c) => $c->contains(fn (Fact $f) => $f->source?->kind === Source::KIND_OWNER_ANSWER));
        if ($ownerTyped->count() === 1) {
            $winner = $ownerTyped->first();
            $this->confirm($winner);
            foreach ($clusters as $cluster) {
                if ($cluster !== $winner) {
                    $this->reject($cluster, 'You gave a different value.');
                }
            }

            return;
        }

        $key = $facts->first()->key;
        $label = Str::lower(Fact::KEYS[$key]);
        $options = [];
        $bestRank = 0;
        $recommended = null;
        foreach ($clusters as $i => $cluster) {
            $rank = $cluster->max(fn (Fact $f) => $f->source?->trustRank() ?? 0);
            $display = $cluster->sortByDesc(fn (Fact $f) => $f->source?->trustRank() ?? 0)->first();
            $options[] = [
                'value' => $display->value,
                'fact_ids' => $cluster->pluck('id')->all(),
                'sources' => $cluster->map(fn (Fact $f) => $this->describeSource($f->source))->unique()->values()->all(),
            ];
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $recommended = $i;
            } elseif ($rank === $bestRank) {
                $recommended = null;
            }
        }

        $multiSelect = in_array($key, self::MULTI_SELECT, true);
        $this->upsertQuestion($project, Question::TYPE_CONFLICT, $key, [
            'prompt' => $multiSelect
                ? "We found different {$label}s for your business. Which should appear on the website?"
                : "Your sources disagree about your {$label}. Which one is correct?",
            'help' => $multiSelect
                ? 'Tick every one that is current. Untick anything outdated.'
                : 'Pick the correct one, type the right value, or leave it off the website.',
            'options' => ['multi' => $multiSelect, 'choices' => $options, 'recommended' => $recommended],
        ]);
    }

    /**
     * Prices: the owner's own price list wins over menus found on the web.
     * When equally trusted sources give different prices we keep the most
     * trusted one and log it, rather than flooding the owner with questions.
     *
     * @param  Collection<int, Fact>  $facts
     */
    private function resolvePrices(Project $project, Collection $facts): void
    {
        if ($facts->where('status', Fact::STATUS_CANDIDATE)->isEmpty()) {
            return;
        }

        $ownerHasPrices = $facts->contains(fn (Fact $f) => ($f->source?->trustRank() ?? 0) >= 3);
        if ($ownerHasPrices) {
            $web = $facts->filter(fn (Fact $f) => ($f->source?->trustRank() ?? 0) < 3);
            $this->reject($web, 'Your own price list is used instead of prices found online.');
            if ($web->isNotEmpty()) {
                $project->log("Used prices from your own files; ignored {$web->count()} prices found online (they are often out of date).");
            }
            $facts = $facts->diff($web);
        }

        $groups = $facts->groupBy(fn (Fact $f) => $f->normalized.'|'.$this->normalizer->text((string) ($f->meta['category'] ?? '')));
        foreach ($groups as $group) {
            $byPrice = $group->groupBy(fn (Fact $f) => $this->normalizer->text((string) ($f->meta['price'] ?? '')));
            if ($byPrice->count() === 1) {
                $this->confirm($group);

                continue;
            }
            $best = $byPrice->sortByDesc(fn (Collection $c) => $c->max(fn (Fact $f) => $f->source?->trustRank() ?? 0))->first();
            $this->confirm($best);
            $losers = $group->diff($best);
            $this->reject($losers, 'A more trusted source gives a different price.');
            $project->log("Sources disagree on the price of \"{$best->first()->value}\"; used {$best->first()->meta['price']} from ".$this->describeSource($best->first()->source).'.', 'warn');
        }
    }

    /**
     * @param  Collection<int, Fact>  $facts
     */
    private function dedupeAndConfirm(Collection $facts): void
    {
        $kept = [];
        foreach ($facts->sortByDesc(fn (Fact $f) => $f->source?->trustRank() ?? 0) as $fact) {
            if ($fact->status !== Fact::STATUS_CANDIDATE) {
                $kept[] = $fact;

                continue;
            }
            $duplicate = collect($kept)->first(fn (Fact $k) => $k->normalized === $fact->normalized);
            if ($duplicate !== null) {
                $fact->update(['status' => Fact::STATUS_REJECTED, 'status_reason' => 'Duplicate of another source.']);

                continue;
            }
            $fact->update(['status' => Fact::STATUS_CONFIRMED, 'status_reason' => null]);
            $kept[] = $fact;
        }
    }

    /**
     * Group facts whose values mean the same thing.
     *
     * @param  Collection<int, Fact>  $facts
     * @return list<Collection<int, Fact>>
     */
    public function cluster(Collection $facts): array
    {
        /** @var list<Collection<int, Fact>> $clusters */
        $clusters = [];
        foreach ($facts as $fact) {
            $placed = false;
            foreach ($clusters as $cluster) {
                $head = $cluster->first();
                $same = $fact->key === 'address'
                    ? $this->normalizer->sameAddress($head->value, $fact->value)
                    : $head->normalized === $fact->normalized;
                if ($same) {
                    $cluster->push($fact);
                    $placed = true;
                    break;
                }
            }
            if (! $placed) {
                $clusters[] = collect([$fact]);
            }
        }

        return $clusters;
    }

    private function askAboutBlockedSources(Project $project): void
    {
        $blocked = $project->sources()
            ->where('origin', 'owner')
            ->where('kind', Source::KIND_LINK)
            ->whereIn('status', [Source::STATUS_BLOCKED, Source::STATUS_PARTIAL])
            ->get();

        foreach ($blocked as $source) {
            $field = 'source:'.$source->id;
            if ($project->questions()->where('field', $field)->exists()) {
                continue;
            }
            $platform = Str::headline(str_replace('_', ' ', (string) $source->platform));
            $project->questions()->create([
                'type' => Question::TYPE_BLOCKED_SOURCE,
                'field' => $field,
                'prompt' => "We couldn't read your {$platform} link. Want to paste the useful parts?",
                'help' => ($source->status_message ? $source->status_message.' ' : '').'Copy your bio, address, hours or anything else from '.$source->url.' into the box, or skip. The link itself will still be shown on your website.',
                'options' => ['source_id' => $source->id, 'url' => $source->url],
            ]);
        }
    }

    private function askForMissingEssentials(Project $project): void
    {
        $confirmedKeys = $project->facts()->where('status', Fact::STATUS_CONFIRMED)->distinct()->pluck('key')->all();
        $pendingKeys = $project->facts()->where('status', Fact::STATUS_CANDIDATE)->distinct()->pluck('key')->all();
        $known = array_merge($confirmedKeys, $pendingKeys);
        $has = fn (array $keys): bool => array_intersect($keys, $known) !== [];

        $asks = [
            'contact' => [['phone', 'whatsapp', 'email'], 'How should customers contact you?', 'We could not find a phone number or email in any source. We will not make one up.', [['name' => 'phone', 'label' => 'Phone'], ['name' => 'email', 'label' => 'Email']]],
            'description' => [['description', 'service', 'category'], 'In a sentence or two, what does your business do?', 'Nothing we read describes the business, so we need your words.', [['name' => 'description', 'label' => 'Description', 'textarea' => true]]],
            'address' => [['address', 'area_served'], 'Where can customers find you?', 'Give your address, or the areas you serve if you have no shop.', [['name' => 'address', 'label' => 'Address'], ['name' => 'area_served', 'label' => 'Areas served']]],
            'hours' => [['hours'], 'What are your opening hours?', 'Example: Mon–Sat 9am–8pm, Sunday closed.', [['name' => 'hours', 'label' => 'Opening hours']]],
        ];

        foreach ($asks as $field => [$keys, $prompt, $help, $inputs]) {
            // Already known, or the owner already decided about it (e.g. "leave it off") — don't ask again.
            if ($has($keys) || $project->questions()->whereIn('field', [$field, ...$keys])->exists()) {
                continue;
            }
            $project->questions()->create([
                'type' => Question::TYPE_MISSING,
                'field' => $field,
                'prompt' => $prompt,
                'help' => $help,
                'options' => ['inputs' => $inputs],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertQuestion(Project $project, string $type, string $field, array $attributes): void
    {
        $project->questions()->where('type', $type)->where('field', $field)->where('status', Question::STATUS_OPEN)->delete();
        $project->questions()->create(array_merge(['type' => $type, 'field' => $field], $attributes));
    }

    private function closeOpenQuestion(Project $project, string $field): void
    {
        $project->questions()->where('type', Question::TYPE_CONFLICT)->where('field', $field)->where('status', Question::STATUS_OPEN)->delete();
    }

    /**
     * @param  Collection<int, Fact>  $facts
     */
    private function confirm(Collection $facts): void
    {
        Fact::whereIn('id', $facts->pluck('id'))->update(['status' => Fact::STATUS_CONFIRMED, 'status_reason' => null]);
        $facts->each(fn (Fact $f) => $f->status = Fact::STATUS_CONFIRMED);
    }

    /**
     * @param  Collection<int, Fact>  $facts
     */
    private function reject(Collection $facts, string $reason): void
    {
        Fact::whereIn('id', $facts->pluck('id'))->update(['status' => Fact::STATUS_REJECTED, 'status_reason' => $reason]);
        $facts->each(fn (Fact $f) => $f->status = Fact::STATUS_REJECTED);
    }

    public function describeSource(?Source $source): string
    {
        if ($source === null) {
            return 'unknown source';
        }

        return match (true) {
            $source->kind === Source::KIND_OWNER_ANSWER => 'your answer',
            $source->kind === Source::KIND_OWNER_NOTE => 'your notes',
            in_array($source->kind, [Source::KIND_PDF, Source::KIND_IMAGE, Source::KIND_TEXT], true) => 'your file '.$source->original_name,
            default => ($source->origin === 'owner' ? 'your link ' : '').($source->host() ?? 'web'),
        };
    }
}
