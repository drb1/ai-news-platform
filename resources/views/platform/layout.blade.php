<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>@yield('title','Platform administration') | {{ config('lnn.platform_name') }}</title><link rel="stylesheet" href="/css/platform.css?v=3">@unless(auth('platform')->check())<script src="/js/reader-theme.js?v=2"></script><link rel="stylesheet" href="/css/auth-contrast.css?v=1">@endunless
@include('themes.captcha')
@include('themes.session-activity')
<link rel="stylesheet" href="/css/publisher-branding-form.css?v=1"><script src="/js/publisher-branding.js?v=1" defer></script></head><body @unless(auth('platform')->check()) class="platform-auth" @endunless>
<header><strong>{{ config('lnn.platform_name') }}</strong><span>Platform administration</span>@if(auth('platform')->check())<form action="{{ route('platform.logout') }}" method="post">@csrf<button class="secondary">Sign out</button></form>@endif</header>
<div class="shell">@if(auth('platform')->check())<aside><nav><a href="{{ route('platform.index') }}">Overview</a><a href="{{ route('platform.organisations') }}">Publishers</a><a href="{{ route('platform.plans') }}">Plans &amp; prices</a><a href="{{ route('platform.orders') }}">Billing orders</a><a href="{{ route('platform.server.index') }}">Server &amp; storage</a>@unless(config('remote.mode'))<a href="{{ route('platform.enquiries') }}">Publisher enquiries</a><a href="{{ route('platform.globalAi.index') }}">AI Services</a><a href="{{ route('platform.remote.index') }}">Remote servers</a>@endunless<a href="{{ route('platform.audit') }}">Audit trail</a></nav></aside>@endif<main>
@if(session('notice'))<div class="notice" role="status">{{ session('notice') }}</div>@endif
@if($errors->any())<div class="error" role="alert"><strong>Check the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')
</main></div><script src="/js/owner-setup.js" defer></script></body></html>
