@extends('customer.layout')
@section('title','Set customer password')
@section('content')
<section class="panel login"><h1>Set your password</h1><form method="post" data-one-time-code action="{{ route('platform.customer.setup.save') }}">@csrf<label>One-time code <input type="password" name="code" autocomplete="off" required></label><label>Password (12–72 characters) <input type="password" name="password" autocomplete="new-password" required></label><label>Confirm password <input type="password" name="password_confirmation" autocomplete="new-password" required></label><button>Set password</button></form><a href="{{ route('platform.customer.login') }}">Back to sign in</a></section>
@endsection
