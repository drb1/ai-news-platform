@php
    $en=\App\Themes\Edition::english();
    $design=app(\App\Themes\Design::class);
    $d=$design->current();
    $isLead=$d['template']==='lead';
    $accent=\App\Themes\Design::color($d['accent'],'#de1c3e');
    $header=\App\Themes\Design::color($d['header'],'#21418e');
    $whiteBrandInk=\App\Themes\Design::prefersWhiteBrandInk($d,app(\App\Tenancy\CurrentSite::class)->get()->publisher_profile??[]);
    if($whiteBrandInk){
        $accent=\App\Themes\Design::whiteInkBackground($accent);
        $header=\App\Themes\Design::whiteInkBackground($header);
    }
    $demo=\App\Editorial\DemoNews::allowed() && (request()->attributes->has('demo.has_articles') ? (bool)request()->attributes->get('demo.has_articles') : \App\Models\Article::visible()->where('is_demo',true)->exists());
    request()->attributes->set('demo.has_articles',$demo);
    $logo=$design->logo($d);
    $logoWidth=$logo&&!$design->preview()?\App\Editorial\AdImageDelivery::logoWidth($logo):null;
    $logoUrl=$logo?route($design->preview()?'design.draftLogo':'design.logo',$logoWidth?['w'=>$logoWidth]:[],false):null;
@endphp
<!doctype html>
<html lang="@yield('lang',$en?'en':'ne')">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title',$d['name'])</title>
    <meta name="description" content="@yield('description',$d['tagline']?:$d['name'])">
    @if($design->preview() || $demo || !app(\App\Tenancy\CurrentSite::class)->get()->search_indexing || !app()->environment('production') || config('lnn.deployment_role')!=='production')
        <meta name="robots" content="noindex,nofollow">
    @endif
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    @if(request()->routeIs('home','home.en','category','category.en'))
        <link rel="alternate" hreflang="ne" href="{{ \App\Themes\Edition::switchUrl(false) }}">
        <link rel="alternate" hreflang="en" href="{{ \App\Themes\Edition::switchUrl(true) }}">
    @endif
    @yield('meta')
    @php
        $readerBundle=public_path('build/public-reader.css');
    @endphp
    @if(is_file($readerBundle))
        @php
            $fontPrefix=$en?'noto-sans-latin-':'noto-sans-devanagari-devanagari-';
            $criticalFonts=[];
            foreach([400,700] as $weight){
                $matches=glob(public_path('build/fonts/'.$fontPrefix.$weight.'-normal-*.woff2'))?:[];
                if(count($matches)===1)$criticalFonts[]=basename($matches[0]);
            }
        @endphp
        @foreach($criticalFonts as $font)
            <link rel="preload" as="font" type="font/woff2" crossorigin href="/build/fonts/{{ $font }}">
        @endforeach
        <link rel="stylesheet" href="/build/public-reader.css?v={{ substr(hash_file('sha256',$readerBundle),0,16) }}">
    @else
    <link rel="stylesheet" href="/css/news.css?v=3"><link rel="stylesheet" href="/css/video-showcase.css?v=1"><link rel="stylesheet" href="/css/themes.css?v=2"><link rel="stylesheet" href="/css/publisher-presets.css?v=2"><link rel="stylesheet" href="/css/media-lead.css?v=4"><link rel="stylesheet" href="/css/masthead-refinement.css?v=1"><link rel="stylesheet" href="/css/editorial-grid.css?v=1"><link rel="stylesheet" href="/css/mobile-navigation.css?v=1"><link rel="stylesheet" href="/css/drawer-and-stories.css?v=1">
    <link rel="stylesheet" href="/css/edition-footer.css?v=4">
<link rel="stylesheet" href="/css/reader-upgrades.css?v=6"><link rel="stylesheet" href="/css/reader-community.css?v=8">

