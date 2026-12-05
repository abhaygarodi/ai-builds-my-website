@php
    $map = [
        'draft' => ['Draft', ''],
        'researching' => ['Researching…', 'brand'],
        'needs_input' => ['Needs your answers', 'warn'],
        'generating' => ['Writing…', 'brand'],
        'ready' => [$project->isPublished() ? 'Live' : 'Ready to publish', 'ok'],
        'failed' => ['Error', 'err'],
    ];
    [$label, $class] = $map[$project->status] ?? [$project->status, ''];
@endphp
<span class="pill {{ $class }}">{{ $label }}</span>
