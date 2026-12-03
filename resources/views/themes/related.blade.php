@if($related->isNotEmpty())
@php($d=app(\App\Themes\Design::class)->current())
<section class="theme-section related-news"><div class="section-heading"><h2>{{ \App\Themes\Edition::say('सिफारिस गरिएका समाचार','Recommended news') }}</h2></div><div class="section-grid">
@foreach($related as $item)
@include('themes.story',['lead'=>false,'excerpt'=>false])
@endforeach
</div></section>
@endif