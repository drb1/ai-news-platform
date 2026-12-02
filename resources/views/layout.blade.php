@php
    $design=app(\App\Themes\Design::class);
    $d=$design->current();
    $isLead=$d['template']==='lead';
    $accent=\App\Themes\Design::color($d['accent'],'#de1d3e');
    $header=\App\Themes\Design::color($d['header'],'#21418e');
    $demo=\App\Editorial\DemoNews::allowed() && \App\Models\Article::visible()->where('is_demo',true)->exists();
    request()->attributes->set('demo.has_articles',$demo);
    $logo=$design->logo($d);
    $logoUrl=$logo?route($design->preview()?'design.draftLogo':'design.logo'):($design->founder()?asset('images/lnn-logo.png'):null);
@endphp
<!doctype html>
<html lang="@yield('lang','ne')">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title',$d['name'])</title>
    <meta name="description" content="@yield('description',$d['tagline']?:$d['name'])">
    @if($design->preview() || $demo)
        <meta name="robots" content="noindex,nofollow">
    @endif
    @yield('meta')
    <link rel="stylesheet" href="/css/news.css"><link rel="stylesheet" href="/css/themes.css">
</head>
<body class="public-site theme-{{ array_key_exists($d['template'],\App\Themes\Design::TEMPLATES)?$d['template']:'lead' }}" style="--red:{{ $accent }};--deep:{{ $accent }};--navy:{{ $header }};--accent-ink:{{ \App\Themes\Design::ink($accent) }};--header-ink:{{ \App\Themes\Design::ink($header) }};--accent-text:{{ \App\Themes\Design::ink($accent)==='#ffffff'?$accent:'#142539' }}">
    @if($demo)
        <div class="demo-banner">DEMO SITE · Fictional sample stories and AI-generated images</div>
    @endif
    @if($design->preview())
        <div class="preview-banner">Private design preview · Not published <a href="{{ route('design.index') }}">Back to design</a></div>
    @endif
    <header class="site-header">
        @if($isLead)
            <div class="wrap lead-masthead">
                <details class="site-menu"><summary aria-label="Open navigation"><span aria-hidden="true">☰</span><span class="menu-label">Menu</span></summary><nav class="menu-dropdown"><a href="{{ route('home') }}">गृहपृष्ठ</a>@foreach($design->menu($d) as $cat)<a href="{{ route('category',$cat->slug) }}">{{ $cat->name_ne }}</a>@endforeach</nav></details>
                <a class="center-brand" href="{{ route('home') }}" aria-label="{{ $d['name'] }} home">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $d['name'] }}" width="350" height="175">
                    @else
                        <b>{{ $d['name'] }}</b>
                    @endif
                </a>
                <details class="site-search"><summary aria-label="Search news"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></summary><form class="search-dropdown" action="{{ route('search') }}" method="get"><label class="sr-only" for="search">Search news</label><input id="search" name="q" placeholder="समाचार खोज्नुहोस्" maxlength="100" required><button>Search</button></form></details>
            </div>
            <nav class="lead-nav"><div class="wrap nav-inner"><a href="{{ route('home') }}">गृहपृष्ठ</a>@foreach($design->menu($d) as $cat)<a href="{{ route('category',$cat->slug) }}">{{ $cat->name_ne }}</a>@endforeach</div></nav>
        @else
            <div class="top"><div class="wrap top-inner">@if($d['show_date'])<span>{{ now()->format('l, d F Y') }}</span>@endif <span>{{ $d['name'] }}</span></div></div>
            <div class="wrap masthead"><a href="{{ route('home') }}" class="brand">@if($logoUrl)<img class="publisher-logo" src="{{ $logoUrl }}" alt="{{ $d['name'] }}">@else<span class="brand-mark">{{ mb_substr($d['name'],0,1) }}</span>@endif <span><b>{{ $d['name'] }}</b><small>{{ $d['tagline'] }}</small></span></a><form class="public-search" action="{{ route('search') }}" method="get"><label class="sr-only" for="search">Search news</label><input id="search" name="q" placeholder="समाचार खोज्नुहोस्" maxlength="100" required><button>Search</button></form></div>
            <nav class="nav"><div class="wrap nav-inner"><a href="{{ route('home') }}">गृहपृष्ठ</a>@foreach($design->menu($d) as $cat)<a href="{{ route('category',$cat->slug) }}">{{ $cat->name_ne }}</a>@endforeach</div></nav>
        @endif
    </header>
    <main class="wrap main">
        @if(!$isLead && request()->routeIs('home','design.preview'))
            @include('advertisement',['placement'=>'home_top'])
        @endif
        @yield('content')
    </main>
    <footer class="site-footer"><div class="wrap footer-inner">
        <div class="footer-brand">@if($logoUrl)<img src="{{ $logoUrl }}" alt="{{ $d['name'] }}">@else<b>{{ $d['name'] }}</b>@endif <p>{{ $d['tagline'] }}</p></div>
        <div><p>{{ $d['footer']?:'© '.now()->year().' '.$d['name'] }}</p><a href="{{ auth()->check()?route('admin.index'):route('login') }}">Newsroom ↗</a></div>
    </div></footer>
    <script src="/js/news-interactions.js" defer></script>
</body>
</html>