@php
 $popular=$homepageFeeds['popular']??app(\App\Editorial\HomepageFeeds::class)->popular(\App\Themes\Edition::english());
@endphp
@if($popular->isNotEmpty())
<section class="theme-section"><div class="section-heading"><h2>{{ (\App\Themes\Edition::english()?($builderPopular['title_en']??''):($builderPopular['title']??'')) ?: \App\Themes\Edition::say('धेरै पढिएका','Most read') }}</h2></div><div class="section-grid">
@foreach($popular as $item)
@include('themes.story',['lead'=>false,'excerpt'=>false])
@endforeach
</div></section>
@endif