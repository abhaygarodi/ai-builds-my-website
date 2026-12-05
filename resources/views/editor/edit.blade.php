@extends('layouts.app')

@section('title', 'Edit · '.$project->business_name)

@section('content')
    <div class="row" style="margin-bottom:16px">
        <h1 style="margin:0">{{ $project->business_name }}</h1>
        @include('projects.partials.status-pill', ['project' => $project])
        <div style="margin-left:auto" class="row">
            <a class="btn secondary small" href="{{ route('projects.show', $project) }}">Research &amp; sources</a>
            <a class="btn secondary small" href="{{ route('projects.facts', $project) }}">What we know</a>
            <a class="btn secondary small" href="{{ route('projects.preview', $project) }}" target="_blank">Open preview ↗</a>
        </div>
    </div>

    <div class="editor">
        <div>
            {{-- Publish --}}
            <div class="card">
                <h2>Publish</h2>
                @if ($project->isPublished())
                    <p class="small muted">Live since {{ $project->published_at->format('j M Y, H:i') }}. Edits below are a draft until you publish again.</p>
                    <div class="publish-url"><a href="{{ route('site.show', $project->slug) }}" target="_blank">{{ route('site.show', $project->slug) }}</a></div>
                @endif
                <form method="POST" action="{{ route('projects.publish', $project) }}" style="margin-top:12px">
                    @csrf
                    <label class="field" style="margin-bottom:10px">
                        <span>Web address</span>
                        <div class="slug-input">
                            <span>{{ url('/s') }}/</span>
                            <input type="text" name="slug" value="{{ old('slug', $project->slug ?: Str::slug($project->business_name.' '.$project->city)) }}" required>
                        </div>
                    </label>
                    <div class="row">
                        <button class="btn">{{ $project->isPublished() ? 'Publish changes' : 'Publish website' }}</button>
                        @if ($project->isPublished())
                            <button class="btn danger" form="unpublish-form">Unpublish</button>
                        @endif
                    </div>
                </form>
                @if ($project->isPublished())
                    <form method="POST" action="{{ route('projects.unpublish', $project) }}" id="unpublish-form" onsubmit="return confirm('Take the website offline?')">
                        @csrf @method('DELETE')
                    </form>
                @endif
            </div>

            {{-- Theme --}}
            <div class="card tight">
                <div class="card-head"><h3>Look</h3></div>
                <form method="POST" action="{{ route('projects.theme', $project) }}" class="theme-swatches">
                    @csrf
                    @foreach ($themes as $key => $theme)
                        <button class="swatch {{ $project->theme === $key ? 'active' : '' }}" name="theme" value="{{ $key }}" title="{{ $theme['label'] }} — {{ $theme['suits'] }}">
                            <span style="background: linear-gradient(135deg, {{ $theme['colors']['primary'] }} 55%, {{ $theme['colors']['accent'] }} 55%)"></span>
                        </button>
                    @endforeach
                </form>
            </div>

            {{-- Sections --}}
            @foreach ($sections as $section)
                @php($c = $section->content)
                <details class="section-card {{ $section->enabled ? '' : 'off' }}" id="section-{{ $section->id }}">
                    <summary>
                        <span class="name">{{ $section->label() }}</span>
                        @if ($section->warnings)<span class="pill warn">{{ count($section->warnings) }} removed</span>@endif
                        @unless ($section->enabled)<span class="pill">hidden</span>@endunless
                        <span class="pill {{ $section->isAiWritten() ? 'brand' : 'ok' }}" style="margin-left:auto">{{ $section->isAiWritten() ? 'AI-written' : 'From facts' }}</span>
                    </summary>
                    <div class="body">
                        @if ($section->warnings)
                            <div class="warnings">
                                <strong>We removed text the AI wrote but your sources don't support:</strong>
                                <ul>@foreach ($section->warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('sections.update', [$project, $section]) }}">
                            @csrf @method('PUT')
                            @switch($section->type)
                                @case('hero')
                                    <label class="field"><span>Headline</span><input type="text" name="headline" value="{{ $c['headline'] ?? '' }}"></label>
                                    <label class="field"><span>Sub-headline</span><textarea name="subheadline" rows="2">{{ $c['subheadline'] ?? '' }}</textarea></label>
                                    <label class="field"><span>Background photo</span>
                                        <select name="image_source_id">
                                            <option value="">None (colour background)</option>
                                            @foreach ($imageSources as $img)
                                                <option value="{{ $img->id }}" @selected(($c['image_source_id'] ?? null) == $img->id)>{{ $img->original_name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <p class="small muted">The main button is picked from your contact details (WhatsApp → phone → email).</p>
                                    @break
                                @case('about')
                                    <label class="field"><span>Title</span><input type="text" name="title" value="{{ $c['title'] ?? '' }}"></label>
                                    <label class="field"><span>Text</span><textarea name="body" rows="6">{{ $c['body'] ?? '' }}</textarea></label>
                                    @break
                                @case('services')
                                    <label class="field"><span>Title</span><input type="text" name="title" value="{{ $c['title'] ?? '' }}"></label>
                                    <label class="field"><span>Intro</span><textarea name="intro" rows="2">{{ $c['intro'] ?? '' }}</textarea></label>
                                    <label class="field"><span>Items</span>
                                        <textarea name="items" rows="8">{{ collect($c['items'] ?? [])->map(fn ($i) => $i['name'].(($i['description'] ?? '') !== '' ? ' | '.$i['description'] : ''))->implode("\n") }}</textarea>
                                        <small>One per line: <code>Name | short description</code></small>
                                    </label>
                                    @break
                                @case('highlights')
                                    <label class="field"><span>Title</span><input type="text" name="title" value="{{ $c['title'] ?? '' }}"></label>
                                    <label class="field"><span>Highlights</span><textarea name="items" rows="5">{{ implode("\n", $c['items'] ?? []) }}</textarea><small>One per line.</small></label>
                                    @break
                                @case('pricing')
                                    <label class="field"><span>Title</span><input type="text" name="title" value="{{ $c['title'] ?? '' }}"></label>
                                    <label class="field"><span>Prices</span>
                                        <textarea name="rows" rows="10">{{ collect($c['groups'] ?? [])->flatMap(fn ($g) => collect($g['items'])->map(fn ($i) => ($g['category'] !== '' ? $g['category'].' | ' : '').$i['name'].' | '.$i['price']))->implode("\n") }}</textarea>
                                        <small>One per line: <code>Category | Item | Price</code> (category optional)</small>
                                    </label>
                                    <label class="field"><span>Note</span><input type="text" name="note" value="{{ $c['note'] ?? '' }}"></label>
                                    @break
                                @case('gallery')
                                    <label class="field"><span>Title</span><input type="text" name="title" value="{{ $c['title'] ?? '' }}"></label>
                                    @foreach ($c['images'] ?? [] as $img)
                                        <div class="row" style="margin-bottom:8px">
                                            <input type="checkbox" name="keep[]" value="{{ $img['source_id'] }}" checked>
                                            <img src="{{ route('media.show', [$project, $img['source_id']]) }}" alt="" style="width:64px;height:48px;object-fit:cover;border-radius:6px">
                                            <input type="text" name="captions[{{ $img['source_id'] }}]" value="{{ $img['caption'] ?? '' }}" placeholder="Caption (optional)" style="flex:1">
                                        </div>
                                    @endforeach
                                    <small class="muted">Untick a photo to remove it. "Rebuild from facts" brings back all photos.</small>
                                    @break
                                @case('contact')
                                    <label class="field"><span>Title</span><input type="text" name="title" value="{{ $c['title'] ?? '' }}"></label>
                                    <div class="two">
                                        <label class="field"><span>Phone(s)</span><textarea name="phones" rows="2">{{ implode("\n", $c['phones'] ?? []) }}</textarea></label>
                                        <label class="field"><span>Email(s)</span><textarea name="emails" rows="2">{{ implode("\n", $c['emails'] ?? []) }}</textarea></label>
                                    </div>
                                    <label class="field"><span>WhatsApp</span><input type="text" name="whatsapp" value="{{ $c['whatsapp'] ?? '' }}"></label>
                                    <label class="field"><span>Address</span><textarea name="address" rows="2">{{ $c['address'] ?? '' }}</textarea></label>
                                    <label class="field"><span>Areas served</span><input type="text" name="area_served" value="{{ $c['area_served'] ?? '' }}"></label>
                                    <label class="field"><span>Opening hours</span><input type="text" name="hours" value="{{ $c['hours'] ?? '' }}"><small>Separate lines with “; ”</small></label>
                                    <label class="field"><span>Website</span><input type="text" name="website" value="{{ $c['website'] ?? '' }}"></label>
                                    <label class="field"><span>Map search text</span><input type="text" name="map_query" value="{{ $c['map_query'] ?? '' }}"><small>Leave empty to hide the map.</small></label>
                                    @break
                            @endswitch
                            <div class="row">
                                <button class="btn small">Save</button>
                            </div>
                        </form>

                        <div class="regen">
                            @if ($section->isAiWritten())
                                <form method="POST" action="{{ route('sections.regenerate', [$project, $section]) }}" onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').textContent='Rewriting…'">
                                    @csrf
                                    <label class="field" style="margin-bottom:8px"><span>Regenerate this section</span>
                                        <input type="text" name="instruction" placeholder="Optional: “shorter”, “more formal”, “mention home delivery”…" maxlength="300">
                                    </label>
                                    <button class="btn small secondary">↻ Regenerate</button>
                                    <span class="small muted">Uses only your confirmed facts.</span>
                                </form>
                            @else
                                <form method="POST" action="{{ route('sections.regenerate', [$project, $section]) }}">
                                    @csrf
                                    <button class="btn small secondary">↻ Rebuild from facts</button>
                                    <span class="small muted">Replaces this section with your current confirmed facts.</span>
                                </form>
                            @endif
                        </div>

                        <div class="row" style="margin-top:12px">
                            <form method="POST" action="{{ route('sections.toggle', [$project, $section]) }}" class="inline">@csrf
                                <button class="btn small secondary">{{ $section->enabled ? 'Hide section' : 'Show section' }}</button>
                            </form>
                            @if ($section->type !== 'hero')
                                <form method="POST" action="{{ route('sections.move', [$project, $section]) }}" class="inline">@csrf
                                    <button class="btn small secondary" name="direction" value="up" title="Move up">↑</button>
                                    <button class="btn small secondary" name="direction" value="down" title="Move down">↓</button>
                                </form>
                            @endif
                            @if ($section->revisions_count > 0)
                                <form method="POST" action="{{ route('sections.undo', [$project, $section]) }}" class="inline">@csrf
                                    <button class="btn small secondary">↶ Undo</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </details>
            @endforeach

            <form method="POST" action="{{ route('projects.regenerate', $project) }}" onsubmit="return confirm('Rewrite every section from scratch? Your edits will be replaced.')" style="margin-top:18px">
                @csrf
                <button class="btn danger small">Rewrite the whole site</button>
            </form>
        </div>

        <div class="preview">
            <iframe src="{{ route('projects.preview', $project) }}" title="Preview"></iframe>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Re-open the section that was just saved.
        if (location.hash.startsWith('#section-')) {
            const el = document.querySelector(location.hash);
            if (el) { el.open = true; el.scrollIntoView({ block: 'start' }); }
        }
    </script>
@endpush
