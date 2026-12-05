<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Site\SiteRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PublishController extends Controller
{
    /**
     * Words that would collide with app routes or look official.
     *
     * @var list<string>
     */
    private const RESERVED = ['admin', 'api', 'login', 'projects', 'media', 'storage', 'up', 'www', 'app', 'preview'];

    public function store(Request $request, Project $project, SiteRenderer $renderer): RedirectResponse
    {
        $request->merge(['slug' => Str::slug((string) $request->input('slug'))]);
        $request->validate([
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::notIn(self::RESERVED), Rule::unique('projects', 'slug')->ignore($project->id)],
        ], [
            'slug.unique' => 'That address is taken. Try adding your area, e.g. -matunga.',
        ]);

        if (! $project->sections()->where('enabled', true)->exists()) {
            return back()->with('error', 'There is nothing to publish yet.');
        }

        $project->update([
            'slug' => $request->input('slug'),
            'published_snapshot' => $renderer->snapshot($project),
            'published_at' => now(),
        ]);
        $project->log('Published at '.route('site.show', $project->slug), 'ok');

        return redirect()->route('projects.editor', $project)->with('status', 'Published! Your site is live at '.route('site.show', $project->slug));
    }

    public function destroy(Project $project): RedirectResponse
    {
        $project->update(['published_at' => null, 'published_snapshot' => null]);
        $project->log('Unpublished.');

        return redirect()->route('projects.editor', $project)->with('status', 'Your site is offline now. The address stays reserved for you.');
    }
}