@if(is_file(public_path('build/typography.css')))
<link rel="stylesheet" href="/build/typography.css">
@endif
<link rel="stylesheet" href="/css/editorial-quality.css?v=3">
<link rel="stylesheet" href="/css/auth-contrast.css?v=1"><link rel="stylesheet" href="/css/discussion.css?v=1"><link rel="stylesheet" href="/css/shorts-feed.css?v=1"><link rel="stylesheet" href="/css/daily-briefing.css?v=1"><link rel="stylesheet" href="/css/publisher-branding.css?v=1"><link rel="stylesheet" href="/css/news-thumbnails.css?v=1"><link rel="stylesheet" href="/css/home-headlines-ads.css?v={{ substr(hash_file('sha256',public_path('css/home-headlines-ads.css')),0,16) }}"><link rel="stylesheet" href="/css/reader-page-loading.css?v=1"><link rel="stylesheet" href="/css/province-news.css?v=1">
    @endif
    @if($d['template']==='nepal-hd')
        <link rel="stylesheet" href="/css/nepal-hd.css?v={{ substr(hash_file('sha256',public_path('css/nepal-hd.css')),0,16) }}">
        <script src="/js/nepal-hd.js?v=1" defer></script>
    @endif
    @if($whiteBrandInk)
        <link rel="stylesheet" href="/css/white-brand-ink.css?v={{ substr(hash_file('sha256',public_path('css/white-brand-ink.css')),0,16) }}">
    @endif
    @if(is_file(public_path('js/reader-theme.js')))
        <script>{!! file_get_contents(public_path('js/reader-theme.js')) !!}</script>
    @else
        <script src="/js/reader-theme.js?v=2"></script>
    @endif
    <link rel="sitemap" type="application/xml" href="{{ route('sitemap') }}"><meta name="csrf-token" content="{{ csrf_token() }}">
    @include('themes.captcha')
<style>
.theme-lead .site-header .lead-masthead{min-height:0;padding-block:8px}
.theme-lead .center-brand img.tenant-masthead-logo{display:block;width:auto;height:auto;max-height:76px;max-width:min(220px,100%);object-fit:contain}
.theme-lead .round-logo-frame{display:block;width:76px;height:76px;flex:none;overflow:hidden;border-radius:50%;isolation:isolate}
.theme-lead .center-brand .round-logo-frame img.tenant-masthead-logo{width:100%;height:100%;max-width:none;max-height:none;object-fit:cover;transform:scale(var(--logo-zoom,1))}
.footer-brand img,.drawer-brand img{object-fit:contain}
@media(max-width:900px){.theme-lead .round-logo-frame{width:64px;height:64px}}
@media(max-width:600px){.theme-lead .round-logo-frame{width:54px;height:54px}}
@media(max-width:900px){.theme-lead .center-brand img.tenant-masthead-logo{max-height:64px;max-width:min(180px,100%)}}
@media(max-width:600px){.theme-lead .site-header .lead-masthead{padding-block:6px}.theme-lead .center-brand img.tenant-masthead-logo{max-height:54px;max-width:min(130px,100%)}}
</style>
    <link rel="stylesheet" href="/css/sponsorship.css?v=1">
