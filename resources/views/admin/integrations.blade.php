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
@foreach(['google','facebook'] as $provider)
<label>{{ ucfirst($provider) }} callback URL<input type="url" name="{{ $provider }}_callback" value="{{ old($provider.'_callback',$site->integration_secrets[$provider.'_callback']??config('services.'.$provider.'.redirect')??route('reader.callback',$provider)) }}" maxlength="1024"></label>
@endforeach
<p class="muted">Use this publisher's domain and exact callback path. Register the same URL in Google or Facebook. Clear the field to restore the default.</p>
<button class="button">Save integrations</button>
</form>
<p><a href="{{ route('billing.index') }}">OpenAI and Azure Speech credentials — Billing &amp; AI</a></p>
@endsection