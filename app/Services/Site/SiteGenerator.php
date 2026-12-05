<?php

namespace App\Services\Site;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Section;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns confirmed facts into website sections. The AI only writes wording
 * for hero/about/services/highlights, from a numbered fact list, and every
 * sentence it writes passes through the ClaimChecker.
 */
class SiteGenerator
{
    private const SYSTEM = <<<'TXT'
You write the text of a small business's one-page website, in clear simple English.
ABSOLUTE RULE: use ONLY the numbered facts given. Never add anything that is not in the facts:
- no numbers, years, prices, phone numbers, ratings, awards, "since", "best", "famous", "authentic", "fresh", "quality", "experienced", "trusted", customer counts, or claims about taste/quality, unless those exact words are in the facts;
- no invented services, dishes, team members, history or locations.
It is fine to be plain. Short and true beats impressive and false.
If facts are thin, write less: a short headline and one or two sentences is fine. Leave a field empty rather than invent.
Do not include contact details, prices or opening hours in the copy — the page shows them separately.
Write in the business's voice ("we") only if the facts come from the owner; otherwise use the business name.
TXT;

    public function __construct(
        private GeminiClient $ai,
        private SectionBuilder $builder,
        private ClaimChecker $checker,
    ) {}

    public function generate(Project $project): void
    {
        $facts = $project->confirmedFacts();
        $copy = $this->writeCopy($project, $facts, null, null, null);
        $corpus = $this->corpus($facts);
        $contact = $this->builder->contact($project, $facts);

        $theme = in_array($copy['theme'] ?? null, Themes::names(), true) ? $copy['theme'] : 'ocean';

        $sections = [];
        $sections[] = ['type' => 'hero', ...$this->checkedHero($copy['hero'] ?? [], $corpus, $project, $contact)];
        $sections[] = ['type' => 'about', ...$this->checkedAbout($copy['about'] ?? [], $corpus)];
        $sections[] = ['type' => 'services', ...$this->checkedServices($copy['services'] ?? [], $corpus)];
        $sections[] = ['type' => 'highlights', ...$this->checkedHighlights($copy['highlights'] ?? [], $corpus)];
        $sections[] = ['type' => 'pricing', 'content' => $this->builder->pricing($facts, $copy['pricing_title'] ?? null), 'warnings' => []];
        $sections[] = ['type' => 'gallery', 'content' => $this->builder->gallery($project), 'warnings' => []];
        $sections[] = ['type' => 'contact', 'content' => $contact, 'warnings' => []];

        DB::transaction(function () use ($project, $sections, $theme): void {
            $project->sections()->delete();
            foreach ($sections as $i => $section) {
                $project->sections()->create([
                    'type' => $section['type'],
                    'position' => $i,
                    'enabled' => $this->hasContent($section['type'], $section['content']),
                    'content' => $section['content'],
                    'warnings' => $section['warnings'] ?: null,
                ]);
            }
            $project->update(['theme' => $project->theme ?: $theme]);
        });
    }

    /**
     * Rewrite one section, optionally following the owner's instruction
     * ("shorter", "more formal", "mention home delivery first").
     */
    public function regenerateSection(Section $section, ?string $instruction): void
    {
        $project = $section->project;
        $facts = $project->confirmedFacts();
        $corpus = $this->corpus($facts);

        if (! $section->isAiWritten()) {
            $content = match ($section->type) {
                'contact' => $this->builder->contact($project, $facts),
                'pricing' => $this->builder->pricing($facts, $section->content['title'] ?? null),
                'gallery' => $this->builder->gallery($project),
                default => $section->content,
            };
            $section->replaceContent($content, 'Rebuilt from facts');
            $section->update(['warnings' => null]);

            return;
        }

        $copy = $this->writeCopy($project, $facts, $section->type, $section->content, $instruction);
        $contact = $this->builder->contact($project, $facts);

        $result = match ($section->type) {
            'hero' => $this->checkedHero($copy['hero'] ?? [], $corpus, $project, $contact),
            'about' => $this->checkedAbout($copy['about'] ?? [], $corpus),
            'services' => $this->checkedServices($copy['services'] ?? [], $corpus),
            'highlights' => $this->checkedHighlights($copy['highlights'] ?? [], $corpus),
        };

        $section->replaceContent($result['content'], $instruction ? 'Regenerated: '.Str::limit($instruction, 80) : 'Regenerated');
        $section->update(['warnings' => $result['warnings'] ?: null]);
    }

