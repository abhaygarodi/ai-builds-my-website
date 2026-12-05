<?php

namespace App\Services\Research;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Question;
use App\Models\Source;
use App\Services\Site\SiteGenerator;
use Illuminate\Support\Str;

/**
 * The research → questions → website flow. It is safe to run repeatedly:
 * each step only processes what is still pending, and the run stops
 * whenever the owner must decide something.
 */
class ResearchPipeline
{
    public function __construct(
        private FileIngestor $files,
        private PageFetcher $fetcher,
        private UrlClassifier $classifier,
        private WebSearch $search,
        private EntityResolver $resolver,
        private FactExtractor $extractor,
        private ConflictDetector $conflicts,
        private ContradictionFinder $contradictions,
        private SiteGenerator $generator,
    ) {}

    public function run(Project $project): void
    {
        $project->setStatus(Project::STATUS_RESEARCHING, 'Reading your files');
        $this->ingestFiles($project);

        $project->setStatus(Project::STATUS_RESEARCHING, 'Reading your links');
        $this->fetchOwnerLinks($project);

        if ($project->entity === null) {
            $project->setStatus(Project::STATUS_RESEARCHING, 'Searching the web');
            if (! $this->identifyBusiness($project)) {
                $project->setStatus(Project::STATUS_NEEDS_INPUT, 'We found more than one business with this name');

                return;
            }
        }

        $project->setStatus(Project::STATUS_RESEARCHING, 'Reading web pages about your business');
        $this->fetchChosenResults($project);

        $project->setStatus(Project::STATUS_RESEARCHING, 'Extracting facts');
        $pending = $project->sources()->get()->filter(fn (Source $s) => $s->isUsable() && empty($s->meta['extracted']));
        if ($pending->isNotEmpty()) {
            $counts = $this->extractor->extract($project, $pending);
            $project->log("Found {$counts['accepted']} facts that we could check against their source".($counts['rejected'] ? "; threw away {$counts['rejected']} that the source did not support." : '.'), 'ok');

            if ($counts['accepted'] > 0) {
                $project->setStatus(Project::STATUS_RESEARCHING, 'Looking for contradictions between sources');
                $found = $this->contradictions->find($project);
                if ($found > 0) {
                    $project->log("Found {$found} statement(s) where your sources contradict each other.", 'warn');
                }
            }
        }

        $project->setStatus(Project::STATUS_RESEARCHING, 'Checking for disagreements');
        $open = $this->conflicts->resolve($project);
        if ($open > 0) {
            $project->log("We have {$open} question(s) for you before building the site.", 'warn');
            $project->setStatus(Project::STATUS_NEEDS_INPUT, 'Please answer a few questions');

            return;
        }

        if ($project->sections()->exists()) {
            // Never overwrite a site the owner may have edited; let them pull new facts in per section.
            $project->log('Research updated. Use "Rebuild from facts" or "Regenerate" on a section to use the new information.', 'ok');
            $project->setStatus(Project::STATUS_READY);

            return;
        }

        $this->generate($project);
    }

    public function generate(Project $project): void
    {
        $project->setStatus(Project::STATUS_GENERATING, 'Writing your website');
        $this->generator->generate($project);
        $project->log('Website draft is ready. Review it, edit anything, then publish.', 'ok');
        $project->setStatus(Project::STATUS_READY);
    }

    private function ingestFiles(Project $project): void
    {
        $files = $project->sources()->whereIn('kind', [Source::KIND_PDF, Source::KIND_IMAGE, Source::KIND_TEXT])->where('status', Source::STATUS_PENDING)->get();
        foreach ($files as $source) {
            $this->files->ingest($source);
            $source->refresh();
            $project->log(match ($source->status) {
                Source::STATUS_OK => "Read {$source->original_name}".($source->kind === Source::KIND_IMAGE ? ' ('.str_replace('_', ' ', (string) ($source->meta['image_kind'] ?? 'image')).')' : ''),
                default => "Could not read {$source->original_name}: {$source->status_message}",
            }, $source->status === Source::STATUS_OK ? 'info' : 'warn');
        }
    }

