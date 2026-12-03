@extends('admin.layout')
@section('title','Publisher integrations')
@section('content')
<h1>Publisher integrations</h1>
<form method="post" action="{{ route('publisher.integrations.save') }}" class="card form-grid">@csrf
<h2>Public social profiles</h2>
@foreach($social as $name)<label>{{ ucfirst($name) }} URL<input type="url" name="social_{{ $name }}" value="{{ $site->social_links[$name]??'' }}" placeholder="https://"></label>@endforeach
<h2>Google, Facebook and reCAPTCHA credentials</h2>
<p class="muted">Stored encrypted. Blank fields retain saved credentials. Register the callback URLs below with the provider.</p>
@foreach($secrets as $key)<label>{{ ucfirst(str_replace('_',' ',$key)) }} ({{ in_array($key,$configured,true)?'configured':'not set' }})<input type="password" autocomplete="new-password" name="{{ $key }}" maxlength="1024"></label><label class="checkbox"><input type="checkbox" name="clear_{{ $key }}" value="1"> Clear saved value</label>@endforeach
<p>Google callback: {{ route('reader.callback','google') }}</p><p>Facebook callback: {{ route('reader.callback','facebook') }}</p>
<button class="button">Save integrations</button>
</form>
<p><a href="{{ route('billing.index') }}">OpenAI and Azure Speech credentials — Billing &amp; AI</a></p>
@endsection