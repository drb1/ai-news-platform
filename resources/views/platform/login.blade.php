@extends('platform.layout')
@section('title','Sign in')
@section('content')
<section class="panel login"><h1>Platform administrator</h1><p class="muted">Restricted to authorised platform operators.</p><form method="post" action="{{ route('platform.authenticate') }}">@csrf
<label>Email<input type="email" name="email" autocomplete="username" value="{{ old('email') }}" required></label><label>Password<input type="password" name="password" autocomplete="current-password" required></label><button>Sign in</button></form></section>
@endsection
