@if($d['template']==='wire')
<section class="theme-section wire-board"><div class="section-heading"><h1>{{ \App\Themes\Edition::say('मुख्य समाचार','Top stories') }}</h1></div>
@foreach($articles->take(8) as $item)
<article class="wire-row"><time datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at,false,true) }}</time><div><span class="eyebrow">{{ \App\Themes\Edition::category($item->category) }}</span><h2><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h2><span class="story-meta">{{ $item->byline() }}</span></div>
@if($item->editionImage($en))
<a class="wire-thumb" href="{{ \App\Themes\Edition::route('article',$item) }}"><img alt="" loading="lazy" decoding="async" src="{{ route('article.image',['article'=>$item->slug,'edition'=>$en?'en':'ne']) }}"></a>
@endif
</article>
@endforeach
</section>
@else
<section class="theme-section journal-board"><div class="section-heading"><h1>{{ \App\Themes\Edition::say('प्रमुख समाचार','The journal') }}</h1></div>
<div class="journal-lead">@include('themes.story',['item'=>$articles->first(),'lead'=>true,'excerpt'=>true])</div>
<div class="journal-grid">
@foreach($articles->skip(1)->take(6) as $item)
@include('themes.story',['lead'=>false,'excerpt'=>true])
@endforeach
</div></section>
@endif
