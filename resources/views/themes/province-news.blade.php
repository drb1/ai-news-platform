@php
    $provinceFeed=app(\App\Themes\ProvinceNews::class)->feed($d,$en);
    $provinceUrl=request()->routeIs('design.preview')?route('design.preview'):\App\Themes\Edition::route('home');
@endphp
@if($provinceFeed['provinces'])
<section class="theme-section province-news-section" id="province-news" aria-labelledby="province-news-heading">
    <div class="section-heading"><h2 id="province-news-heading">{{ $provinceHeading ?: ($en?'Province News':'प्रदेश समाचार') }} <span class="heading-mark" aria-hidden="true"></span></h2><span class="section-dot" aria-hidden="true"></span></div>
    <p class="province-news-subtitle">{{ $en?'Latest stories from Nepal’s seven provinces':'सातै प्रदेशका प्रमुख समाचार' }}</p>
    <nav class="province-news-tabs" aria-label="{{ $en?'Filter by province':'प्रदेश छान्नुहोस्' }}">
        <a href="{{ $provinceUrl.'#province-news' }}" @if(!$provinceFeed['selected']) aria-current="true" @endif>{{ $en?'All provinces':'सबै प्रदेश' }}</a>
        @foreach(\App\Themes\NepalHd::PROVINCES as $slug=>$label)
            @if(isset($provinceFeed['provinces'][$slug]))
                <a href="{{ $provinceUrl.'?province='.$slug.'#province-news' }}" @if($provinceFeed['selected']===$slug) aria-current="true" @endif>{{ $en?$label:\App\Themes\ProvinceNews::NE[$slug] }}</a>
            @else
                <span aria-disabled="true">{{ $en?$label:\App\Themes\ProvinceNews::NE[$slug] }}</span>
            @endif
        @endforeach
    </nav>
    <div class="province-news-grid">
        @forelse($provinceFeed['stories'] as $item)
            @include('themes.story',['item'=>$item,'lead'=>false,'excerpt'=>false,'programme'=>false,'short'=>false,'listing'=>false])
        @empty
            <p class="province-news-empty">{{ $en?'No published news in this province and edition yet.':'यस प्रदेश र संस्करणमा हाल प्रकाशित समाचार छैनन्।' }}</p>
        @endforelse
    </div>
    @if($provinceFeed['selected'])
        <div class="province-news-more"><a href="{{ \App\Themes\Edition::route('category',$provinceFeed['provinces'][$provinceFeed['selected']]->slug) }}">{{ $en?'More province news':'थप प्रदेश समाचार' }} →</a></div>
    @endif
</section>
@endif
