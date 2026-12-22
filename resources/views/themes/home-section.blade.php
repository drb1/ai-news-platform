@php
    if(isset($homepageFeeds)){
        $prepared=$homepageFeeds['sections'][$position]??null;
        $cat=$prepared['category']??null;
    }else{
        $key='public.section.categories.'.app(\App\Tenancy\CurrentSite::class)->id();
        $sectionCategories=request()->attributes->get($key);
        if($sectionCategories===null){$sectionCategories=\App\Models\Category::whereIn('id',collect(\App\Themes\HomepageBuilder::enabled($d)?\App\Themes\HomepageBuilder::blocks($d):$d['sections'])->pluck('category_id')->filter())->get()->keyBy('id');request()->attributes->set($key,$sectionCategories);}
        $cat=$sectionCategories->get((int)$section['category_id']);
        $prepared=$cat?app(\App\Editorial\HomepageFeeds::class)->section($cat,$section,\App\Themes\Edition::english()):null;
    }
    if($prepared){$layout=$prepared['layout'];$stories=$prepared['stories'];}
@endphp
@if($cat)
    @if($stories->isNotEmpty())
        <section class="theme-section block-{{ $layout }}">
            <div class="section-heading">
                <h2>{{ \App\Themes\Edition::sectionTitle($section,$cat) }} <span class="heading-mark" aria-hidden="true"></span></h2>
                <a class="small-link section-more" href="{{ \App\Themes\Edition::route('category',$cat->slug) }}" aria-label="All {{ $cat->name_en }} stories">{{ \App\Themes\Edition::say('सबै','View all') }} <span aria-hidden="true">→</span></a>
            </div>
            @if($layout==='video_showcase')
                @include('themes.video-showcase',['videos'=>$stories,'autoplay'=>$section['video_autoplay']??true])
            @elseif($layout==='feature')
                <div class="feature-columns">
                    <div class="feature-main">
                        @include('themes.story',['item'=>$stories->first(),'lead'=>true,'excerpt'=>false])
                    </div>
                    <div class="feature-side">
                        @foreach($stories->skip(1) as $item)
                            @include('themes.story',['lead'=>false,'excerpt'=>false])
                        @endforeach
                    </div>
                </div>
            @elseif($layout==='spotlight')
                <div class="spotlight-columns">
                    <div class="spotlight-center">
                        @foreach($stories->take(2) as $item)
                            @include('themes.story',['lead'=>true,'excerpt'=>false])
                        @endforeach
                    </div>
                    <div class="spotlight-left">
                        @foreach($stories->slice(2,2) as $item)
                            @include('themes.story',['lead'=>false,'excerpt'=>false])
                            @if($loop->first)
                                @include('advertisement',['placement'=>'spotlight_left'])
                            @endif
                        @endforeach
                    </div>
                    <div class="spotlight-right">
                        @foreach($stories->slice(4,2) as $item)
                            @include('themes.story',['lead'=>false,'excerpt'=>false])
                            @if($loop->first)
                                @include('advertisement',['placement'=>'spotlight_right'])
                            @endif
                        @endforeach
                    </div>
                </div>
            @elseif($layout==='rows')
                <div class="editorial-rows">
                    @foreach($stories as $item)
                        <article class="editorial-row story {{ $loop->even?'row-reverse':'' }}" data-reveal>
                            @if(\App\Themes\Design::showCard('date')||\App\Themes\Design::showCard('author'))<div class="row-date story-meta">@if(\App\Themes\Design::showCard('date'))<time data-card-meta="date" datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at) }}</time>@endif
@if(\App\Themes\Design::showCard('author'))<span data-card-meta="author">{{ $item->byline() }}</span>@endif</div>@endif
                            <div class="row-copy"><h2><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h2><a class="row-more" href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::say('विस्तृतमा','Read more') }} <span>→</span></a></div>
                            <a class="row-picture story-image" href="{{ \App\Themes\Edition::route('article',$item) }}" aria-label="{{ \App\Themes\Edition::title($item) }}">
                                @include('themes.story-thumbnail',['item'=>$item])
                            </a>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="section-grid">
                    @foreach($stories as $item)
                        @include('themes.story',['lead'=>$layout==='wide'&&$loop->first,'excerpt'=>false,'programme'=>$layout==='video','short'=>$layout==='shorts'])
                    @endforeach
                </div>
            @endif
        </section>
        @unless(\App\Themes\HomepageBuilder::enabled($d))
            @include('advertisement',['placement'=>'home_after_'.$position])
            @include('advertisement',['placement'=>'home_after_'.$position.'_extra'])
        @endunless
    @endif
@endif
