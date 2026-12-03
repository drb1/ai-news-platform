@if($related->isNotEmpty())
@php($d=app(\App\Themes\Design::class)->current())
<section class="theme-section related-news"><div class="section-heading"><h2>{{ \App\Themes\Edition::say('सिफारिस गरिएका समाचार','Recommended news') }}</h2></div><form class="interest-settings" method="post" action="{{ route('reader.interests') }}">@csrf @php($personal=app(\App\Editorial\ReaderRecommendations::class)->enabled())<input type="hidden" name="enabled" value="{{ $personal?'0':'1' }}"><button class="button secondary">{{ $personal?'Turn off personalisation':'Personalise recommendations' }}</button><small>{{ $personal?'Reading interests are used in this session.':'Optional session-based reading interests; no external AI tracking.' }}</small></form><div class="section-grid">
@foreach($related as $item)
@include('themes.story',['lead'=>false,'excerpt'=>false])
@endforeach
</div></section>
@endif