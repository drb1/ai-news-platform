@php
    $activityRoute=null;
    $idleRemaining=null;
    if(request()->routeIs('platform.customer.*')){
        $customer=auth('customer')->user();
        if($customer && \App\Commercial\CustomerSecurity::sessionValid(request(),$customer)){
            $activityRoute='platform.customer.activity';
            $idleRemaining=app(\App\Commercial\CustomerSession::class)->remaining(session(\App\Commercial\CustomerSession::KEY),(int)$customer->id,(int)$customer->session_version);
        }
    }elseif(request()->routeIs('platform.*')){
        if(auth('platform')->check() && auth('platform')->user()->role==='platform_admin')$activityRoute='platform.activity';
    }elseif(request()->is('newsroom','newsroom/*') && auth('web')->check() && app(\App\Editorial\Access::class)->member()){
        $activityRoute='admin.activity';
        if(is_array($sso=session('publisher_customer_sso'))){
            $idleRemaining=app(\App\Commercial\CustomerSession::class)->remaining($sso['portal_session']??null,(int)($sso['customer_id']??0),(int)($sso['customer_version']??-1));
        }
    }
@endphp
@if($activityRoute)
<meta name="session-activity-url" content="{{ route($activityRoute,[],false) }}">
<meta name="session-activity-token" content="{{ csrf_token() }}">
@if($idleRemaining!==null)
<meta name="session-idle-remaining" content="{{ $idleRemaining }}">
<meta name="session-sign-in-url" content="{{ request()->routeIs('platform.customer.*')?route('platform.customer.login',[],false):'https://'.config('lnn.platform_host').'/platform-admin/customer/login' }}">
@endif
<script src="/js/session-activity.js?v=2" defer></script>
@endif
