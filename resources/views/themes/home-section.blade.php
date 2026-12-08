@php
    $sectionCategories=request()->attributes->get('public.section.categories.'.app(\App\Tenancy\CurrentSite::class)->id());
    if($sectionCategories===null){$sectionCategories=\App\Models\Category::whereIn('id',collect($d['sections'])->pluck('category_id'))->get()->keyBy('id');request()->attributes->set('public.section.categories.'.app(\App\Tenancy\CurrentSite::class)->id(),$sectionCategories);}
    $cat=$sectionCategories->get((int)$section['category_id']);
    $layout=$section['layout'];
    if($cat && in_array($cat->slug,['culture','demo-culture'],true) && $layout==='grid')$layout='rows';
    $limit=match($layout){'rows'=>4,'shorts'=>4,'feature'=>4,'spotlight'=>6,'wide'=>5,'grid4'=>4,'video_showcase'=>5,default=>6};
@endphp
@if($cat)
    @php
        $query=$cat->articles()->visible()->newsOnly()->forEdition(\App\Themes\Edition::english())->when(in_array($layout,['video','shorts'],true),fn($q)=>$q->where(fn($v)=>$v->whereNotNull('youtube_id')->when(\App\Editorial\DemoNews::allowed(),fn($v)=>$v->orWhere(fn($demo)=>$demo->where('is_demo',true)->where('demo_media_type',$layout)))))->with(['category','user'])->latest('published_at')->orderByDesc('id');
        if($layout==='video_showcase'){
            $query->whereNotNull('youtube_id')->where('is_demo',false)->with('outputs');
            $valid=static fn($a)=>is_string($a->youtube_id)&&preg_match('/^[A-Za-z0-9_-]{11}$/D',$a->youtube_id);
            $pinned=!empty($section['video_featured_id'])?(clone $query)->whereKey((int)$section['video_featured_id'])->first():null;
            $stories=collect();
            if($pinned&&$valid($pinned))$stories->push($pinned);
            foreach((clone $query)->lazy(50) as $candidate){
                if($valid($candidate)&&!$stories->contains('youtube_id',$candidate->youtube_id))$stories->push($candidate);
                if($stories->count()>=5)break;
            }
        }else{
            $stories=app(\App\Editorial\PublicFeed::class)->rows($query,'section:'.$cat->id.':'.$layout,$limit,\App\Themes\Edition::english());
        }
    @endphp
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
                            <div class="row-date story-meta"><time datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at) }}</time><span>{{ $item->byline() }}</span></div>
                            <div class="row-copy"><h2><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h2><a class="row-more" href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::say('विस्तृतमा','Read more') }} <span>→</span></a></div>
                            <a class="row-picture story-image" href="{{ \App\Themes\Edition::route('article',$item) }}" aria-label="{{ \App\Themes\Edition::title($item) }}">
                                @if($item->image_path)
                                    <img src="{{ route('article.image',$item->slug) }}" alt="" loading="lazy" decoding="async">
                                @else
                                    <span class="image-placeholder">{{ $d['name'] }}</span>
                                @endif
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
        @if($isLead)
            @include('advertisement',['placement'=>'home_after_'.$position])
            @include('advertisement',['placement'=>'home_after_'.$position.'_extra'])
        @endif
    @endif
@endif
