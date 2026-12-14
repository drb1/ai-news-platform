@php
    $brandDesign=app(\App\Themes\Design::class);
    $brandSettings=$brandDesign->current();
    $brandAccent=\App\Themes\Design::color($brandSettings['accent'],'#b4232b');
    $brandHeader=\App\Themes\Design::color($brandSettings['header'],'#142539');
    $isNepalHd=($brandSettings['template']??null)==='nepal-hd';
    $whiteBrandInk=\App\Themes\Design::prefersWhiteBrandInk($brandSettings,app(\App\Tenancy\CurrentSite::class)->get()->publisher_profile??[]);
    if($whiteBrandInk){
        $brandAccent=\App\Themes\Design::whiteInkBackground($brandAccent);
        $brandHeader=\App\Themes\Design::whiteInkBackground($brandHeader);
    }
    $brandLogo=$brandDesign->logo($brandSettings);
    $brandLogoUrl=$brandLogo?route('design.logo',[],false):null;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title','Newsroom') | {{ app(\App\Tenancy\CurrentSite::class)->get()->name }}</title>
    @if($brandLogoUrl)
        <link rel="icon" href="{{ $brandLogoUrl }}">
    @endif
    @php $adminBundle=public_path('build/admin-newsroom.css'); @endphp
    @if(is_file($adminBundle) && !request()->routeIs('publisher.password.*'))
        <link rel="stylesheet" href="/build/admin-newsroom.css?v={{ substr(hash_file('sha256',$adminBundle),0,16) }}">
    @else
        <link rel="stylesheet" href="{{ asset('css/news.css') }}">
        <link rel="stylesheet" href="/css/themes.css?v=4">
        <link rel="stylesheet" href="/css/newsroom-sidebar.css?v=3">
        @if(is_file(public_path('build/typography.css')))
            <link rel="stylesheet" href="/build/typography.css">
        @endif
        <link rel="stylesheet" href="/css/editorial-quality.css?v=2">
        @if(request()->routeIs('publisher.password.*'))
            <script src="/js/reader-theme.js?v=3"></script>
            <link rel="stylesheet" href="/css/auth-contrast.css?v=1">
        @endif
        <link rel="stylesheet" href="/css/publisher-branding.css?v=1">
        <link rel="stylesheet" href="/css/admin-navigation.css?v=1">
    @endif
    @if($isNepalHd)
        <link rel="stylesheet" href="/css/nepal-hd-admin.css?v={{ substr(hash_file('sha256',public_path('css/nepal-hd-admin.css')),0,16) }}">
    @endif
    @if($whiteBrandInk)
        <link rel="stylesheet" href="/css/white-brand-ink.css?v={{ substr(hash_file('sha256',public_path('css/white-brand-ink.css')),0,16) }}">
    @endif
    <link rel="stylesheet" href="/css/newsroom-refinement.css?v={{ substr(hash_file('sha256',public_path('css/newsroom-refinement.css')),0,16) }}">
    @include('themes.captcha')
    @include('themes.session-activity')
