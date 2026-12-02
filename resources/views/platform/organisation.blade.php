@extends('platform.layout')
@section('title',$organisation->name)
@section('content')
<a href="{{ route('platform.organisations') }}">← All publishers</a><h1>{{ $organisation->name }}</h1>
<section class="panel"><h2>Organisation details</h2><form method="post" action="{{ route('platform.organisation.rename',$organisation) }}">@csrf<label>Name<input name="name" value="{{ $organisation->name }}" required></label><button>Save name</button></form></section>
@php($lic=$organisation->licence)
@if($lic)<section class="panel"><h2>Licence</h2><p>{{ ucfirst($lic->kind) }} · {{ $lic->plan->name }} · {{ $lic->isActive()?'Active':'Inactive' }}</p><p class="muted">AI billing: {{ $lic->ai_mode }}. Hosting and update dates are informational only. Licence type and purchased plan cannot be changed here.</p>
<form action="{{ route('platform.licence.update',$organisation) }}" method="post">@csrf<div class="fields"><label>Status<select name="status"><option value="active" @selected($lic->status==='active')>Active</option><option value="suspended" @selected($lic->status==='suspended')>Suspended</option></select></label>
@if($lic->kind==='subscription')<label>Subscription end date<input type="date" name="ends_at" value="{{ $lic->ends_at?->format('Y-m-d') }}" required></label>@endif
<label>Hosting until<input type="date" name="hosting_until" value="{{ $lic->hosting_until?->format('Y-m-d') }}"></label><label>Updates until<input type="date" name="updates_until" value="{{ $lic->updates_until?->format('Y-m-d') }}"></label></div><label>Reason for change<input name="reason" required maxlength="500"></label><button>Save licence</button></form></section>@endif
<section class="panel"><h2>Websites</h2><p class="muted">Verify DNS ownership and configure TLS externally before confirming activation. The platform does not perform DNS verification yet.</p>
@foreach($organisation->websites as $site)<div class="site-row"><div><strong>{{ $site->name }}</strong><small>{{ $site->domain }} · {{ $site->active?'Active':'Inactive' }}</small></div><form method="post" action="{{ route('platform.sites.status',[$organisation,$site->id]) }}">@csrf<input type="hidden" name="active" value="{{ $site->active?0:1 }}">@unless($site->active)<label class="check"><input type="checkbox" name="verified" value="1" required> Domain ownership and TLS verified</label>@endunless<button class="secondary">{{ $site->active?'Deactivate':'Activate' }}</button></form></div>@endforeach
<form method="post" action="{{ route('platform.sites.create',$organisation) }}">@csrf<div class="fields"><label>Website name<input name="name" required></label><label>Domain<input name="domain" required></label></div><button>Add inactive website</button></form></section>
<section class="panel"><h2>AI usage this month</h2>@include('platform.usage')</section>
@endsection
