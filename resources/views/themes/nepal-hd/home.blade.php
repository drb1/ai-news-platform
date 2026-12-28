@php
    $nnh=app(\App\Themes\NepalHd::class)->feeds($d,$en);
    $home=\App\Themes\Edition::route('home');
@endphp
<div class="nnh-home">
@if($nnh['provinces'])
<section class="nnh-section"><div class="nnh-heading"><h1>{{ $en?'Province News':'प्रदेश समाचार' }}</h1></div>
<div class="nnh-province-layout"><nav class="nnh-provinces" aria-label="{{ $en?'Provinces':'प्रदेशहरू' }}">
<a href="{{ $home }}" @if(!$nnh['selected']) aria-current="true" @endif>{{ $en?'All':'सबै' }} →</a>
@foreach($nnh['provinces'] as $slug=>$cat)<a href="{{ $home.'?province='.$slug }}" @if($nnh['selected']===$slug) aria-current="true" @endif>{{ \App\Themes\Edition::category($cat) }}</a>@endforeach
</nav><div class="nnh-province-content">
<div class="nnh-towns">@foreach($nnh['provinces'] as $slug=>$cat)<a class="nnh-town" href="{{ $home.'?province='.$slug }}">@if($nnh['tiles'][$slug])@include('themes.story-thumbnail',['item'=>$nnh['tiles'][$slug]])@else<span class="nnh-town-placeholder">{{ \App\Themes\Edition::category($cat) }}</span>@endif<span>{{ \App\Themes\Edition::category($cat) }}</span></a>@endforeach</div>
<div class="nnh-grid">@forelse($nnh['regionStories'] as $item)@include('themes.story',['lead'=>false,'excerpt'=>false])@empty<p>{{ $en?'No published province stories in this edition.':'यस संस्करणमा प्रदेश समाचार प्रकाशित भएका छैनन्।' }}</p>@endforelse</div>
</div></div></section>
@endif
@include('advertisement',['placement'=>'home_top'])
@if(\App\Themes\Design::featuredBanner($d))
@include('themes.featured-banner')
@elseif($nnh['lead'])
<section class="nnh-section"><div class="nnh-heading"><h2>{{ $en?'Top Stories':'मुख्य समाचार' }}</h2></div><div class="nnh-featured">
<div class="nnh-lead">@include('themes.story',['item'=>$nnh['lead'],'lead'=>true,'excerpt'=>true])</div>
<div class="nnh-stack">@foreach($nnh['stack'] as $item)@include('themes.story',['lead'=>false,'excerpt'=>false])@endforeach</div>
<aside class="nnh-headlines"><h2>{{ $en?'Latest Headlines':'आजका मुख्य शीर्षक' }}</h2><ol>@foreach($nnh['latest']->take(7) as $item)<li><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></li>@endforeach</ol></aside>
</div></section>
@endif
@include('advertisement',['placement'=>'home_between'])
<div class="nnh-topic-sections">@foreach($nnh['topics'] as $topic)<section class="nnh-section"><div class="nnh-heading"><h2>{{ \App\Themes\Edition::category($topic['category']) }}</h2><a href="{{ \App\Themes\Edition::route('category',$topic['category']->slug) }}">{{ $en?'More':'थप' }} →</a></div><div class="nnh-grid">@foreach($topic['stories'] as $item)@include('themes.story',['lead'=>false,'excerpt'=>false])@endforeach</div></section>@endforeach</div>
<section id="latest-news" class="nnh-section"><div class="nnh-heading"><h2>{{ $en?'Latest News':'ताजा समाचार' }}</h2></div><div class="nnh-grid">@forelse($nnh['latest'] as $item)@include('themes.story',['lead'=>false,'excerpt'=>false])@empty<p>{{ $en?'News will appear here when published.':'समाचार प्रकाशित भएपछि यहाँ देखिनेछन्।' }}</p>@endforelse</div></section>
@include('advertisement',['placement'=>'home_bottom'])
</div>
