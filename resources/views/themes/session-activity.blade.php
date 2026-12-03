@php
    $activityRoute=null;
    if(request()->routeIs('platform.*')){
        if(auth('platform')->check() && auth('platform')->user()->role==='platform_admin')$activityRoute='platform.activity';
    }elseif(auth('web')->check() && app(\App\Editorial\Access::class)->role()){
        $activityRoute='admin.activity';
    }elseif(auth('reader')->check()){
        $activityRoute='reader.activity';
    }
@endphp
@if($activityRoute)
<meta name="session-activity-url" content="{{ route($activityRoute) }}">
<meta name="session-activity-token" content="{{ csrf_token() }}">
<script src="/js/session-activity.js?v=1" defer></script>
@endif