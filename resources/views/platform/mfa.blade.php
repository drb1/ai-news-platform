@extends('platform.layout')
@section('title','Administrator verification')
@section('content')
<section class="panel login auth-card"><h1>Two-step verification</h1>
@if($secret)
<p>Set up an authenticator app using manual entry. Account: {{ $email }}. Type: time-based, 6 digits, 30 seconds.</p><p><strong>Setup key:</strong> <code>{{ $secret }}</code></p><p>Keep this key private. If you lose your authenticator, contact the server operator for recovery.</p>
@else
<p>Enter the current six-digit code from your authenticator.</p>
@endif
<form method="post" action="{{ route('platform.mfa.verify',[],false) }}">@csrf<label>Current password<input type="password" name="password" autocomplete="current-password" required></label><label>Authenticator code<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label><button type="submit">Verify</button></form>
</section>
@endsection
