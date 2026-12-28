@php
    $blocks=\App\Themes\HomepageBuilder::blocks($d);
    $blockTypes=array_column($blocks,'type');
    $latestStories=$homepageFeeds['latest']??(array_intersect(['breaking','latest'],$blockTypes)?app(\App\Editorial\HomepageFeeds::class)->latest($en):collect());
    $tickerStories=$latestStories->take(5);
@endphp
<div class="builder-home" data-homepage-layout="blocks">
@foreach($blocks as $block)
    @php
        $blockTitle=($en?($block['title_en']??''):($block['title']??''));
        $blockType=$block['type']??'';
    @endphp
    @switch($blockType)
        @case('breaking')
            @if($tickerStories->isNotEmpty())
            <div class="breaking-bar">
                <strong class="breaking-label">{{ $blockTitle ?: \App\Themes\Edition::say('ताजा अपडेट','Breaking news') }}</strong>
                <div class="ticker-track" aria-live="off">
                    @foreach($tickerStories as $tickerStory)
                        <a class="ticker-story" href="{{ \App\Themes\Edition::route('article',$tickerStory) }}" @if(!$loop->first) hidden @endif>{{ \App\Themes\Edition::title($tickerStory) }}</a>
                    @endforeach
                </div>
                <button class="ticker-pause" type="button" aria-label="{{ \App\Themes\Edition::say('समाचार रोक्नुहोस्','Pause news ticker') }}" data-pause-label="{{ \App\Themes\Edition::say('समाचार रोक्नुहोस्','Pause news ticker') }}" data-resume-label="{{ \App\Themes\Edition::say('समाचार चलाउनुहोस्','Resume news ticker') }}" aria-pressed="false" hidden>Ⅱ</button>
            </div>
            @endif

            @break
        @case('headlines')
            @if(\App\Themes\Design::featuredBanner($d))
                @include('themes.featured-banner',['bannerTitle'=>$blockTitle])
            @elseif($articles->isNotEmpty())
                <section class="headline-stack{{ ($d['headline_layout']??'briefing')!=='stack'?' headline-image-stack':'' }}" aria-label="{{ $blockTitle ?: \App\Themes\Edition::say('प्रमुख समाचार','Top stories') }}">
                    @if($blockTitle)<div class="section-heading"><h2>{{ $blockTitle }}</h2></div>@endif
                    @foreach($articles->take(3) as $item)
                        @if($loop->first)
                            @if(($d['headline_layout']??'briefing')!=='stack')
                                <a class="headline-lead-picture" href="{{ \App\Themes\Edition::route('article',$item) }}" aria-label="{{ \App\Themes\Edition::title($item) }}">@include('themes.story-thumbnail',['item'=>$item,'priorityImage'=>true])</a>
                            @endif
                            <h1 class="first-headline"><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h1>
                        @else
                            <h2 class="support-headline"><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h2>
                        @endif
                        @if(\App\Themes\Design::showCard('date')||\App\Themes\Design::showCard('author'))<div class="headline-byline story-meta">@if(\App\Themes\Design::showCard('date'))<time data-card-meta="date" datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at) }}</time>@endif
@if(\App\Themes\Design::showCard('author'))<span data-card-meta="author">{{ $item->byline() }}</span>@endif</div>@endif
                    @endforeach
                </section>
            @endif
            @break
        @case('hero')
            @php
                $builderHero=$homepageFeeds['hero']??app(\App\Themes\Design::class)->heroVideo($d);
            @endphp
            @if($builderHero['id'])
                <section class="theme-section">
                    @if($blockTitle)<div class="section-heading"><h2>{{ $blockTitle }}</h2></div>@endif
                    @include('themes.hero-video',['videoId'=>$builderHero['id']])
                </section>
            @endif
            @break
        @case('shorts')
            @include('themes.shorts-feed',['builderShorts'=>$block])
            @break
        @case('latest')
            @if($latestStories->isNotEmpty())
                <section id="latest-news" class="theme-section latest-strip">
                    <div class="section-heading"><h2>{{ $blockTitle ?: \App\Themes\Edition::say('ताजा समाचार','Latest news') }} <span class="heading-mark" aria-hidden="true"></span></h2><span class="section-dot" aria-hidden="true"></span></div>
                    <div class="latest-carousel">
                        <button type="button" class="latest-arrow prev" data-scroll="-1" aria-label="Previous news">‹</button>
                        <div class="latest-scroll">
                            @foreach($latestStories as $item)
                                <a href="{{ \App\Themes\Edition::route('article',$item) }}" class="latest-tile">
                                    @include('themes.story-thumbnail',['item'=>$item,'latestImage'=>true])
                                    <span class="latest-copy"><strong>{{ \App\Themes\Edition::title($item) }}</strong>@if(\App\Themes\Design::showCard('date'))<time data-card-meta="date" datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at,false,true) }}</time>@endif
@if(\App\Themes\Design::showCard('author'))<small data-card-meta="author">{{ $item->byline() }}</small>@endif</span>
                                </a>
                            @endforeach
                        </div>
                        <button type="button" class="latest-arrow next" data-scroll="1" aria-label="Next news">›</button>
                    </div>
                </section>

            @endif
            @break
        @case('popular')
            @include('themes.most-read',['builderPopular'=>$block])
            @break
        @case('province')
            @include('themes.province-news',['provinceHeading'=>$blockTitle])
            @break
        @case('category')
            @include('themes.home-section',['section'=>$block,'position'=>$loop->iteration])
            @break
        @case('ad')
            @include('advertisement',['placement'=>$block['placement']])
            @break
    @endswitch
@endforeach
</div>