<style>.newsroom-brand img.admin-brand-logo{object-fit:contain;width:44px;height:44px}</style>
</head>
<body class="admin-body{{ $whiteBrandInk?' white-brand-ink':'' }}{{ $isNepalHd?' admin-theme-nepal-hd':'' }}" style="--red:{{ $brandAccent }};--deep:{{ $brandAccent }};--navy:{{ $brandHeader }};--admin-accent-ink:{{ \App\Themes\Design::ink($brandAccent) }};--accent-ink:{{ \App\Themes\Design::ink($brandAccent) }};--header-ink:{{ \App\Themes\Design::ink($brandHeader) }}">
    @php
        $site = app(\App\Tenancy\CurrentSite::class)->get();
        $access = app(\App\Editorial\Access::class);
        $role = $access->role();
    @endphp
    @php
        $universal=\App\Cms\WebsiteTypes::enabled($site)&&$access->can('cms.content');
        $management=request()->routeIs('publisher.management','billing.*','design.*','publisher.profile*','publisher.integrations*','publisher.storage.*','publisher.cdn.*','publisher.monitoring','publisher.wordpress.*');
        $groups=[];
        if($management && $role==='owner'){
            $groups['Website management']=[['publisher.management','Overview','publisher.management','▤'],['design.index','Website design','design.*','◈'],['publisher.profile','Publisher profile','publisher.profile*','◉'],['publisher.integrations','Integrations','publisher.integrations*','⚙']];
            $groups['Hosting']=[['publisher.storage.index','Storage & backups','publisher.storage.*','▤'],['publisher.cdn.index','CDN delivery','publisher.cdn.*','↗'],['publisher.monitoring','Monitoring','publisher.monitoring','≋'],['publisher.wordpress.index','WordPress migration','publisher.wordpress.*','⇥']];
            if((int)$site->id===(int)\App\Models\Website::where('organisation_id',$site->organisation_id)->min('id'))$groups['Services']=[['billing.index','Billing & AI services','billing.*','◈']];
        }else{
            $groups['Workspace']=[['admin.index','Overview','admin.index','▤']];
            if($universal){
                $groups['Content']=[['cms.index','Pages & modules','cms.index|cms.create|cms.edit','▤']];
                if($role==='owner')$groups['Content'][]=['cms.enquiries','Website enquiries','cms.enquiries|cms.enquiry.*','✉'];
            }else{
                if($access->canCreateArticles())$groups['Editorial'][]=['admin.create','New article','admin.create','＋'];
                if($access->canReadArticles())$groups['Editorial'][]=['admin.index','All articles','admin.index','▤'];
                if($access->can('categories.manage'))$groups['Editorial'][]=['editorial.categories','Categories','editorial.categories*','▦'];
                if($access->can('shorts.manage'))$groups['Editorial'][]=['publisher.shorts','Shorts','publisher.shorts*','▷'];
                if($access->can('ai.automation'))$groups['AI workspace']=[['admin.automation','AI automation','admin.automation*','✦']];
                if($access->can('comments.moderate'))$groups['Community'][]=['reader.moderate','Comments & moderation','reader.moderate','◫'];
                if($access->can('newsletter.manage'))$groups['Community'][]=['publisher.readerSettings','Newsletter','publisher.readerSettings*','✉'];
            }
            if($access->can('media.manage'))$groups['Content tools'][]=['editorial.media','Media library','editorial.media*','▧'];
            if($access->can('notices.manage')&&(!$universal||$role==='owner'))$groups['Content tools'][]=['editorial.notices','Website notices','editorial.notices*','◉'];
            if($access->can('ads.manage')&&!$universal)$groups['Audience'][]=['editorial.ads','Advertisements','editorial.ads*|editorial.sponsorship.*','▣'];
            if($access->can('analytics.view')&&!$universal)$groups['Audience'][]=['editorial.analytics','Analytics','editorial.analytics*','≋'];
            if($role==='owner')$groups['Team'][]=['editorial.staff','Staff & roles','editorial.staff*','♙'];
            $groups['Account']=[['publisher.password.change','Change password','publisher.password.*','⚿']];
        }
    @endphp
    <div class="admin-navigation-progress" aria-hidden="true"><span></span></div>
    <div id="admin-navigation-status" class="admin-navigation-status" role="status" aria-live="polite"></div>
    <div class="newsroom-shell">
        <aside class="newsroom-sidebar" id="newsroom-sidebar" aria-label="Newsroom navigation">
            <a class="newsroom-brand" href="{{ route('admin.index') }}">
                @if($brandLogoUrl)
                    <img class="admin-brand-logo" src="{{ $brandLogoUrl }}" alt="">
                @else
                    <span class="brand-mark">{{ strtoupper(substr($site->name,0,1)) }}</span>
                @endif
                <span><strong>{{ $management?'Website management':($universal?'Website workspace':'Newsroom') }}</strong><small>{{ $site->name }}</small></span>
            </a>
            <nav class="newsroom-menu">
                @foreach($groups as $label=>$links)
                    @if($label==='Advanced')<details class="newsroom-menu-group" @if(request()->routeIs('publisher.wordpress.*','publisher.monitoring')) open @endif><summary class="newsroom-advanced-label">Advanced settings</summary>@else<section class="newsroom-menu-group"><h2>{{ $label }}</h2>@endif
                        @foreach($links as [$name,$title,$pattern,$symbol])
                            @php
                                $selected=request()->routeIs(...explode('|',$pattern))||($name==='admin.index'&&request()->routeIs('admin.edit','admin.revisions'));
                            @endphp
                            <a href="{{ route($name) }}" class="newsroom-menu-link{{ $selected?' active':'' }}" @if($selected) aria-current="page" @endif><span aria-hidden="true" class="newsroom-menu-symbol">{{ $symbol }}</span><span>{{ $title }}</span></a>
                        @endforeach
                    @if($label==='Advanced')</details>@else</section>@endif
                @endforeach
            </nav>
        </aside>
        <button class="newsroom-backdrop" type="button" aria-label="Close navigation" hidden></button>
        <div class="newsroom-workspace">
            <header class="newsroom-topbar">
                <div class="newsroom-topbar-title">
                    <button type="button" class="newsroom-menu-toggle" aria-label="Toggle navigation" aria-controls="newsroom-sidebar" aria-expanded="false">☰</button>
                    <span>@yield('title','Newsroom')</span>
                </div>
                <div class="newsroom-account">
                    @if($role==='owner')
                        @if(!config('remote.mode'))
                        <a href="https://{{ config('lnn.platform_host') }}/platform-admin/customer">Customer dashboard</a>
                        @endif
                        @if($management)
                        <a href="{{ route('admin.index') }}">Back to newsroom</a>
                        @elseif(config('remote.mode') || !session('publisher_customer_sso'))
                        <a href="{{ route('publisher.management') }}">Website management</a>
                        @endif
                    @endif
                    <a href="{{ route('home') }}" target="_blank" rel="noopener">View website ↗</a>
                    <span class="newsroom-user">{{ auth()->user()?->name }}</span>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button class="button secondary">Sign out</button>
                    </form>
                </div>
            </header>
    <main class="wrap main">
        @if(session('notice'))
            <div class="notice" role="status">{{ session('notice') }}</div>
        @endif
        @if($errors->any())
            <div class="error" role="alert">
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>
        </div>
    </div>
    @php $adminShell=public_path('build/admin-shell.js'); @endphp
    @if(is_file($adminShell))
        <script src="/build/admin-shell.js?v={{ substr(hash_file('sha256',$adminShell),0,16) }}" defer></script>
    @else
        <script src="/js/newsroom-sidebar.js?v=1" defer></script>
        <script src="/js/admin-navigation.js?v=1" defer></script>
    @endif
</body>
</html>