    private function fetchOwnerLinks(Project $project): void
    {
        $links = $project->sources()->where('kind', Source::KIND_LINK)->where('origin', 'owner')->where('status', Source::STATUS_PENDING)->get();
        foreach ($links as $source) {
            $result = $this->fetcher->fetch((string) $source->url);
            $this->storeFetch($source, $result);
            $project->log(match ($result['status']) {
                'ok' => 'Read '.$source->host(),
                'partial' => 'Only partly read '.$source->host().': '.$result['message'],
                'blocked' => 'Could not read '.$source->host().': '.$result['message'],
                default => 'Failed to open '.$source->url.': '.$result['message'],
            }, $result['status'] === 'ok' ? 'info' : 'warn');

            $this->recordOwnerLinkFact($project, $source->refresh());
        }
    }

    /**
     * A link the owner gave us is itself a fact (their Instagram, their site),
     * even when the page behind it cannot be read.
     */
    private function recordOwnerLinkFact(Project $project, Source $source): void
    {
        $platform = (string) $source->platform;
        $key = match (true) {
            $this->classifier->isSocial($platform) => 'social_link',
            $platform === 'website' => 'website',
            default => null,
        };
        if ($key === null) {
            return;
        }

        Fact::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'key' => $key,
            'value' => (string) $source->url,
            'normalized' => app(Normalizer::class)->normalize($key, (string) $source->url),
            'evidence' => 'Link provided by the owner',
            'status' => Fact::STATUS_CANDIDATE,
        ]);
    }

    /**
     * @return bool false when the owner has to pick between businesses
     */
    private function identifyBusiness(Project $project): bool
    {
        if (! config('services.research.search_enabled')) {
            $project->update(['entity' => ['mode' => 'owner_only']]);

            return true;
        }

        $results = $project->sources()->where('kind', Source::KIND_SEARCH_RESULT)->get();
        if ($results->isEmpty()) {
            $query = trim($project->business_name.' '.$project->city);
            $found = $this->search->search($query);
            $project->log($found ? 'Web search for "'.$query.'" returned '.count($found).' results.' : 'Web search returned nothing (or is unavailable); using only what you gave us.', $found ? 'info' : 'warn');
            foreach ($found as $hit) {
                $results->push($project->sources()->create([
                    'kind' => Source::KIND_SEARCH_RESULT,
                    'origin' => 'web',
                    'platform' => $this->classifier->platform($hit['url']),
                    'url' => $hit['url'],
                    'title' => Str::limit($hit['title'], 250),
                    'status' => Source::STATUS_PENDING,
                    'content' => "SEARCH RESULT: {$hit['title']}\n{$hit['snippet']}",
                    'meta' => ['snippet' => $hit['snippet']],
                ]));
            }
        }

        if ($results->isEmpty()) {
            $project->update(['entity' => ['mode' => 'owner_only']]);

            return true;
        }

        $owner = $project->sources()->where('origin', 'owner')->get()->filter(fn (Source $s) => filled($s->content) || filled($s->url));
        $businesses = $this->resolver->identify($project, $owner, $results);

        if ($businesses === []) {
            $project->log('None of the search results were about a business with this name; using only what you gave us.', 'warn');
            $this->chooseEntity($project, null);

            return true;
        }

        $matching = array_values(array_filter($businesses, fn (array $b) => $b['matches_owner']));
        if (count($matching) === 1) {
            $project->log("Matched the web results to \"{$matching[0]['label']}\"".($matching[0]['locality'] ? " ({$matching[0]['locality']})" : '').": {$matching[0]['match_reason']}.", 'ok');
            $this->chooseEntity($project, $matching[0]);

            return true;
        }

        $project->questions()->where('type', Question::TYPE_CHOOSE_BUSINESS)->where('status', Question::STATUS_OPEN)->delete();
        $project->questions()->create([
            'type' => Question::TYPE_CHOOSE_BUSINESS,
            'field' => 'entity',
            'prompt' => count($businesses) === 1
                ? "We found \"{$businesses[0]['label']}\" online. Is this your business?"
                : 'We found '.count($businesses).' businesses called "'.$project->business_name.'". Which one is yours?',
            'help' => count($matching) > 1
                ? 'Your details matched more than one of them, so we need you to choose.'
                : 'Same names are common, so we won\'t guess. Pick yours, or choose "None of these" to build only from what you gave us.',
            'options' => ['businesses' => $businesses],
        ]);
        $project->log('Found '.count($businesses).' possible match(es) for the name — asking you to confirm which is yours.', 'warn');

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $business
     */
    public function chooseEntity(Project $project, ?array $business): void
    {
        $keep = $business['result_ids'] ?? [];
        $project->sources()->where('kind', Source::KIND_SEARCH_RESULT)->whereNotIn('id', $keep ?: [0])
            ->update(['status' => Source::STATUS_EXCLUDED, 'status_message' => 'About a different business (or unrelated).']);

        $project->update(['entity' => $business ? ['mode' => 'matched'] + $business : ['mode' => 'owner_only']]);
    }

    private function fetchChosenResults(Project $project): void
    {
        $max = (int) config('services.research.max_search_pages', 4);
        $ownerUrls = $project->sources()->where('origin', 'owner')->pluck('url')->filter()->map(fn ($u) => rtrim((string) $u, '/'))->all();
        $pending = $project->sources()->where('kind', Source::KIND_SEARCH_RESULT)->where('status', Source::STATUS_PENDING)->orderBy('id')->get();

        $fetched = 0;
        foreach ($pending as $source) {
            $snippetOnly = function (string $why) use ($source): void {
                $source->update(['status' => Source::STATUS_PARTIAL, 'status_message' => $why]);
            };

            if (in_array(rtrim((string) $source->url, '/'), $ownerUrls, true)) {
                $source->update(['status' => Source::STATUS_EXCLUDED, 'status_message' => 'Same as a link you gave us.']);

                continue;
            }
            if ($this->classifier->blockReason((string) $source->platform) !== null) {
                $snippetOnly('Used the search snippet only: '.$this->classifier->blockReason((string) $source->platform));

                continue;
            }
            if ($fetched >= $max) {
                $snippetOnly('Used the search snippet only (page limit reached).');

                continue;
            }

            $fetched++;
            $result = $this->fetcher->fetch((string) $source->url);
            if (in_array($result['status'], ['ok', 'partial'], true) && filled($result['content'])) {
                $result['content'] = $source->content."\n".$result['content'];
                $this->storeFetch($source, $result);
                $project->log('Read '.$source->host(), 'info');
            } else {
                $snippetOnly('Page could not be read ('.($result['message'] ?? 'unknown').'); used the search snippet only.');
                $project->log('Could not read '.$source->host().' — '.($result['message'] ?? 'unknown error'), 'warn');
            }
        }
    }

    /**
     * @param  array{status: string, message: ?string, final_url: string, title: ?string, content: ?string, meta: array<string, mixed>}  $result
     */
    private function storeFetch(Source $source, array $result): void
    {
        $source->update([
            'status' => match ($result['status']) {
                'ok' => Source::STATUS_OK,
                'partial' => Source::STATUS_PARTIAL,
                'blocked' => Source::STATUS_BLOCKED,
                default => Source::STATUS_FAILED,
            },
            'status_message' => $result['message'] ? Str::limit($result['message'], 490) : null,
            'title' => $result['title'] ? Str::limit($result['title'], 250) : $source->title,
            'platform' => $result['meta']['platform'] ?? $source->platform,
            'content' => $result['content'],
            'meta' => array_merge($source->meta ?? [], $result['meta'], ['final_url' => $result['final_url']]),
            'fetched_at' => now(),
        ]);
    }
}
