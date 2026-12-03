<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title','Newsroom') | {{ app(\App\Tenancy\CurrentSite::class)->get()->name }}</title>
    @if(app(\App\Themes\Design::class)->founder())
        <link rel="icon" href="{{ asset('images/lnn-round-logo.webp') }}" type="image/webp">
    @endif
    <link rel="stylesheet" href="{{ asset('css/news.css') }}">
    <link rel="stylesheet" href="/css/themes.css?v=3">
@include('themes.captcha')
@include('themes.session-activity')
</head>
<body class="admin-body{{ app(\App\Tenancy\CurrentSite::class)->get()->organisation->slug==='london-nepal-news'?' founder-admin':'' }}">
    @php
        $site = app(\App\Tenancy\CurrentSite::class)->get();
        $access = app(\App\Editorial\Access::class);
        $role = $access->role();
    @endphp
    <header class="admin-header">
        <div class="wrap admin-nav">
            <a class="brand" href="{{ route('admin.index') }}">
                @if($site->organisation->slug==='london-nepal-news')
                    <img class="admin-brand-logo" src="{{ asset('images/lnn-round-logo.webp') }}" alt="{{ $site->name }}">
                @else
                    <span class="brand-mark">{{ strtoupper(substr($site->name,0,1)) }}</span>
                @endif
                <b>NEWSROOM</b>
            </a>
            <div class="admin-links">
                <a href="{{ route('admin.index') }}">Articles</a>
                @if(in_array($role, ['owner', 'editor'], true))
                    <a href="{{ route('editorial.categories') }}">Categories</a>
                    <a href="{{ route('editorial.media') }}">Media</a>
                    <a href="{{ route('publisher.shorts') }}">Shorts</a>
                    <a href="{{ route('reader.moderate') }}">Comments</a>
                @endif

                @if($role === 'owner')
                    <a href="{{ route('editorial.staff') }}">Staff</a>
                    <a href="{{ route('design.index') }}">Design</a>
                    <a href="{{ route('publisher.profile') }}">Publisher profile</a>
                    <a href="{{ route('publisher.integrations') }}">Integrations</a><a href="{{ route('publisher.monitoring') }}">Monitoring</a>
                    <a href="{{ route('editorial.ads') }}">Ads</a>
                    @if((int) $site->id === (int) $site->organisation->websites()->min('id'))
                        <a href="{{ route('billing.index') }}">Billing &amp; AI</a>
                    @endif
                @endif

                <a href="{{ route('home') }}">View website ↗</a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="button secondary">Sign out</button>
                </form>
            </div>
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
</body>
</html>
