@extends('admin.layout')
@section('title','Change password')
@section('content')
<section class="card login auth-card newsroom-auth-card"><h1>Change your password</h1><p>Choose a private password before accessing your newsroom.</p><form method="post" action="{{ route('publisher.password.save',[],false) }}" class="form-grid">@csrf
<label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label>
<label>New password<input name="password" type="password" autocomplete="new-password" minlength="16" maxlength="72" required></label>
<label>Confirm new password<input name="password_confirmation" type="password" autocomplete="new-password" minlength="16" maxlength="72" required></label>
<button class="button">Change password</button></form></section>
@endsection