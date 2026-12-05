<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Jobs\ResearchBusiness;
use App\Models\Project;
use App\Models\Question;
use App\Models\Source;
use App\Services\Research\UrlClassifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function __construct(private UrlClassifier $classifier) {}

    public function index(): View
    {
        return view('projects.index', [
            'projects' => Project::query()->latest()->withCount('sections')->get(),
        ]);
    }

    public function create(): View
    {
        return view('projects.create');
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $project = Project::create([
            'business_name' => trim((string) $request->string('business_name')),
            'city' => trim((string) $request->string('city')) ?: null,
            'notes' => $request->input('notes'),
            'status' => Project::STATUS_DRAFT,
        ]);

        $added = $this->storeMaterial($project, $request);
        $project->log("Started with {$added} item(s) you provided.");
        $this->startResearch($project);

        return redirect()->route('projects.show', $project);
    }

    /**
     * Add more links / files / notes to an existing project and research again.
     */
    public function addMore(StoreProjectRequest $request, Project $project): RedirectResponse
    {
        if ($project->isBusy()) {
            return back()->with('error', 'Please wait until the current research finishes.');
        }

        $count = $this->storeMaterial($project, $request);
        if ($count === 0) {
            return back()->with('error', 'Add at least one link, file or note.');
        }

        $project->log("You added {$count} more item(s); researching again.");
        $this->startResearch($project);

        return redirect()->route('projects.show', $project)->with('status', 'Got it — reading the new material.');
    }

    private function storeMaterial(Project $project, StoreProjectRequest $request): int
    {
        $count = 0;

        if (filled($request->input('notes'))) {
            $project->sources()->create([
                'kind' => Source::KIND_OWNER_NOTE,
                'origin' => 'owner',
                'title' => 'Notes you typed',
                'status' => Source::STATUS_OK,
                'content' => (string) $request->input('notes'),
                'fetched_at' => now(),
            ]);
            $count++;
        }

        $urls = preg_split('/[\s,]+/', (string) $request->input('links')) ?: [];
        if (filled($request->input('google_business_url'))) {
            array_unshift($urls, (string) $request->input('google_business_url'));
        }
        $seen = $project->sources()->whereNotNull('url')->pluck('url')->all();
        foreach ($urls as $raw) {
            $url = $this->classifier->clean((string) $raw);
            if ($url === null || in_array($url, $seen, true)) {
                continue;
            }
            $seen[] = $url;
            $project->sources()->create([
                'kind' => Source::KIND_LINK,
                'origin' => 'owner',
                'platform' => $this->classifier->platform($url),
                'url' => $url,
                'status' => Source::STATUS_PENDING,
            ]);
            $count++;
        }

        /** @var list<UploadedFile> $files */
        $files = $request->file('files', []);
        foreach ($files as $file) {
            $mime = (string) $file->getMimeType();
            $kind = match (true) {
                $mime === 'application/pdf' => Source::KIND_PDF,
                str_starts_with($mime, 'image/') => Source::KIND_IMAGE,
                default => Source::KIND_TEXT,
            };
            $path = $file->store('projects/'.$project->uuid, 'local');
            $project->sources()->create([
                'kind' => $kind,
                'origin' => 'owner',
                'file_path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
                'mime' => $mime,
                'status' => Source::STATUS_PENDING,
            ]);
            $count++;
        }

        return $count;
    }

    public function show(Project $project): View
    {
        return view('projects.show', [
            'project' => $project,
            'questions' => $project->questions()->where('status', Question::STATUS_OPEN)->orderByRaw("case type when 'choose_business' then 0 when 'blocked_source' then 1 when 'conflict' then 2 else 3 end")->orderBy('id')->get(),
            'answered' => $project->questions()->where('status', '!=', Question::STATUS_OPEN)->orderBy('id')->get(),
            'sources' => $project->sources()->orderByRaw("case origin when 'owner' then 0 else 1 end")->orderBy('id')->get(),
            'logs' => $project->logs()->orderByDesc('id')->limit(60)->get(),
        ]);
    }

    public function status(Project $project): JsonResponse
    {
        return response()->json([
            'status' => $project->status,
            'detail' => $project->status_detail,
            'busy' => $project->isBusy(),
            'log_count' => $project->logs()->count(),
        ]);
    }

    public function retry(Project $project): RedirectResponse
    {
        if (! $project->isBusy()) {
            // Network failures are often temporary: try failed links and the web search again.
            $project->sources()->where('status', Source::STATUS_FAILED)->whereNotNull('url')->update(['status' => Source::STATUS_PENDING, 'status_message' => null]);
            if (($project->entity['mode'] ?? null) === 'owner_only' && ! $project->sources()->where('kind', Source::KIND_SEARCH_RESULT)->exists()) {
                $project->update(['entity' => null]);
            }
            $project->questions()->where('type', Question::TYPE_MISSING)->where('status', Question::STATUS_OPEN)->delete();
            $project->log('Retrying.');
            $this->startResearch($project);
        }

        return redirect()->route('projects.show', $project);
    }

    public function destroy(Project $project): RedirectResponse
    {
        Storage::disk('local')->deleteDirectory('projects/'.$project->uuid);
        $project->delete();

        return redirect()->route('projects.index')->with('status', 'Deleted.');
    }

    private function startResearch(Project $project): void
    {
        $project->setStatus(Project::STATUS_RESEARCHING, 'Waiting for the background worker');
        ResearchBusiness::dispatch($project);
    }
}