</head>
<body class="public-site{{ $whiteBrandInk?' white-brand-ink':'' }} theme-{{ array_key_exists($d['template'],\App\Themes\Design::TEMPLATES)?$d['template']:'lead' }}" style="--red:{{ $accent }};--deep:{{ $accent }};--navy:{{ $header }};--accent-ink:{{ \App\Themes\Design::ink($accent) }};--header-ink:{{ \App\Themes\Design::ink($header) }};--accent-text:{{ \App\Themes\Design::ink($accent)==='#ffffff'?$accent:'#142539' }}">
    @if($design->preview())
        <div class="preview-banner">Private design preview · Not published <a href="{{ route('design.index') }}">Back to design</a></div>
    @endif
    <div id="reader-page-loading" class="reader-page-loading" data-page-label="{{ \App\Themes\Edition::say('पृष्ठ खुल्दैछ…','Loading page…') }}" data-article-label="{{ \App\Themes\Edition::say('समाचार खुल्दैछ…','Loading article…') }}">
        <div class="reader-loading-track" aria-hidden="true"><span></span></div>
        <div class="reader-loading-label" role="status" aria-live="polite"><span class="reader-loading-spinner" aria-hidden="true"></span><span data-loading-label></span></div>
    </div>
    @if(is_file(public_path('js/reader-page-loading.js')))
        <script>{!! file_get_contents(public_path('js/reader-page-loading.js')) !!}</script>
    @endif
    <div class="page-scroll-progress" aria-hidden="true"><span></span></div>
    <header class="site-header">
        @if($d['template']==='nepal-hd')
            @include('themes.nepal-hd.header')
        @elseif($isLead)
            <div class="wrap lead-masthead">
                <div class="masthead-start"><button class="mobile-menu-toggle" type="button" aria-controls="lead-drawer" aria-expanded="false" aria-label="Open menu" hidden><svg viewBox="0 0 24 24" width="25" height="25" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button><div class="masthead-date">
                    @if($d['show_date'])
                        <time datetime="{{ now()->setTimezone(\App\Themes\Edition::timezone())->toDateString() }}">{{ \App\Themes\Edition::date(now(),true) }}</time>
                    @endif
                </div></div>
                <a class="center-brand" href="{{ \App\Themes\Edition::route('home') }}" aria-label="{{ $d['name'] }} home">
                    @if($logoUrl)
                        @if($d['logo_shape']==='round')
                            <span class="round-logo-frame" style="--logo-zoom:{{ 100/(100-2*max(0,min(25,(int)$d['logo_trim']))) }}"><img class="tenant-masthead-logo" src="{{ $logoUrl }}" alt=""></span>
                        @else
                            <img class="tenant-masthead-logo" src="{{ $logoUrl }}" alt="">
                        @endif
                    @else
                        <b title="{{ $d['name'] }}">{{ $d['name'] }}</b>
                    @endif
                </a>
                <div class="masthead-actions"><button type="button" class="reader-theme-toggle" aria-label="Switch colour theme" hidden>☀</button>@include('themes.language-switch')<a class="header-action" href="{{ \App\Themes\Edition::route('home') }}#latest-news" aria-label="Latest news" title="Latest news"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg></a><details class="site-search"><summary aria-label="Search news"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></summary><form class="search-dropdown" action="{{ \App\Themes\Edition::route('search') }}" method="get"><label class="sr-only" for="search">Search news</label><input id="search" name="q" placeholder="{{ \App\Themes\Edition::say('समाचार खोज्नुहोस्','Search news') }}" maxlength="100" required><button>{{ \App\Themes\Edition::say('खोज्नुहोस्','Search') }}</button></form></details></div>
            </div>
            <dialog id="lead-drawer" class="lead-drawer" aria-label="Main navigation">
                <div class="drawer-header">
                    <a class="drawer-brand" href="{{ \App\Themes\Edition::route('home') }}">
                        @if($logoUrl)
                            <img src="{{ $logoUrl }}" alt="{{ $d['name'] }}">
                        @else
                            <b>{{ $d['name'] }}</b>
                        @endif
                    </a>
                    <button class="drawer-close" type="button" aria-label="Close menu"><svg viewBox="0 0 24 24" width="25" height="25" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 5l14 14M19 5 5 19"/></svg></button>
                </div>
                @include('themes.language-switch')
                @if($d['show_date'])
                    <p class="drawer-date">{{ \App\Themes\Edition::date(now(),true) }}</p>
                @endif
                @if(auth('reader')->check())
                    <p>{{ auth('reader')->user()->name }}</p><form method="post" action="{{ route('reader.logout') }}">@csrf<button class="button secondary">Sign out</button></form>
                @else
                    <a class="reader-signin" href="{{ route('reader.login') }}">{{ \App\Themes\Edition::say('लगइन','Reader sign-in') }}</a>
                @endif
                <form class="drawer-reader-settings" method="post" action="{{ route('reader.interests') }}">
                    @csrf
                    <input type="hidden" name="enabled" value="{{ app(\App\Editorial\ReaderRecommendations::class)->enabled()?'0':'1' }}">
                    <button class="button secondary" type="submit">{{ \App\Themes\Edition::say('मेरो रुचिअनुसार समाचार','Personalised news') }}: {{ app(\App\Editorial\ReaderRecommendations::class)->enabled()?'On':'Off' }}</button>
                </form>
                <form class="drawer-search" action="{{ \App\Themes\Edition::route('search') }}" method="get">
                    <label class="sr-only" for="drawer-q">Search news</label>
                    <input id="drawer-q" name="q" maxlength="100" placeholder="{{ \App\Themes\Edition::say('खोज्नुहोस्...','Search...') }}" required>
                    <button type="submit" aria-label="Search"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button>
                </form>
                <nav class="lead-menubar" id="lead-navigation" aria-label="Categories">
                    <div class="drawer-links">
                        <a href="{{ \App\Themes\Edition::route('home') }}" @if(request()->routeIs('home','home.en')) aria-current="page" @endif>{{ \App\Themes\Edition::say('गृहपृष्ठ','Home') }}</a>
                        <a href="{{ \App\Themes\Edition::route('shorts') }}" @if(request()->routeIs('shorts','shorts.en')) aria-current="page" @endif>{{ \App\Themes\Edition::say('छोटा भिडियो','Shorts') }}</a>@foreach($design->menu($d)->reject(fn($cat)=>in_array($cat->slug,['shorts','demo-shorts'],true)) as $cat)
                            <a href="{{ \App\Themes\Edition::route('category',$cat->slug) }}" @if(request()->routeIs('category','category.en') && request()->route('category')?->id===$cat->id) aria-current="page" @endif>{{ \App\Themes\Edition::category($cat) }}</a>
                        @endforeach
                    </div>
                </nav>
            </dialog>
            <noscript><nav class="wrap" aria-label="Categories"><a href="{{ \App\Themes\Edition::route('home') }}">{{ \App\Themes\Edition::say('गृहपृष्ठ','Home') }}</a> <a href="{{ \App\Themes\Edition::route('shorts') }}" @if(request()->routeIs('shorts','shorts.en')) aria-current="page" @endif>{{ \App\Themes\Edition::say('छोटा भिडियो','Shorts') }}</a>@foreach($design->menu($d)->reject(fn($cat)=>in_array($cat->slug,['shorts','demo-shorts'],true)) as $cat) <a href="{{ \App\Themes\Edition::route('category',$cat->slug) }}">{{ \App\Themes\Edition::category($cat) }}</a> @endforeach</nav></noscript>
        @else
            <div class="top"><div class="wrap top-inner">@if($d['show_date'])<time class="header-date-box" datetime="{{ now()->setTimezone(\App\Themes\Edition::timezone())->toDateString() }}">{{ \App\Themes\Edition::date(now(),true) }}</time>@endif <span>{{ $d['name'] }}</span></div></div>
            <div class="wrap masthead"><button type="button" class="reader-theme-toggle" aria-label="Switch colour theme" hidden>☀</button>@include('themes.language-switch')<a href="{{ \App\Themes\Edition::route('home') }}" class="brand">@if($logoUrl)<img class="publisher-logo" src="{{ $logoUrl }}" alt="{{ $d['name'] }}">@else<span class="brand-mark">{{ mb_substr($d['name'],0,1) }}</span>@endif <span><b>{{ $d['name'] }}</b><small>{{ $d['tagline'] }}</small></span></a><form class="public-search" action="{{ \App\Themes\Edition::route('search') }}" method="get"><label class="sr-only" for="search">Search news</label><input id="search" name="q" placeholder="{{ \App\Themes\Edition::say('समाचार खोज्नुहोस्','Search news') }}" maxlength="100" required><button>{{ \App\Themes\Edition::say('खोज्नुहोस्','Search') }}</button></form></div>
            <nav class="nav"><div class="wrap nav-inner"><a href="{{ \App\Themes\Edition::route('home') }}">{{ \App\Themes\Edition::say('गृहपृष्ठ','Home') }}</a><a href="{{ \App\Themes\Edition::route('shorts') }}" @if(request()->routeIs('shorts','shorts.en')) aria-current="page" @endif>{{ \App\Themes\Edition::say('छोटा भिडियो','Shorts') }}</a>@foreach($design->menu($d)->reject(fn($cat)=>in_array($cat->slug,['shorts','demo-shorts'],true)) as $cat)<a href="{{ \App\Themes\Edition::route('category',$cat->slug) }}">{{ \App\Themes\Edition::category($cat) }}</a>@endforeach</div></nav>
        @endif
    </header>
    <main class="wrap main" @if($d['template']==='nepal-hd') id="nnh-content" @endif>
        @if(!$isLead && $d['template']!=='nepal-hd' && !\App\Themes\HomepageBuilder::enabled($d) && request()->routeIs('home','home.en','design.preview'))
            @include('advertisement',['placement'=>'home_top'])
        @endif
        @yield('content')
    </main>
    @include('themes.footer')
    @include('themes.opening-notices')
    <script src="/js/sticky-reader-header.js?v=1" defer></script>
    <script src="/js/news-interactions.js?v=7" defer></script>
    <script src="/js/editorial-reveal.js?v=2" defer></script>
    <script src="/js/hero-player.js?v=2" defer></script>
    <script src="/js/shorts-player.js?v=3" defer></script>
    <script src="/js/video-showcase.js?v=3" defer></script>
    <script src="/js/article-share.js?v=4" defer></script>
<script src="/js/reader-upgrades.js?v={{ substr(hash_file('sha256',public_path('js/reader-upgrades.js')),0,16) }}" defer></script><script src="/js/reader-modal.js?v=1" defer></script><script src="/js/page-scroll-progress.js?v=1" defer></script><script src="/js/news-thumbnails.js?v=2" defer></script><script src="/js/media-quality.js?v=3" defer></script>@if((app(\App\Tenancy\CurrentSite::class)->get()->publisher_profile['support_message_enabled']??false)===true && !$design->preview())
<details class="publisher-support-note"><summary>{{ \App\Themes\Edition::say('स्वतन्त्र पत्रकारितालाई सहयोग गर्नुहोस्','Support our journalism') }}</summary><p>{{ \App\Themes\Edition::say('विज्ञापन र प्रायोजनले हाम्रो पत्रकारितालाई सहयोग गर्छन्। समाचार पढ्न कुनै बाध्यता छैन।','Advertising and sponsorship help fund our journalism. Your privacy choices are respected, and you can continue reading without changing your settings.') }}</p></details>
@endif
</body>
</html>