    /**
     * @param  array<string, list<Fact>>  $facts
     * @param  array<string, mixed>|null  $current
     * @return array<string, mixed>
     */
    private function writeCopy(Project $project, array $facts, ?string $only, ?array $current, ?string $instruction): array
    {
        $lines = [];
        foreach ($facts as $key => $group) {
            if (in_array($key, ['phone', 'whatsapp', 'email', 'website', 'social_link'], true)) {
                continue;
            }
            foreach ($group as $fact) {
                $extra = $key === 'price_item' ? ' ('.($fact->meta['price'] ?? '').')' : '';
                $lines[] = "F{$fact->id} [{$key}] {$fact->value}{$extra}";
            }
        }
        $lines = array_slice($lines, 0, 220);
        $ownerVoice = collect($facts)->flatten()->contains(fn (Fact $f) => ($f->source?->trustRank() ?? 0) >= 3);

        $prompt = "Business name: {$project->business_name}\nCity: ".($project->city ?: 'not given')
            ."\nFacts come mostly from: ".($ownerVoice ? 'the owner' : 'public web pages')
            ."\n\nFACTS:\n".($lines ? implode("\n", $lines) : '(only the name and city are known)');

        if ($only !== null) {
            $prompt .= "\n\nRewrite ONLY the \"{$only}\" part. Its current text is:\n".json_encode($current, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                ."\nOwner's instruction: ".($instruction ?: 'write a fresh alternative version')
                ."\nFollow the instruction only as far as the facts allow. Return the other parts empty.";
        } else {
            $prompt .= "\n\nChoose a theme from:\n".Themes::promptList();
        }

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'theme' => ['type' => 'STRING', 'enum' => Themes::names()],
                'hero' => ['type' => 'OBJECT', 'properties' => [
                    'headline' => ['type' => 'STRING', 'description' => 'Max 8 words. May simply be the business name plus what it is.'],
                    'subheadline' => ['type' => 'STRING', 'description' => 'One sentence, max 25 words.'],
                ]],
                'about' => ['type' => 'OBJECT', 'properties' => [
                    'title' => ['type' => 'STRING'],
                    'body' => ['type' => 'STRING', 'description' => '2–5 sentences, facts only.'],
                ]],
                'services' => ['type' => 'OBJECT', 'properties' => [
                    'title' => ['type' => 'STRING'],
                    'intro' => ['type' => 'STRING'],
                    'items' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                        'name' => ['type' => 'STRING'],
                        'description' => ['type' => 'STRING', 'description' => 'Only from facts; empty if the facts say nothing about it.'],
                    ], 'required' => ['name']]],
                ]],
                'highlights' => ['type' => 'OBJECT', 'properties' => [
                    'title' => ['type' => 'STRING'],
                    'items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Short stated features, max 6.'],
                ]],
                'pricing_title' => ['type' => 'STRING', 'description' => 'e.g. "Menu" for food places, "Prices" otherwise.'],
            ],
        ];

        // Without required fields the model sometimes returns an almost empty object
        // even when facts are plentiful. Require every part, or the part being rewritten.
        $schema['properties']['hero']['required'] = ['headline', 'subheadline'];
        $schema['properties']['about']['required'] = ['title', 'body'];
        $schema['properties']['services']['required'] = ['title', 'intro', 'items'];
        $schema['properties']['highlights']['required'] = ['title', 'items'];
        $schema['required'] = $only !== null ? [$only] : ['theme', 'hero', 'about', 'services', 'highlights', 'pricing_title'];

        $prompt .= "\n\nUse the facts fully: every [service] fact should normally appear as a services item, and stated [highlight] facts as highlights.";

        return $this->ai->json($only ? 'regenerate_'.$only : 'write_site', self::SYSTEM, [GeminiClient::textPart($prompt)], $schema, $project->id, $only ? 0.7 : 0.4);
    }

    /**
     * @param  array<string, mixed>  $hero
     * @param  array<string, mixed>  $contact
     * @return array{content: array<string, mixed>, warnings: list<string>}
     */
    private function checkedHero(array $hero, string $corpus, Project $project, array $contact): array
    {
        $warnings = [];
        $headline = trim((string) ($hero['headline'] ?? ''));
        if ($headline === '' || ($problem = $this->checker->problem($headline, $corpus.' '.$project->business_name.' '.$project->city, 0.4)) !== null) {
            if ($headline !== '') {
                $warnings[] = "Replaced the AI headline \"{$headline}\" because it {$problem}.";
            }
            $headline = $project->business_name;
        }

        $sub = $this->checker->clean((string) ($hero['subheadline'] ?? ''), $corpus.' '.$project->city, 0.5);
        foreach ($sub['removed'] as $s) {
            $warnings[] = "Removed unverified line: \"{$s}\"";
        }

        return [
            'content' => [
                'headline' => Str::limit($headline, 90, ''),
                'subheadline' => $sub['text'],
                'cta' => $this->builder->primaryAction($contact),
                'image_source_id' => $this->builder->heroImageId($project),
                'logo_source_id' => $this->builder->logoId($project),
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<string, mixed>  $about
     * @return array{content: array<string, mixed>, warnings: list<string>}
     */
    private function checkedAbout(array $about, string $corpus): array
    {
        $body = $this->checker->clean((string) ($about['body'] ?? ''), $corpus);

        return [
            'content' => ['title' => trim((string) ($about['title'] ?? '')) ?: 'About us', 'body' => $body['text']],
            'warnings' => array_map(fn (string $s) => "Removed unverified sentence: \"{$s}\"", $body['removed']),
        ];
    }

    /**
     * @param  array<string, mixed>  $services
     * @return array{content: array<string, mixed>, warnings: list<string>}
     */
    private function checkedServices(array $services, string $corpus): array
    {
        $warnings = [];
        $items = [];
        foreach ((array) ($services['items'] ?? []) as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            if ($this->checker->problem($name, $corpus, 0.6) !== null) {
                $warnings[] = "Dropped \"{$name}\": not found in your facts.";

                continue;
            }
            $description = $this->checker->clean((string) ($item['description'] ?? ''), $corpus, 0.6);
            foreach ($description['removed'] as $s) {
                $warnings[] = "Removed unverified description for {$name}: \"{$s}\"";
            }
            $items[] = ['name' => $name, 'description' => $description['text']];
        }

        $intro = $this->checker->clean((string) ($services['intro'] ?? ''), $corpus);

        return [
            'content' => ['title' => trim((string) ($services['title'] ?? '')) ?: 'What we offer', 'intro' => $intro['text'], 'items' => array_slice($items, 0, 24)],
            'warnings' => array_merge($warnings, array_map(fn (string $s) => "Removed unverified sentence: \"{$s}\"", $intro['removed'])),
        ];
    }

    /**
     * @param  array<string, mixed>  $highlights
     * @return array{content: array<string, mixed>, warnings: list<string>}
     */
    private function checkedHighlights(array $highlights, string $corpus): array
    {
        $warnings = [];
        $items = [];
        foreach ((array) ($highlights['items'] ?? []) as $item) {
            $item = trim((string) $item);
            if ($item === '') {
                continue;
            }
            $problem = $this->checker->problem($item, $corpus, 0.6);
            if ($problem !== null) {
                $warnings[] = "Dropped highlight \"{$item}\": it {$problem}.";

                continue;
            }
            $items[] = $item;
        }

        return [
            'content' => ['title' => trim((string) ($highlights['title'] ?? '')) ?: 'Why visit us', 'items' => array_slice($items, 0, 6)],
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<string, list<Fact>>  $facts
     */
    public function corpus(array $facts): string
    {
        return collect($facts)->flatten()
            ->map(fn (Fact $f) => $f->value.' '.($f->meta['price'] ?? '').' '.($f->meta['category'] ?? '').' '.$f->evidence)
            ->implode(' ');
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function hasContent(string $type, array $content): bool
    {
        return match ($type) {
            'hero' => true,
            'about' => filled($content['body'] ?? null),
            'services' => filled($content['items'] ?? []),
            'highlights' => filled($content['items'] ?? []),
            'pricing' => filled($content['groups'] ?? []),
            'gallery' => filled($content['images'] ?? []),
            'contact' => true,
            default => false,
        };
    }
}
