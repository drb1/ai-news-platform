@extends('admin.layout')
@section('title','Publisher integrations')
@section('content')
<h1>Publisher integrations</h1>
<form method="post" action="{{ route('publisher.integrations.save',[],false) }}" class="card form-grid">@csrf
<h2>Public social profiles</h2>
@foreach($social as $name)<label>{{ ucfirst($name) }} URL<input type="url" name="social_{{ $name }}" value="{{ $site->social_links[$name]??'' }}" placeholder="https://"></label>@endforeach
<h2>Reader authentication</h2>
<p class="muted">Each website uses its own OAuth app credentials. Keys are encrypted and never displayed. Blank fields retain saved values. Register the exact callback with the provider; client IDs with existing reader accounts cannot be replaced through this screen. Rotate secrets or disable the provider instead.</p>
@foreach(['google','facebook'] as $provider)
@php($ready=app(\App\Http\Controllers\ReaderAuthController::class)->configured($provider))
<section class="card">
<h3>{{ ucfirst($provider) }} sign-in</h3>
<p role="status">{{ $ready?'Configured — test real sign-in in a private browser window.':'Not ready — configure credentials, callback and enable sign-in.' }}</p>
<p><a href="{{ $provider==='google'?'https://console.cloud.google.com/auth/clients':'https://developers.facebook.com/apps/' }}" target="_blank" rel="noopener noreferrer">Open {{ ucfirst($provider) }} developer console ↗</a></p>
<input type="hidden" name="{{ $provider }}_enabled" value="0"><label class="checkbox"><input type="checkbox" name="{{ $provider }}_enabled" value="1" @checked($site->integration_secrets[$provider.'_enabled']??true)> Enable reader sign-in</label>
@foreach(['client_id','client_secret'] as $part)
@php($key=$provider.'_'.$part)
<label>{{ ucfirst(str_replace('_',' ',$part)) }} ({{ in_array($key,$configured,true)?'configured':'not set' }})<input type="password" autocomplete="new-password" name="{{ $key }}" maxlength="1024"></label>
<label class="checkbox"><input type="checkbox" name="clear_{{ $key }}" value="1"> Clear saved value</label>
@endforeach
<label>Authorized callback URL<input type="url" name="{{ $provider }}_callback" value="{{ $site->integration_secrets[$provider.'_callback']??route('reader.callback',$provider) }}" maxlength="1024"></label>
<p class="muted">Configure consent and public access in the provider console. Publish accurate <a href="{{ route('publisher.profile') }}">privacy and terms pages</a> before public launch. Register this exact HTTPS callback in production. Clearing it restores the current website's default callback.</p>
</section>
@endforeach
<h2>Spam protection (reCAPTCHA)</h2>
@foreach(['recaptcha_site_key','recaptcha_secret_key'] as $key)<label>{{ ucfirst(str_replace('_',' ',$key)) }} ({{ in_array($key,$configured,true)?'configured':'not set' }})<input type="password" autocomplete="new-password" name="{{ $key }}" maxlength="1024"></label><label class="checkbox"><input type="checkbox" name="clear_{{ $key }}" value="1"> Clear saved value</label>@endforeach
<button class="button">Save integrations</button>
</form>
<p><a href="{{ route('reader.login') }}" target="_blank" rel="noopener">Open reader sign-in ↗</a> · <a href="{{ route('billing.index') }}">Billing &amp; AI</a></p>
@endsection
