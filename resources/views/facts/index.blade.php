@extends('layouts.app')

@section('title', 'What we know · '.$project->business_name)

@section('content')
    <div class="row" style="margin-bottom:14px">
        <div>
            <h1 style="margin:0">What we know about {{ $project->business_name }}</h1>
            <p class="muted" style="margin:4px 0 0">Every fact on your website comes from this list, and every fact shows where it came from.</p>
        </div>
        <div style="margin-left:auto" class="row">
            <a class="btn secondary small" href="{{ route('projects.show', $project) }}">Research</a>
            @if ($project->sections()->exists())
                <a class="btn small" href="{{ route('projects.editor', $project) }}">Editor →</a>
            @endif
        </div>
    </div>

    <div class="grid-2">
        <div>
            <div class="card">
                <h2>Confirmed facts</h2>
                @if ($confirmed->isEmpty())
                    <p class="muted">None yet.</p>
                @else
                    <table class="list">
                        <thead><tr><th style="width:150px">What</th><th>Value &amp; source</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($confirmed as $key => $group)
                            @foreach ($group as $fact)
                                <tr>
                                    <td>{{ $keys[$key] ?? $key }}</td>
                                    <td>
                                        <strong>{{ $fact->value }}</strong>@if ($key === 'price_item') — {{ $fact->meta['price'] ?? '' }} @if (! empty($fact->meta['category']))<span class="muted">({{ $fact->meta['category'] }})</span>@endif @endif
                                        <div class="small muted">
                                            {{ $fact->source?->describeOrigin() }}@if ($fact->source?->url): <a href="{{ $fact->source->url }}" target="_blank" rel="noopener">{{ $fact->source->host() }}</a>@elseif ($fact->source?->original_name): {{ $fact->source->original_name }}@endif
                                        </div>
                                        @if ($fact->evidence && $fact->evidence !== $fact->value)
                                            <div class="evidence">“{{ Str::limit($fact->evidence, 180) }}”</div>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('projects.facts.update', [$project, $fact]) }}">@csrf @method('PATCH')
                                            <input type="hidden" name="status" value="rejected">
                                            <button class="btn small secondary" title="Don't use this">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            @if ($pending->isNotEmpty())
                <div class="card">
                    <h2>Waiting for your answer</h2>
                    <ul>
                        @foreach ($pending as $fact)
                            <li>{{ $keys[$fact->key] ?? $fact->key }}: {{ $fact->value }} <span class="muted small">({{ $fact->source?->describeOrigin() }})</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <details class="card">
                <summary style="cursor:pointer"><strong>Thrown away ({{ $rejected->count() }})</strong> <span class="muted small">— things we found but could not verify, duplicates, and values you rejected</span></summary>
                <table class="list" style="margin-top:12px">
                    <tbody>
                    @foreach ($rejected as $fact)
                        <tr>
                            <td style="width:150px">{{ $keys[$fact->key] ?? $fact->key }}</td>
                            <td>{{ $fact->value }}@if ($fact->key === 'price_item') — {{ $fact->meta['price'] ?? '' }}@endif
                                <div class="small muted">{{ $fact->status_reason }} · {{ $fact->source?->describeOrigin() }} {{ $fact->source?->host() }}</div>
                            </td>
                            <td>
                                <form method="POST" action="{{ route('projects.facts.update', [$project, $fact]) }}">@csrf @method('PATCH')
                                    <input type="hidden" name="status" value="confirmed">
                                    <button class="btn small secondary">Restore</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </details>
        </div>

        <aside>
            <div class="card">
                <h2>Add a fact</h2>
                <form method="POST" action="{{ route('projects.facts.store', $project) }}">
                    @csrf
                    <label class="field"><span>What</span>
                        <select name="key">
                            @foreach ($keys as $k => $label)
                                <option value="{{ $k }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field"><span>Value</span><input type="text" name="value" required></label>
                    <div class="two">
                        <label class="field"><span>Price</span><input type="text" name="price" placeholder="for prices"></label>
                        <label class="field"><span>Category</span><input type="text" name="category" placeholder="for prices"></label>
                    </div>
                    <button class="btn">Add</button>
                </form>
                <p class="small muted" style="margin-top:12px">After changing facts, open the editor and use “Rebuild from facts” or “Regenerate” on a section.</p>
            </div>
        </aside>
    </div>
@endsection
