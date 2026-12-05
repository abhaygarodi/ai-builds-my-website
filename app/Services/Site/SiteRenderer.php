<?php

namespace App\Services\Site;

use App\Models\Project;
use App\Models\Section;
use Illuminate\Contracts\View\View;

/**
 * Renders a site either from the live draft (preview) or from the frozen
 * snapshot taken at publish time (public URL), using the same template.
 */
class SiteRenderer
{
    public function __construct(private SectionBuilder $builder) {}

    /**
     * Freeze the current draft so later edits don't leak onto the live site.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Project $project): array
    {
        return [
            'business_name' => $project->business_name,
            'city' => $project->city,
            'theme' => $project->theme,
            'sections' => $project->sections()->where('enabled', true)->get()
                ->map(fn (Section $s) => ['type' => $s->type, 'content' => $s->content])
                ->values()
                ->all(),
            'taken_at' => now()->toIso8601String(),
        ];
    }

    public function render(Project $project, bool $fromSnapshot): View
    {
        $data = $fromSnapshot ? ($project->published_snapshot ?? []) : $this->snapshot($project);
        $theme = Themes::get($data['theme'] ?? null);
        $sections = $data['sections'] ?? [];
        $byType = collect($sections)->keyBy('type');
        $hero = $byType['hero']['content'] ?? [];
        $contact = $byType['contact']['content'] ?? [];
        $about = $byType['about']['content'] ?? [];
        // Derive the call-to-action from the contact details as they are now, so edits flow through.
        $hero['cta'] = $this->builder->primaryAction($contact);

        $description = trim((string) ($hero['subheadline'] ?? '')) ?: trim((string) ($about['body'] ?? ''));

        return view('site.page', [
            'project' => $project,
            'name' => $data['business_name'] ?? $project->business_name,
            'city' => $data['city'] ?? $project->city,
            'theme' => $theme,
            'sections' => $sections,
            'contact' => $contact,
            'hero' => $hero,
            'metaDescription' => mb_substr($description, 0, 160),
            'jsonLd' => $this->jsonLd($data['business_name'] ?? $project->business_name, $contact, $description),
            'isPreview' => ! $fromSnapshot,
            'mediaUrl' => fn (?int $sourceId) => $sourceId ? route('media.show', [$project, $sourceId]) : null,
        ]);
    }

    /**
     * schema.org LocalBusiness built only from the contact section.
     *
     * @param  array<string, mixed>  $contact
     */
    private function jsonLd(string $name, array $contact, string $description): string
    {
        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $name,
            'description' => $description ?: null,
            'telephone' => $contact['phones'][0] ?? null,
            'email' => $contact['emails'][0] ?? null,
            'address' => $contact['address'] ?? null,
            'openingHours' => $contact['hours'] ?? null,
            'sameAs' => collect($contact['socials'] ?? [])->pluck('url')->all() ?: null,
        ]);

        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    }
}
