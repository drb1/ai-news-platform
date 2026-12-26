@extends($platform?'platform.layout':'layout')
@section('title',$token?'Set a new password':'Reset password')
@section('content')
@php($recoveryUnavailable = !$platform && \App\Http\Middleware\VerifyRecaptcha::recoveryUnavailable())
<section class="card login auth-card"><h1>{{ $token?'Set a new password':'Forgot password?' }}</h1>
@if(session('recovery_notice'))<p role="status">{{ session('recovery_notice') }}</p>@endif
@if($recoveryUnavailable)<p role="alert">{{ \App\Http\Middleware\VerifyRecaptcha::RECOVERY_UNAVAILABLE }}</p>
@elseif($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post" action="{{ route(($platform?'platform.':'').($token?'password.update':'password.email'),[],false) }}" class="form-grid">
@csrf
<label>Email<input type="email" name="email" value="{{ old('email',request('email')) }}" required autocomplete="email"></label>
@if($token)
<input type="hidden" name="token" value="{{ $token }}">
<label>New password<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<label>Confirm password<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
@endif
<button class="button" @disabled($recoveryUnavailable)>{{ $token?'Update password':'Send reset link' }}</button>
</form><p><a href="{{ route($platform?'platform.login':'login') }}">Return to sign in</a></p>
</section>
@endsection