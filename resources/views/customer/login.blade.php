@extends('customer.layout')
@section('title','Customer sign in')
@section('content')
<section class="panel login"><h1>Customer sign in</h1><p>Use your commercial account, separate from your newsroom or platform administrator login.</p><form method="post" action="{{ route('platform.customer.authenticate') }}">@csrf<label>Email <input type="email" name="email" autocomplete="username" required></label><label>Password <input type="password" name="password" autocomplete="current-password" required></label><button>Sign in</button></form><p><a href="{{ route('platform.customer.setup') }}">Activate account or set a new password</a> using the secure code supplied by your operator.</p></section>
<p><a href="{{ route('platform.customer.security.form','reset') }}">Forgot password?</a> · <a href="{{ route('platform.customer.security.form','verify') }}">Verify email</a>@if(config('commercial.registration_enabled')) · <a href="{{ route('platform.customer.register') }}">Create account</a>@endif</p>
@endsection
