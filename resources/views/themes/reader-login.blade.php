@extends('layout')
@section('title','Reader sign-in')
@section('content')
<section class="reader-community auth-card"><h1>Reader sign-in</h1><p>Sign in to join the discussion. We store your provider identity and display name, not your social account password.</p>
@if($errors->any())
<div class="error" role="alert">{{ $errors->first() }}</div>
@endif
@forelse($providers as $provider)
<form method="post" action="{{ route('reader.auth',$provider,false) }}">@csrf
<input type="hidden" name="return" value="{{ $returnPath }}">
<button class="button" type="submit">Continue with {{ ucfirst($provider) }}</button></form>
@empty
<p>Social sign-in is currently unavailable. Please contact this publisher.</p>
@endforelse
<p><a href="{{ route('privacy.en') }}">Privacy policy</a> · <a href="{{ route('terms.en') }}">Terms of use</a></p><p><a href="{{ $returnPath }}">Return to news</a></p></section>
@endsection