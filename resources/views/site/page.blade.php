<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }}{{ $city ? ' — '.$city : '' }}</title>
    @if ($metaDescription)
        <meta name="description" content="{{ $metaDescription }}">
        <meta property="og:description" content="{{ $metaDescription }}">
    @endif
    <meta property="og:title" content="{{ $name }}">
    @if (! empty($hero['image_source_id']))
        <meta property="og:image" content="{{ $mediaUrl($hero['image_source_id']) }}">
    @endif
    @if ($isPreview)
        <meta name="robots" content="noindex">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?{{ $theme['google_fonts'] }}&display=swap">
    <script type="application/ld+json">{!! $jsonLd !!}</script>
    <style>
        :root {
            @foreach ($theme['colors'] as $key => $value)
            --{{ str_replace('_', '-', $key) }}: {{ $value }};
            @endforeach
            --heading: {!! $theme['heading_font'] !!};
            --body: {!! $theme['body_font'] !!};
            --radius: 14px;
            --wrap: 1120px;
        }
        *, *::before, *::after { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; font-family: var(--body); color: var(--ink); background: var(--bg); line-height: 1.6; font-size: 17px; -webkit-font-smoothing: antialiased; }
        img { max-width: 100%; display: block; }
        a { color: var(--primary); }
        h1, h2, h3 { font-family: var(--heading); line-height: 1.15; margin: 0 0 .5em; letter-spacing: -0.01em; }
        h2 { font-size: clamp(1.7rem, 3.2vw, 2.4rem); }
        h3 { font-size: 1.15rem; }
        .wrap { max-width: var(--wrap); margin: 0 auto; padding: 0 22px; }
        .preview-bar { background: #111; color: #fff; text-align: center; font: 500 14px/1.4 system-ui, sans-serif; padding: 8px 12px; }
        .preview-bar a { color: #ffd23f; }

        .nav { position: sticky; top: 0; z-index: 10; background: color-mix(in srgb, var(--bg) 92%, transparent); backdrop-filter: blur(8px); border-bottom: 1px solid var(--line); }
        .nav .wrap { display: flex; align-items: center; gap: 18px; height: 64px; }
        .brand { display: flex; align-items: center; gap: 10px; font-family: var(--heading); font-weight: 700; font-size: 1.15rem; color: var(--ink); text-decoration: none; margin-right: auto; }
        .brand img { width: 38px; height: 38px; object-fit: contain; border-radius: 8px; }
        .nav-links { display: flex; gap: 18px; }
        .nav-links a { color: var(--muted); text-decoration: none; font-size: .95rem; font-weight: 500; }
        .nav-links a:hover { color: var(--ink); }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 12px 20px; border-radius: 999px; background: var(--primary); color: var(--primary-ink); font-weight: 600; text-decoration: none; border: 2px solid var(--primary); transition: transform .15s ease, box-shadow .15s ease; }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(0,0,0,.14); }
        .btn.ghost { background: transparent; color: inherit; border-color: currentColor; }
        .btn.small { padding: 8px 16px; font-size: .9rem; }

        .hero { position: relative; color: #fff; background: linear-gradient(135deg, var(--primary), color-mix(in srgb, var(--primary) 60%, #000)); overflow: hidden; }
        .hero.has-image { background-size: cover; background-position: center; }
        .hero.has-image::before { content: ""; position: absolute; inset: 0; background: linear-gradient(100deg, rgba(0,0,0,.72) 0%, rgba(0,0,0,.45) 55%, rgba(0,0,0,.2) 100%); }
        .hero .wrap { position: relative; padding-top: clamp(72px, 12vw, 140px); padding-bottom: clamp(72px, 12vw, 140px); }
        .hero .eyebrow { text-transform: uppercase; letter-spacing: .14em; font-size: .8rem; font-weight: 600; opacity: .85; margin-bottom: 14px; }
        .hero h1 { font-size: clamp(2.3rem, 6vw, 4.2rem); max-width: 16ch; margin-bottom: 18px; }
        .hero p.lead { font-size: clamp(1.05rem, 2vw, 1.3rem); max-width: 46ch; opacity: .93; margin: 0 0 28px; }
        .hero .actions { display: flex; flex-wrap: wrap; gap: 12px; }
        .hero .btn { background: var(--accent); border-color: var(--accent); color: #1a1a1a; }
        .hero .btn.ghost { background: transparent; color: #fff; border-color: rgba(255,255,255,.7); }

        section.block { padding: clamp(56px, 8vw, 96px) 0; }
        section.block.alt { background: var(--surface); border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); }
        .kicker { color: var(--primary); text-transform: uppercase; letter-spacing: .12em; font-size: .78rem; font-weight: 700; margin-bottom: 8px; }
        .about-grid { display: grid; grid-template-columns: 1fr 1.4fr; gap: 48px; align-items: start; }
        .about-grid p { font-size: 1.12rem; color: var(--ink); margin: 0; }
        .intro { color: var(--muted); max-width: 60ch; margin: -4px 0 28px; }

        .cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 18px; }
        .card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 22px; }
        .alt .card { background: var(--bg); }
        .card h3 { margin-bottom: 6px; }
        .card p { margin: 0; color: var(--muted); font-size: .98rem; }

        .chips { display: flex; flex-wrap: wrap; gap: 12px; }
        .chip { display: inline-flex; align-items: center; gap: 10px; background: var(--surface); border: 1px solid var(--line); border-radius: 999px; padding: 10px 18px; font-weight: 500; }
        .chip::before { content: ""; width: 9px; height: 9px; border-radius: 50%; background: var(--accent); flex: none; }

        .menu-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 22px; }
        .menu-group { background: var(--bg); border: 1px solid var(--line); border-radius: var(--radius); padding: 24px; }
        .menu-group h3 { color: var(--primary); margin-bottom: 14px; }
        .menu-row { display: flex; align-items: baseline; gap: 8px; padding: 6px 0; }
        .menu-row .name { flex: 0 1 auto; }
        .menu-row .dots { flex: 1; border-bottom: 2px dotted var(--line); transform: translateY(-4px); min-width: 20px; }
        .menu-row .price { font-weight: 600; white-space: nowrap; }
        .fineprint { color: var(--muted); font-size: .85rem; margin-top: 18px; }

        .gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
        .gallery figure { margin: 0; }
        .gallery img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 12px; }
        .gallery figcaption { font-size: .9rem; color: var(--muted); margin-top: 6px; }

        .contact-grid { display: grid; grid-template-columns: 1fr 1.2fr; gap: 36px; align-items: stretch; }
        .details { list-style: none; padding: 0; margin: 0; display: grid; gap: 18px; }
        .details .label { display: block; font-size: .78rem; text-transform: uppercase; letter-spacing: .1em; color: var(--muted); font-weight: 600; margin-bottom: 2px; }
        .details a { color: var(--ink); font-weight: 600; text-decoration: none; }
        .details a:hover { color: var(--primary); }
        .map { border: 0; width: 100%; min-height: 340px; height: 100%; border-radius: var(--radius); background: var(--line); }
        .socials { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px; }
        .socials a { font-size: .9rem; padding: 6px 14px; border: 1px solid var(--line); border-radius: 999px; background: var(--surface); }

        footer { background: var(--ink); color: color-mix(in srgb, #fff 75%, var(--ink)); padding: 34px 0; font-size: .92rem; }
        footer .wrap { display: flex; flex-wrap: wrap; gap: 10px 24px; justify-content: space-between; }
        .float-cta { display: none; }

        @media (max-width: 820px) {
            .nav-links { display: none; }
            .about-grid, .contact-grid { grid-template-columns: 1fr; gap: 20px; }
            .float-cta { display: flex; position: fixed; left: 16px; right: 16px; bottom: 16px; z-index: 20; box-shadow: 0 10px 30px rgba(0,0,0,.25); opacity: 0; transform: translateY(20px); pointer-events: none; transition: opacity .2s ease, transform .2s ease; }
            .float-cta.show { opacity: 1; transform: none; pointer-events: auto; }
            footer { padding-bottom: 96px; }
        }
    </style>
</head>
<body>
@php
    $types = collect($sections)->pluck('type')->all();
    $cta = $hero['cta'] ?? null;
    $navLabels = ['about' => 'About', 'services' => 'Services', 'pricing' => 'Prices', 'gallery' => 'Photos', 'contact' => 'Contact'];
    $alt = false;
@endphp

@if ($isPreview)
    <div class="preview-bar">Draft preview — this is not live yet. <a href="{{ route('projects.editor', $project) }}">Back to the editor</a></div>
@endif

<header class="nav">
    <div class="wrap">
        <a class="brand" href="#top">
            @if (! empty($hero['logo_source_id']))
                <img src="{{ $mediaUrl($hero['logo_source_id']) }}" alt="">
            @endif
            <span>{{ $name }}</span>
        </a>
        <nav class="nav-links">
            @foreach ($sections as $section)
                @if (isset($navLabels[$section['type']]))
                    @php($title = trim((string) ($section['content']['title'] ?? '')))
                    <a href="#{{ $section['type'] }}">{{ $title !== '' && mb_strlen($title) <= 16 && ! in_array($section['type'], ['about', 'contact'], true) ? $title : $navLabels[$section['type']] }}</a>
                @endif
            @endforeach
        </nav>
        @if ($cta)
            <a class="btn small" href="{{ $cta['href'] }}">{{ str_starts_with($cta['href'], 'tel:') ? 'Call now' : $cta['label'] }}</a>
        @endif
    </div>
</header>

<main id="top">
@foreach ($sections as $section)
    @php($c = $section['content'])
    @switch($section['type'])
        @case('hero')
            <section class="hero {{ ! empty($c['image_source_id']) ? 'has-image' : '' }}"
                @if (! empty($c['image_source_id'])) style="background-image:url('{{ $mediaUrl($c['image_source_id']) }}')" @endif>
                <div class="wrap">
                    @if ($city)
                        <div class="eyebrow">{{ $name }} · {{ $city }}</div>
                    @endif
                    <h1>{{ $c['headline'] ?? $name }}</h1>
                    @if (! empty($c['subheadline']))
                        <p class="lead">{{ $c['subheadline'] }}</p>
                    @endif
                    <div class="actions">
                        @if ($cta)
                            <a class="btn" href="{{ $cta['href'] }}">{{ $cta['label'] }}</a>
                        @endif
                        @if (in_array('pricing', $types, true))
                            <a class="btn ghost" href="#pricing">See {{ strtolower(collect($sections)->firstWhere('type', 'pricing')['content']['title'] ?? 'prices') }}</a>
                        @elseif (in_array('contact', $types, true))
                            <a class="btn ghost" href="#contact">Visit us</a>
                        @endif
                    </div>
                </div>
            </section>
            @break

        @case('about')
            @php($alt = ! $alt)
            <section class="block {{ $alt ? 'alt' : '' }}" id="about">
                <div class="wrap about-grid">
                    <div>
                        <div class="kicker">About</div>
                        <h2>{{ $c['title'] ?? 'About us' }}</h2>
                    </div>
                    <div>
                        @foreach (preg_split('/\n{2,}/', (string) ($c['body'] ?? '')) as $para)
                            <p>{{ $para }}</p>
                        @endforeach
                    </div>
                </div>
            </section>
            @break

        @case('services')
            @php($alt = ! $alt)
            <section class="block {{ $alt ? 'alt' : '' }}" id="services">
                <div class="wrap">
                    <div class="kicker">What we do</div>
                    <h2>{{ $c['title'] ?? 'What we offer' }}</h2>
                    @if (! empty($c['intro']))
                        <p class="intro">{{ $c['intro'] }}</p>
                    @endif
                    <div class="cards">
                        @foreach ($c['items'] ?? [] as $item)
                            <div class="card">
                                <h3>{{ $item['name'] }}</h3>
                                @if (! empty($item['description']))
                                    <p>{{ $item['description'] }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
            @break

        @case('highlights')
            @php($alt = ! $alt)
            <section class="block {{ $alt ? 'alt' : '' }}" id="highlights">
                <div class="wrap">
                    <h2>{{ $c['title'] ?? 'Why visit us' }}</h2>
                    <div class="chips">
                        @foreach ($c['items'] ?? [] as $item)
                            <span class="chip">{{ $item }}</span>
                        @endforeach
                    </div>
                </div>
            </section>
            @break

        @case('pricing')
            @php($alt = ! $alt)
            <section class="block {{ $alt ? 'alt' : '' }}" id="pricing">
                <div class="wrap">
                    <div class="kicker">{{ $c['title'] ?? 'Prices' }}</div>
                    <h2>{{ $c['title'] ?? 'Prices' }}</h2>
                    <div class="menu-grid">
                        @foreach ($c['groups'] ?? [] as $group)
                            <div class="menu-group">
                                @if (! empty($group['category']))
                                    <h3>{{ $group['category'] }}</h3>
                                @endif
                                @foreach ($group['items'] ?? [] as $item)
                                    <div class="menu-row"><span class="name">{{ $item['name'] }}</span><span class="dots"></span><span class="price">{{ $item['price'] }}</span></div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    @if (! empty($c['note']))
                        <p class="fineprint">{{ $c['note'] }}</p>
                    @endif
                </div>
            </section>
            @break

        @case('gallery')
            @php($alt = ! $alt)
            <section class="block {{ $alt ? 'alt' : '' }}" id="gallery">
                <div class="wrap">
                    <h2>{{ $c['title'] ?? 'Photos' }}</h2>
                    <div class="gallery">
                        @foreach ($c['images'] ?? [] as $image)
                            <figure>
                                <img src="{{ $mediaUrl($image['source_id']) }}" alt="{{ $image['alt'] ?? '' }}" loading="lazy">
                                @if (! empty($image['caption']))
                                    <figcaption>{{ $image['caption'] }}</figcaption>
                                @endif
                            </figure>
                        @endforeach
                    </div>
                </div>
            </section>
            @break

        @case('contact')
            @php($alt = ! $alt)
            <section class="block {{ $alt ? 'alt' : '' }}" id="contact">
                <div class="wrap">
                    <div class="kicker">Contact</div>
                    <h2>{{ $c['title'] ?? 'Get in touch' }}</h2>
                    <div class="contact-grid">
                        <ul class="details">
                            @foreach ($c['phones'] ?? [] as $phone)
                                <li><span class="label">Phone</span><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a></li>
                            @endforeach
                            @if (! empty($c['whatsapp']))
                                <li><span class="label">WhatsApp</span><a href="{{ $c['whatsapp_link'] }}">{{ $c['whatsapp'] }}</a></li>
                            @endif
                            @foreach ($c['emails'] ?? [] as $email)
                                <li><span class="label">Email</span><a href="mailto:{{ $email }}">{{ $email }}</a></li>
                            @endforeach
                            @if (! empty($c['address']))
                                <li><span class="label">Address</span>{{ $c['address'] }}
                                    @if (! empty($c['map_link']) || ! empty($c['map_query']))
                                        <br><a href="{{ $c['map_link'] ?: 'https://www.google.com/maps/search/?api=1&query='.urlencode($c['map_query']) }}" target="_blank" rel="noopener" style="font-weight:500;color:var(--primary)">Get directions →</a>
                                    @endif
                                </li>
                            @endif
                            @if (! empty($c['area_served']))
                                <li><span class="label">Areas we serve</span>{{ $c['area_served'] }}</li>
                            @endif
                            @if (! empty($c['hours']))
                                <li><span class="label">Opening hours</span>{!! nl2br(e(str_replace('; ', "\n", $c['hours']))) !!}</li>
                            @endif
                            @if (! empty($c['website']))
                                <li><span class="label">Website</span><a href="{{ $c['website'] }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($c['website'], '/')) }}</a></li>
                            @endif
                            @if (! empty($c['socials']))
                                <li><span class="label">Follow us</span>
                                    <div class="socials">
                                        @foreach ($c['socials'] as $social)
                                            <a href="{{ $social['url'] }}" target="_blank" rel="noopener">{{ $social['platform'] === 'x' ? 'X' : ucfirst($social['platform']) }}</a>
                                        @endforeach
                                    </div>
                                </li>
                            @endif
                        </ul>
                        @if (! empty($c['map_query']))
                            <iframe class="map" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Map"
                                src="https://maps.google.com/maps?q={{ urlencode($c['map_query']) }}&z=16&output=embed"></iframe>
                        @endif
                    </div>
                </div>
            </section>
            @break
    @endswitch
@endforeach
</main>

<footer>
    <div class="wrap">
        <span>© {{ date('Y') }} {{ $name }}{{ $city ? ', '.$city : '' }}</span>
        @if (! empty($contact['phones'][0]))
            <a href="tel:{{ preg_replace('/[^\d+]/', '', $contact['phones'][0]) }}" style="color:inherit">{{ $contact['phones'][0] }}</a>
        @endif
    </div>
</footer>

@if ($cta)
    <a class="btn float-cta" href="{{ $cta['href'] }}">{{ $cta['label'] }}</a>
    <script>
        (function () {
            var cta = document.querySelector('.float-cta'), hero = document.querySelector('.hero');
            var update = function () { cta.classList.toggle('show', !hero || hero.getBoundingClientRect().bottom < 0); };
            addEventListener('scroll', update, { passive: true }); update();
        })();
    </script>
@endif
</body>
</html>
