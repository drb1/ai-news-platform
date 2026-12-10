<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title','Platform administration') | {{ config('lnn.platform_name') }}</title>
    <link rel="stylesheet" href="/css/platform.css?v=3">
    <link rel="stylesheet" href="/css/workspace.css?v=2">
    @unless(auth('platform')->check())
        <script src="/js/reader-theme.js?v=2"></script>
        <link rel="stylesheet" href="/css/auth-contrast.css?v=1">
    @endunless
    @include('themes.captcha')
    @include('themes.session-activity')
    <link rel="stylesheet" href="/css/publisher-branding-form.css?v=1">
    <link rel="stylesheet" href="/css/platform-admin-refinement.css?v={{ substr(hash_file('sha256',public_path('css/platform-admin-refinement.css')),0,16) }}">
    <script src="/js/publisher-branding.js?v=1" defer></script>
</head>
<body class="platform-operator {{ auth('platform')->check() ? 'workspace-ui' : 'platform-auth' }}">
    <header>
        @if(auth('platform')->check())
            <button type="button" class="workspace-menu-toggle secondary" aria-controls="workspace-navigation" aria-expanded="false" hidden>Menu</button>
        @endif
        <strong>{{ config('lnn.platform_name') }}</strong>
        <span>Platform administration</span>
        @if(auth('platform')->check())
            <span class="workspace-page-title">@yield('title','Overview')</span>
            <form action="{{ route('platform.logout') }}" method="post">
                @csrf
                <button class="secondary">Sign out</button>
            </form>
        @endif
    </header>
    <div class="shell">
        @if(auth('platform')->check())
            @include('platform.navigation')
        @endif
        <main>
            @if(session('notice'))
                <div class="notice" role="status">{{ session('notice') }}</div>
            @endif
            @if($errors->any())
                <div class="error" role="alert">
                    <strong>Check the following:</strong>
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
    <script src="/js/owner-setup.js" defer></script>
    <script src="/js/workspace.js?v=1" defer></script>
</body>
</html>
