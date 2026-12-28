@if(\App\Themes\HomepageBuilder::enabled($d))
    @include('themes.home-blocks')
@elseif($d['template']==='nepal-hd')
    @include('themes.nepal-hd.home')
@else
@php
        $hero=$homepageFeeds['hero']??($isLead?app(\App\Themes\Design::class)->heroVideo($d):['id'=>null,'article'=>null]);
    @endphp
    @if($articles->count() || ($isLead && $hero['id']))
        @if($isLead)
            @php
                $latestStories=$homepageFeeds['latest']??app(\App\Editorial\HomepageFeeds::class)->latest($en);
                $tickerStories=$latestStories->take(5);
                $videoId=$hero['id'];
            @endphp
            @if($tickerStories->isNotEmpty())
            <div class="breaking-bar">
                <strong class="breaking-label">{{ \App\Themes\Edition::say('ताजा अपडेट','Breaking news') }}</strong>
                <div class="ticker-track" aria-live="off">
                    @foreach($tickerStories as $tickerStory)
                        <a class="ticker-story" href="{{ \App\Themes\Edition::route('article',$tickerStory) }}" @if(!$loop->first) hidden @endif>{{ \App\Themes\Edition::title($tickerStory) }}</a>
                    @endforeach
                </div>
                <button class="ticker-pause" type="button" aria-label="{{ \App\Themes\Edition::say('समाचार रोक्नुहोस्','Pause news ticker') }}" data-pause-label="{{ \App\Themes\Edition::say('समाचार रोक्नुहोस्','Pause news ticker') }}" data-resume-label="{{ \App\Themes\Edition::say('समाचार चलाउनुहोस्','Resume news ticker') }}" aria-pressed="false" hidden>Ⅱ</button>
            </div>
            @endif
            @include('advertisement',['placement'=>'home_after_breaking_1'])
            @include('advertisement',['placement'=>'home_after_breaking_2'])
            @if(($d['headline_layout']??'briefing')==='briefing')
                @include('themes.daily-briefing',['hero'=>$hero])
            @elseif(\App\Themes\Design::featuredBanner($d))
                @include('themes.featured-banner')
                <div class="hero-divider"></div>
                @include('advertisement',['placement'=>'home_before_video'])
                @include('themes.hero-video',['videoId'=>$videoId])
                @include('advertisement',['placement'=>'home_after_video'])
            @else
            <section class="headline-stack{{ ($d['headline_layout']??'briefing')==='image_stack'?' headline-image-stack':'' }}" aria-label="{{ \App\Themes\Edition::say('प्रमुख समाचार','Top stories') }}">
                @foreach($articles->take(3) as $item)
                    @if($loop->first)
                        @if(($d['headline_layout']??'briefing')==='image_stack')
                            <a class="headline-lead-picture" href="{{ \App\Themes\Edition::route('article',$item) }}" aria-label="{{ \App\Themes\Edition::title($item) }}">@include('themes.story-thumbnail',['item'=>$item,'priorityImage'=>true])</a>
                        @endif
                        <h1 class="first-headline"><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h1>
                    @else
                        <h2 class="support-headline"><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h2>
                    @endif
                    @if(\App\Themes\Design::showCard('date')||\App\Themes\Design::showCard('author'))<div class="headline-byline story-meta">@if(\App\Themes\Design::showCard('date'))<time data-card-meta="date" datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at) }}</time>@endif
@if(\App\Themes\Design::showCard('author'))<span data-card-meta="author" class="story-author">{{ $item->byline() }}</span>@endif</div>@endif
                @endforeach
                <div class="hero-divider"></div>
                @include('advertisement',['placement'=>'home_before_video'])
                @include('themes.hero-video',['videoId'=>$videoId])
                @include('advertisement',['placement'=>'home_after_video'])
            </section>
            @endif
            @include('themes.shorts-feed')
            @include('advertisement',['placement'=>'home_top'])
            <div class="lead-stream">
                @if($articles->isNotEmpty())
                <section id="latest-news" class="theme-section latest-strip">
                    <div class="section-heading"><h2>{{ \App\Themes\Edition::say('ताजा समाचार','Latest news') }} <span class="heading-mark" aria-hidden="true"></span></h2><span class="section-dot" aria-hidden="true"></span></div>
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
        @elseif(\App\Themes\Design::featuredBanner($d))
            @include('advertisement',['placement'=>'home_top'])
            @include('themes.featured-banner')
            @include('themes.shorts-feed')
            @if($articles->count()>3)
                <section class="theme-section"><div class="section-heading"><h2>{{ \App\Themes\Edition::say('ताजा समाचार','Latest news') }}</h2></div><div class="more-grid">@foreach($articles->skip(3) as $item) @include('themes.story',['lead'=>false,'excerpt'=>false]) @endforeach</div></section>
            @endif
        @elseif(in_array($d['template'],['wire','journal'],true))
            @include('advertisement',['placement'=>'home_top'])
            @include('themes.alternative-home')
            @include('themes.shorts-feed')
        @else
            @include('advertisement',['placement'=>'home_top'])
            @include('themes.shorts-feed')
            <section class="theme-section"><div class="section-heading"><h1>{{ \App\Themes\Edition::say('प्रमुख समाचार','Top stories') }}</h1></div><div class="lead-grid">@foreach($articles->take(3) as $item) @include('themes.story',['lead'=>$loop->first,'excerpt'=>$loop->first]) @endforeach</div></section>
            @if($articles->count()>3)
                <section class="theme-section"><div class="section-heading"><h2>{{ \App\Themes\Edition::say('ताजा समाचार','Latest news') }}</h2></div><div class="more-grid">@foreach($articles->skip(3) as $item) @include('themes.story',['lead'=>false,'excerpt'=>false]) @endforeach</div></section>
            @endif
        @endif
        @include('advertisement',['placement'=>'home_between'])
        @if($isLead && ($d['province_news_enabled']??false))
            @include('themes.province-news',['provinceHeading'=>null])
        @endif
        @foreach($d['sections'] as $index=>$section)
            @if($section['layout']!=='shorts')
                @include('themes.home-section',['section'=>$section,'position'=>$index+1])
            @endif
        @endforeach
        @if($isLead)
            </div>
        @endif
    @else
        @include('themes.shorts-feed')
        <div class="empty reader-empty"><span class="eyebrow">{{ $d['name'] }}</span><h2>{{ \App\Themes\Edition::say('समाचार चाँडै प्रकाशित हुनेछन्','English news coming soon') }}</h2><p>{{ \App\Themes\Edition::say('हाल प्रकाशित समाचार छैनन्।','English stories will appear here when published or approved. Explore the Nepali edition for more news.') }}</p></div>
    @endif
    @include('themes.most-read')
    @include('advertisement',['placement'=>'home_bottom'])

@endif
@unless(\App\Themes\HomepageBuilder::enabled($d))
    @include('advertisement',['placement'=>'home_vertical'])
@endunless
