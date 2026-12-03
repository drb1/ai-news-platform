@extends('layout')
@section('title','Reader sign-in')
@section('content')
<section class="reader-community auth-card"><h1>Reader sign-in</h1><p>Sign in to join the discussion.</p>
@if($errors->any())
<div class="notice">{{ $errors->first() }}</div>
@endif
@forelse($providers as $provider)
<form method="post" action="{{ route('reader.auth',$provider) }}">@csrf
<input type="hidden" name="return" value="{{ request()->query('return','/') }}">
<button class="button" type="submit">Continue with {{ ucfirst($provider) }}</button></form>
@empty
<p>Social sign-in is not configured yet.</p>
@endforelse
</section>
@endsection