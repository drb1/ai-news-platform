@if($d['template']==='wire')
<section class="theme-section wire-board"><div class="section-heading"><h1>{{ \App\Themes\Edition::say('मुख्य समाचार','Top stories') }}</h1></div>
@foreach($articles->take(8) as $item)
<article class="wire-row" @if(!\App\Themes\Design::showCard('date')) style="--wire-columns:minmax(0,1fr) 132px" @endif>@if(\App\Themes\Design::showCard('date'))<time data-card-meta="date" datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at,false,true) }}</time>@endif<div>@if(\App\Themes\Design::showCard('category'))<span data-card-meta="category" class="eyebrow">{{ \App\Themes\Edition::category($item->category) }}</span>@endif<h2><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h2>@if(\App\Themes\Design::showCard('author'))<span data-card-meta="author" class="story-meta">{{ $item->byline() }}</span>@endif</div>
<a class="wire-thumb" href="{{ \App\Themes\Edition::route('article',$item) }}">@include('themes.story-thumbnail',['item'=>$item])</a>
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
