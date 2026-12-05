@extends('layouts.app')

@section('title', $project->business_name.' · AI Builds My Website')

@section('content')
    @php
        $hasSite = $project->sections()->exists();
        $stage = match (true) {
            $hasSite && $project->status === 'ready' => 4,
            $project->status === 'generating' => 3,
            $project->status === 'needs_input' => 2,
            default => 1,
        };
        $statusLabels = ['ok' => 'Read', 'partial' => 'Partly read', 'blocked' => 'Blocked', 'failed' => 'Failed', 'excluded' => 'Not used', 'pending' => 'Waiting'];
        $statusClass = ['ok' => 'ok', 'partial' => 'warn', 'blocked' => 'err', 'failed' => 'err', 'excluded' => '', 'pending' => 'brand'];
    @endphp

    <div class="row" style="margin-bottom:6px">
        <h1 style="margin:0">{{ $project->business_name }}</h1>
        @include('projects.partials.status-pill', ['project' => $project])
        <span class="muted">{{ $project->city }}</span>
        <div style="margin-left:auto" class="row">
            <a class="btn secondary small" href="{{ route('projects.facts', $project) }}">What we know</a>
            @if ($hasSite)
                <a class="btn small" href="{{ route('projects.editor', $project) }}">Open editor →</a>
            @endif
        </div>
    </div>

    <ol class="steps">
        @foreach (['Research', 'Your answers', 'Writing', 'Edit & publish'] as $i => $step)
            <li class="{{ $stage > $i + 1 ? 'done' : ($stage === $i + 1 ? 'current' : '') }}">{{ $i + 1 }}. {{ $step }}</li>
        @endforeach
    </ol>

    <div class="grid-2">
        <div>
            @if ($project->isBusy())
                <div class="card">
                    <div class="status-hero">
                        <div class="spinner"></div>
                        <div>
                            <h2 style="margin:0">{{ $project->status_detail ?: 'Working…' }}</h2>
                            <div class="muted small">This page updates by itself. It usually takes under a minute.
                                @if ($project->status_detail === 'Waiting for the background worker')
                                    <br>If it stays here, make sure the queue worker is running: <code>php artisan queue:work</code>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @elseif ($project->status === 'failed')
                <div class="card" style="border-color:#f3c4c4">
                    <h2>Something went wrong</h2>
                    <p class="muted">{{ $project->status_detail }} The activity log on the right has details.</p>
                    <form method="POST" action="{{ route('projects.retry', $project) }}">@csrf <button class="btn">Try again</button></form>
                </div>
            @elseif ($project->status === 'ready' && $hasSite)
                <div class="card" style="border-color:#bbe5c9">
                    <h2>Your website draft is ready 🎉</h2>
                    <p class="muted">Review each section, edit or regenerate anything, then publish it to a public address.</p>
                    <a class="btn big" href="{{ route('projects.editor', $project) }}">Open the editor →</a>
                </div>
            @endif

            @if ($questions->isNotEmpty())
                <form method="POST" action="{{ route('projects.answers', $project) }}">
                    @csrf
                    <div class="card">
                        <h2>We need your help with {{ $questions->count() }} {{ Str::plural('thing', $questions->count()) }}</h2>
                        <p class="muted">We never guess facts about your business. Where we're unsure, we ask.</p>
                        @foreach ($questions as $question)
                            @include('projects.partials.question', ['question' => $question])
                        @endforeach
                        <button class="btn big" type="submit">Save answers &amp; continue →</button>
                    </div>
                </form>
            @endif

            <div class="card">
                <div class="card-head">
                    <h2>Sources</h2>
                    <span class="muted small">Everything we looked at, and what happened.</span>
                </div>
                <table class="list">
                    <thead><tr><th>Source</th><th>From</th><th>Result</th></tr></thead>
                    <tbody>
                    @forelse ($sources as $source)
                        <tr>
                            <td>
                                @if ($source->url)
                                    <a class="url" href="{{ $source->url }}" target="_blank" rel="noopener">{{ $source->title ?: $source->url }}</a>
                                    @if ($source->title)<div class="muted small url">{{ $source->host() }}</div>@endif
                                @else
                                    {{ $source->label() }}
                                @endif
                                @if ($source->status_message)
                                    <div class="small muted">{{ $source->status_message }}</div>
                                @endif
                            </td>
                            <td class="small">{{ $source->describeOrigin() }}</td>
                            <td><span class="pill {{ $statusClass[$source->status] ?? '' }}">{{ $statusLabels[$source->status] ?? $source->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="muted">Nothing yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            @if (! $project->isBusy())
                <details class="card">
                    <summary style="cursor:pointer;font-weight:600">+ Add more links, files or notes</summary>
                    <form method="POST" action="{{ route('projects.material', $project) }}" enctype="multipart/form-data" style="margin-top:14px">
                        @csrf
                        <label class="field"><span>Links</span><textarea name="links" placeholder="One per line"></textarea></label>
                        <label class="field"><span>Files</span><input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.md"></label>
                        <label class="field"><span>Notes</span><textarea name="notes"></textarea></label>
                        <button class="btn secondary">Add &amp; research again</button>
                    </form>
                </details>
            @endif

            @if ($answered->isNotEmpty())
                <div class="card">
                    <h2>Your earlier answers</h2>
                    <ul class="small">
                        @foreach ($answered as $q)
                            <li>{{ $q->prompt }} — <span class="muted">{{ $q->status === 'skipped' ? 'skipped' : 'answered' }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <aside>
            <div class="card tight">
                <h3>Activity</h3>
                <ul class="log">
                    @forelse ($logs as $log)
                        <li class="{{ $log->level }}"><time>{{ $log->created_at->format('H:i:s') }}</time>{{ $log->message }}</li>
                    @empty
                        <li>Nothing yet.</li>
                    @endforelse
                </ul>
            </div>
            <form method="POST" action="{{ route('projects.destroy', $project) }}" onsubmit="return confirm('Delete this project and its website?')">
                @csrf @method('DELETE')
                <button class="btn danger small">Delete project</button>
            </form>
        </aside>
    </div>
@endsection

@if ($project->isBusy())
    @push('scripts')
        <script>
            (function () {
                const url = @json(route('projects.status', $project));
                const start = { status: @json($project->status), detail: @json($project->status_detail), logs: {{ $logs->count() >= 60 ? 'null' : $project->logs()->count() }} };
                setInterval(async () => {
                    try {
                        const r = await fetch(url, { headers: { 'Accept': 'application/json' } });
                        const s = await r.json();
                        if (s.status !== start.status || s.detail !== start.detail || (start.logs !== null && s.log_count !== start.logs)) {
                            location.reload();
                        }
                    } catch (e) { /* keep polling */ }
                }, 2500);
            })();
        </script>
    @endpush
@endif
