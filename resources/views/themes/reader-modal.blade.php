<dialog id="reader-login-modal" class="reader-login-modal" aria-labelledby="reader-modal-title">
<div class="reader-modal-heading"><h2 id="reader-modal-title">{{ \App\Themes\Edition::say('लगइन','Sign in') }}</h2><button type="button" data-reader-close aria-label="Close">×</button></div>
@foreach(['google','facebook'] as $provider)
<form method="post" action="{{ route('reader.auth',$provider) }}">@csrf
<input type="hidden" name="return" value="{{ request()->getPathInfo() }}">
<button type="submit" class="reader-provider" @disabled(!app(\App\Http\Controllers\ReaderAuthController::class)->configured($provider))><span class="provider-symbol">{{ $provider==='google'?'G':'f' }}</span> {{ \App\Themes\Edition::say('लगइन गर्नुहोस्:','Continue with') }} {{ ucfirst($provider) }}</button>
</form>
@endforeach
</dialog>