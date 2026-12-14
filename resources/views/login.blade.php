@extends('layout')
@section('lang','en')
@section('title','Newsroom sign-in | '.app(\App\Tenancy\CurrentSite::class)->get()->name)
@section('content')
<div class="login card auth-card"><span class="eyebrow">EDITORIAL ACCESS</span><h1>Newsroom sign-in</h1>@if($errors->any())<div class="error">{{ $errors->first() }}</div>@endif<form method="post" action="{{ route('login',[],false) }}" class="form-grid">@csrf<label>Email<input name="email" type="email" autocomplete="username" value="{{ old('email') }}" required></label><label>Password<input name="password" type="password" autocomplete="current-password" required></label><button class="button">Sign in</button></form><p><a href="{{ route('password.request') }}">Forgot newsroom password?</a></p>
@unless(config('remote.mode'))<hr><p>Publisher owner? Use your customer dashboard for your websites, domains and billing, then open your newsroom.</p><p><a class="button" href="https://{{ config('lnn.platform_host') }}/platform-admin/customer/login">Customer account sign-in</a></p>@endunless
@if(session('recovery_notice'))<p role="status">{{ session('recovery_notice') }}</p>@endif</div>
@endsection
