@extends('layouts.app')

@section('content')
    <div class="row" style="margin-bottom: 20px">
        <div>
            <h1>Your websites</h1>
            <p class="muted">Share what you have about a business — the app researches it, asks when unsure, and builds a site you can edit and publish.</p>
        </div>
        <a class="btn big" href="{{ route('projects.create') }}" style="margin-left:auto">+ Build a new website</a>
    </div>

    @if ($projects->isEmpty())
        <div class="card" style="text-align:center; padding:48px">
            <h2>No websites yet</h2>
            <p class="muted">Start with just a business name and city. Add links, a price list or photos if you have them.</p>
            <a class="btn" href="{{ route('projects.create') }}">Build my first website</a>
        </div>
    @else
        <div class="projects">
            @foreach ($projects as $project)
                <a class="project-card" href="{{ $project->sections_count > 0 ? route('projects.editor', $project) : route('projects.show', $project) }}">
                    <div class="row" style="justify-content: space-between">
                        <strong>{{ $project->business_name }}</strong>
                        @include('projects.partials.status-pill', ['project' => $project])
                    </div>
                    <div class="muted small">{{ $project->city ?: 'No city given' }} · created {{ $project->created_at->diffForHumans() }}</div>
                    @if ($project->isPublished())
                        <div class="small" style="margin-top:8px">Live: {{ route('site.show', $project->slug) }}</div>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
@endsection
