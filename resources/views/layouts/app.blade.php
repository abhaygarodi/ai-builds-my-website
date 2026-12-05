<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'AI Builds My Website')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body>
<header class="topbar">
    <div class="inner">
        <a class="logo" href="{{ route('projects.index') }}"><span class="mark"></span> AI Builds My Website</a>
        <nav>
            <a href="{{ route('projects.index') }}">My websites</a>
            <a href="{{ route('projects.create') }}">+ New website</a>
        </nav>
    </div>
</header>
<main class="page @yield('page-class')">
    @if (session('status'))
        <div class="flash ok">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="flash err">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="errors"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
