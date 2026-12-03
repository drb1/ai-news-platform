<dialog id="reader-login-modal" class="reader-login-modal" aria-labelledby="reader-modal-title">
<div class="reader-modal-heading"><h2 id="reader-modal-title">{{ \App\Themes\Edition::say('लगइन','Sign in') }}</h2><button type="button" data-reader-close aria-label="Close">×</button></div>
@php($providers=array_values(array_filter(['google','facebook'],fn($p)=>app(\App\Http\Controllers\ReaderAuthController::class)->configured($p))))
@forelse($providers as $provider)
<form method="post" action="{{ route('reader.auth',$provider,false) }}">@csrf
<input type="hidden" name="return" value="{{ request()->getPathInfo() }}">
<button type="submit" class="reader-provider" @disabled(!app(\App\Http\Controllers\ReaderAuthController::class)->configured($provider))><span class="provider-symbol">{{ $provider==='google'?'G':'f' }}</span> {{ \App\Themes\Edition::say('लगइन गर्नुहोस्:','Continue with') }} {{ ucfirst($provider) }}</button>
</form>
@empty<p>{{ \App\Themes\Edition::say('लगइन अहिले उपलब्ध छैन।','Reader sign-in is currently unavailable.') }}</p>@endforelse
<p><a href="{{ \App\Themes\Edition::route('privacy') }}">{{ \App\Themes\Edition::say('गोपनीयता','Privacy policy') }}</a> · <a href="{{ \App\Themes\Edition::route('terms') }}">{{ \App\Themes\Edition::say('प्रयोगका सर्तहरू','Terms of use') }}</a></p></dialog>