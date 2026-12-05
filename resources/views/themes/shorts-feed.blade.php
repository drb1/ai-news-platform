@php
 $shortItems=app(\App\Editorial\PublicFeed::class)->rows(\App\Models\Article::visible()->shorts()->with(['category','user','outputs'])->latest('published_at')->orderByDesc('id'),'shorts',4,\App\Themes\Edition::english());
 $shortSection=collect($d['sections'])->first(fn($section)=>($section['layout']??null)==='shorts');
 $shortTitle=\App\Themes\Edition::english()?($shortSection['title_en']??'Short videos'):($shortSection['title']??'छोटा भिडियो');
@endphp
@if($shortItems->isNotEmpty())
<div class="hero-shorts"><section class="theme-section block-shorts" id="shorts-feed"><div class="section-heading"><h2>{{ $shortTitle }} <span class="heading-mark" aria-hidden="true"></span></h2><a class="small-link section-more" href="{{ \App\Themes\Edition::route('shorts') }}">{{ \App\Themes\Edition::say('सबै','View all') }} →</a></div><div class="section-grid shorts-feed-grid">
@foreach($shortItems as $item)
@include('themes.story',['short'=>true,'lead'=>false,'excerpt'=>false])
@endforeach
</div></section></div>
@endif
