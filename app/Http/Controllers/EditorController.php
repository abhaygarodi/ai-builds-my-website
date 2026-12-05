<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateWebsite;
use App\Models\Project;
use App\Models\Section;
use App\Services\Site\SiteGenerator;
use App\Services\Site\SiteRenderer;
use App\Services\Site\Themes;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class EditorController extends Controller
{
    public function edit(Project $project): View|RedirectResponse
    {
        if (! $project->sections()->exists()) {
            return redirect()->route('projects.show', $project);
        }

        return view('editor.edit', [
            'project' => $project,
            'sections' => $project->sections()->withCount('revisions')->get(),
            'themes' => Themes::ALL,
            'imageSources' => $project->sources()->where('kind', 'file_image')->where('status', 'ok')->get(),
        ]);
    }

    public function preview(Project $project, SiteRenderer $renderer): ViewContract
    {
        return $renderer->render($project, false);
    }

    public function update(Request $request, Project $project, Section $section): RedirectResponse
    {
        $content = $this->contentFromForm($section, $request);
        $section->replaceContent($content, 'Edited by you');
        $section->update(['warnings' => null]);

        return $this->backTo($project, $section, 'Saved.');
    }

    public function regenerate(Request $request, Project $project, Section $section, SiteGenerator $generator): RedirectResponse
    {
        $request->validate(['instruction' => ['nullable', 'string', 'max:300']]);

        try {
            $generator->regenerateSection($section, $request->input('instruction'));
        } catch (Throwable $e) {
            return $this->backTo($project, $section, null, 'Could not regenerate: '.Str::limit($e->getMessage(), 200));
        }

        return $this->backTo($project, $section, $section->isAiWritten() ? 'Rewritten. Not happy? Use Undo.' : 'Rebuilt from your confirmed facts.');
    }

    public function undo(Project $project, Section $section): RedirectResponse
    {
        $revision = $section->revisions()->first();
        if ($revision === null) {
            return $this->backTo($project, $section, null, 'Nothing to undo.');
        }

        $section->update(['content' => $revision->content, 'warnings' => null]);
        $revision->delete();

        return $this->backTo($project, $section, 'Undone.');
    }

    public function toggle(Project $project, Section $section): RedirectResponse
    {
        $section->update(['enabled' => ! $section->enabled]);

        return $this->backTo($project, $section, $section->enabled ? 'Section shown.' : 'Section hidden.');
    }

    public function move(Request $request, Project $project, Section $section): RedirectResponse
    {
        $request->validate(['direction' => ['required', 'in:up,down']]);
        $sections = $project->sections()->get()->values();
        $index = $sections->search(fn (Section $s) => $s->id === $section->id);
        $swapWith = $request->input('direction') === 'up' ? $index - 1 : $index + 1;

        // The header always stays first.
        if ($section->type !== 'hero' && isset($sections[$swapWith]) && $sections[$swapWith]->type !== 'hero') {
            $order = $sections->all();
            [$order[$index], $order[$swapWith]] = [$order[$swapWith], $order[$index]];
            foreach ($order as $position => $s) {
                $s->update(['position' => $position]);
            }
        }

        return $this->backTo($project, $section);
    }

    public function theme(Request $request, Project $project): RedirectResponse
    {
        $request->validate(['theme' => ['required', Rule::in(Themes::names())]]);
        $project->update(['theme' => $request->input('theme')]);

        return redirect()->route('projects.editor', $project)->with('status', 'Theme changed.');
    }

    public function regenerateAll(Project $project): RedirectResponse
    {
        if (! $project->isBusy()) {
            $project->setStatus(Project::STATUS_GENERATING, 'Rewriting the whole site');
            GenerateWebsite::dispatch($project);
        }

        return redirect()->route('projects.show', $project);
    }

    /**
     * @return array<string, mixed>
     */
    private function contentFromForm(Section $section, Request $request): array
    {
        $current = $section->content;
        $text = fn (string $key, int $max = 2000): string => Str::limit(trim((string) $request->input($key, '')), $max, '');
        $lines = fn (string $key): array => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $request->input($key, '')) ?: [])));

        return match ($section->type) {
            'hero' => array_merge($current, [
                'headline' => $text('headline', 120) ?: $section->project->business_name,
                'subheadline' => $text('subheadline', 400),
                'image_source_id' => $request->integer('image_source_id') ?: null,
            ]),
            'about' => ['title' => $text('title', 120), 'body' => $text('body', 5000)],
            'services' => [
                'title' => $text('title', 120),
                'intro' => $text('intro', 600),
                'items' => array_map(function (string $line): array {
                    [$name, $description] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');

                    return ['name' => Str::limit($name, 120, ''), 'description' => Str::limit($description, 500, '')];
                }, array_slice($lines('items'), 0, 40)),
            ],
            'highlights' => ['title' => $text('title', 120), 'items' => array_map(fn ($l) => Str::limit($l, 140, ''), array_slice($lines('items'), 0, 12))],
            'pricing' => [
                'title' => $text('title', 120),
                'note' => $text('note', 300),
                'groups' => collect($lines('rows'))
                    ->map(function (string $line): array {
                        $parts = array_map('trim', explode('|', $line));

                        return count($parts) >= 3
                            ? ['category' => $parts[0], 'name' => $parts[1], 'price' => $parts[2]]
                            : ['category' => '', 'name' => $parts[0], 'price' => $parts[1] ?? ''];
                    })
                    ->groupBy('category')
                    ->map(fn ($items, $category) => ['category' => (string) $category, 'items' => $items->map(fn ($i) => ['name' => $i['name'], 'price' => $i['price']])->values()->all()])
                    ->values()
                    ->all(),
            ],
            'gallery' => [
                'title' => $text('title', 120),
                'images' => collect($current['images'] ?? [])
                    ->filter(fn (array $img) => in_array((string) $img['source_id'], (array) $request->input('keep', []), true))
                    ->map(fn (array $img) => array_merge($img, ['caption' => Str::limit(trim((string) $request->input('captions.'.$img['source_id'], '')), 140, '')]))
                    ->values()
                    ->all(),
            ],
            'contact' => array_merge($current, [
                'title' => $text('title', 120),
                'phones' => array_slice($lines('phones'), 0, 4),
                'whatsapp' => $text('whatsapp', 40) ?: null,
                'whatsapp_link' => $text('whatsapp', 40) ? 'https://wa.me/'.$this->waNumber($text('whatsapp', 40)) : null,
                'emails' => array_slice($lines('emails'), 0, 3),
                'address' => $text('address', 400) ?: null,
                'area_served' => $text('area_served', 400),
                'hours' => $text('hours', 400) ?: null,
                'website' => $text('website', 300) ?: null,
                'map_query' => $text('map_query', 300) ?: null,
            ]),
            default => $current,
        };
    }

    private function waNumber(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) === 10 ? '91'.$digits : ltrim($digits, '0');
    }

    private function backTo(Project $project, Section $section, ?string $status = null, ?string $error = null): RedirectResponse
    {
        $redirect = redirect()->to(route('projects.editor', $project).'#section-'.$section->id);

        if ($status) {
            $redirect->with('status', $status);
        }
        if ($error) {
            $redirect->with('error', $error);
        }

        return $redirect;
    }
}
