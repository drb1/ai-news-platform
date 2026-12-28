@php
    $bannerStories=$articles->take(3);
    $mosaic=($d['headline_layout']??'')==='featured_mosaic';
    $bannerSizes='(max-width: 767px) 94vw, (max-width: 1240px) 96vw, 1208px';
@endphp
@if($bannerStories->isNotEmpty())
<section class="headline-stack headline-image-stack featured-banner {{ $mosaic?'featured-banner--mosaic':'featured-banner--stack' }}" data-featured-banner="{{ $d['headline_layout'] }}" aria-label="{{ ($bannerTitle??'')?:\App\Themes\Edition::say('प्रमुख समाचार','Top stories') }}">
    @if(!empty($bannerTitle))<div class="section-heading"><h2>{{ $bannerTitle }}</h2></div>@endif
    <div class="featured-banner-grid" data-story-count="{{ $bannerStories->count() }}">
        @foreach($bannerStories as $item)
            @php
                $storyUrl=\App\Themes\Edition::route('article',$item);
                $storyTitle=\App\Themes\Edition::title($item);
                $sizes=$mosaic&&$bannerStories->count()>1?($loop->first?'(max-width: 767px) 94vw, (max-width: 1240px) 58vw, 725px':'(max-width: 767px) 94vw, (max-width: 1240px) 38vw, 480px'):$bannerSizes;
            @endphp
            <article class="featured-banner-story">
                <a class="headline-lead-picture" href="{{ $storyUrl }}" aria-label="{{ $storyTitle }}">@include('themes.story-thumbnail',['item'=>$item,'priorityImage'=>$loop->first,'thumbnailSizes'=>$sizes])</a>
                @if($loop->first)
                    <h1 class="first-headline"><a href="{{ $storyUrl }}">{{ $storyTitle }}</a></h1>
                @else
                    <h2 class="support-headline"><a href="{{ $storyUrl }}">{{ $storyTitle }}</a></h2>
                @endif
                @if($item->sponsor_name)<span class="sponsored-story-label">{{ \App\Themes\Edition::say('प्रायोजित सामग्री','Sponsored content') }}</span>@endif
                @if(\App\Themes\Design::showCard('category')||\App\Themes\Design::showCard('date')||\App\Themes\Design::showCard('author'))
                    <div class="headline-byline story-meta">
                        @if(\App\Themes\Design::showCard('category'))<span data-card-meta="category">{{ \App\Themes\Edition::category($item->category) }}</span>@endif
                        @if(\App\Themes\Design::showCard('date'))<time data-card-meta="date" datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at) }}</time>@endif
                        @if(\App\Themes\Design::showCard('author'))<span data-card-meta="author" class="story-author">{{ $item->byline() }}</span>@endif
                    </div>
                @endif
            </article>
        @endforeach
    </div>
</section>
@endif
