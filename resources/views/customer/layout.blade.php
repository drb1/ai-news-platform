@php
    $customer = auth('customer')->user();
    $customerAuthenticated = $customer && \App\Commercial\CustomerSecurity::sessionValid(request(),$customer);
    $brand = \App\Commercial\ResellerBrand::for($customerAuthenticated?$customer:null);
@endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>@yield('title','Customer portal') | {{ config('lnn.platform_name') }}</title><link rel="stylesheet" href="/css/platform.css?v=3"><link rel="stylesheet" href="/css/workspace.css?v=1">
    @unless(request()->routeIs('platform.customer.mfa'))
        @include('themes.captcha')
    @endunless
    @include('themes.session-activity')
</head><body @if($customerAuthenticated) class="workspace-ui" @endif><header>@if($customerAuthenticated)<button type="button" class="workspace-menu-toggle secondary" aria-controls="workspace-navigation" aria-expanded="false" hidden>Menu</button>@endif<strong @if($brand) style="border-bottom:3px solid {{ $brand->accent }}" @endif>{{ $brand->brand??config('lnn.platform_name') }}</strong><span>Customer dashboard</span>@if($customerAuthenticated)<form method="post" action="{{ route('platform.customer.logout') }}">@csrf<button>Sign out</button></form>@endif</header><div class="shell">@if($customerAuthenticated)<aside id="workspace-navigation" class="workspace-sidebar" aria-label="Customer navigation"><nav class="workspace-nav">
@php
 $groups=['My account'=>[['platform.customer.index','My websites & services'],['platform.customer.notifications','Notifications'],['platform.customer.tickets','Help & support']], 'Billing'=>[['platform.customer.catalogue','Browse products'],['platform.customer.orders','Cart & orders'],['platform.customer.invoices','Invoices'],['platform.customer.autopay','Automatic payments']], 'Settings'=>[['platform.customer.mfa','Account security'],['platform.customer.agreements','Agreements & SLA']]];
 if($brand && (int)$brand->owner_customer_id===(int)auth('customer')->id())$groups['Settings'][]=['platform.customer.reseller','Reseller overview'];
@endphp
@foreach($groups as $heading=>$links)<section class="workspace-nav-group"><h2>{{ $heading }}</h2>@foreach($links as [$name,$label])<a href="{{ route($name) }}" @if(request()->routeIs($name)) class="is-current" aria-current="page" @endif>{{ $label }}</a>@endforeach</section>@endforeach
</nav></aside>@endif<main>@if(session('notice'))<div class="notice" role="status">{{ session('notice') }}</div>@endif @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif @yield('content')@if($brand)<p>Brand support: {{ $brand->support_email }} · Platform operated by {{ config('lnn.platform_name') }}</p>@endif</main></div><script src="/js/workspace.js?v=1" defer></script></body></html>
