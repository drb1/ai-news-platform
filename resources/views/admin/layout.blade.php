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
        $universal=\App\Cms\WebsiteTypes::enabled($site)&&in_array($role,['owner','editor'],true);
        $groups=['Editorial'=>[['admin.create','New article','admin.create','＋'],['admin.index','All articles','admin.index','▤']]];
        if(in_array($role,['owner','editor'],true)){
            $groups['Editorial'][]=['editorial.categories','Categories','editorial.categories*','▦'];
            $groups['Editorial'][]=['editorial.media','Media library','editorial.media*','▧'];
            $groups['Editorial'][]=['publisher.shorts','Shorts','publisher.shorts*','▷'];
            $groups['Community']=[['reader.moderate','Comments & moderation','reader.moderate','◫']];
        }
        if($role==='owner'){
            $community=$groups['Community']??[];unset($groups['Community']);
            $groups['AI workspace']=[['admin.automation','AI automation','admin.automation*','✦']];
            $groups['Community']=$community;
            $groups['Community'][]=['publisher.readerSettings','Newsletter & SEO','publisher.readerSettings*','✉'];
            $groups['Website']=[['design.index','Website design','design.*','◈'],['editorial.ads','Advertisements','editorial.ads*|editorial.sponsorship.*','▣'],['editorial.notices','Website notices','editorial.notices*','◉'],['editorial.analytics','Analytics','editorial.analytics*','≋'],['publisher.profile','Publisher profile','publisher.profile*','◉']];
            $groups['Settings']=[['editorial.staff','Staff','editorial.staff*','♙'],['publisher.integrations','Integrations','publisher.integrations*','⚙'],['publisher.storage.index','Storage','publisher.storage.*','▤'],['publisher.cdn.index','CDN delivery','publisher.cdn.*','↗'],['publisher.password.change','Change password','publisher.password.*','⚿']];
            $groups['Advanced'][]=['publisher.monitoring','Monitoring','publisher.monitoring','≋'];
            $groups['Advanced'][]=['publisher.wordpress.index','WordPress migration','publisher.wordpress.*','⇥'];
            if((int)$site->id===(int)\App\Models\Website::where('organisation_id',$site->organisation_id)->min('id'))$groups['Settings'][]=['billing.index','Billing & AI','billing.*','◈'];
        }
        if($universal){
            unset($groups['Editorial'],$groups['Community'],$groups['AI workspace']);
            $groups=['Content'=>[['cms.index','Website workspace','cms.index|cms.create|cms.edit','▤'],['editorial.media','Media library','editorial.media*','▧']]]+$groups;
            if($role==='owner'){
                $groups['Website']=[['cms.index','Pages & modules','cms.index','◈'],['cms.enquiries','Website enquiries','cms.enquiries|cms.enquiry.*','✉'],['publisher.profile','Website profile','publisher.profile*','◉']];
                $groups['Advanced']=[['publisher.monitoring','Monitoring','publisher.monitoring','≋']];
            }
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
                <span><strong>{{ $universal?'Website workspace':'Newsroom' }}</strong><small>{{ $site->name }}</small></span>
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
                    @if($role==='owner'&&!config('remote.mode'))
                        <a href="https://{{ config('lnn.platform_host') }}/platform-admin/customer">Customer dashboard</a>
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
