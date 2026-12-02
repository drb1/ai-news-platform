@php
    $cat=\App\Models\Category::find($section['category_id']);
    $layout=$section['layout'];
    $limit=match($layout){'shorts'=>4,'feature'=>4,'spotlight'=>6,'wide'=>5,'grid4'=>4,default=>6};
@endphp
@if($cat)
    @php
        $stories=$cat->articles()->visible()->forEdition(\App\Themes\Edition::english())->when(in_array($layout,['video','shorts'],true),fn($q)=>$q->where(fn($v)=>$v->whereNotNull('youtube_id')->when(\App\Editorial\DemoNews::allowed(),fn($v)=>$v->orWhere(fn($demo)=>$demo->where('is_demo',true)->where('demo_media_type',$layout)))))->with(['category','user'])->latest('published_at')->limit($limit)->get();
    @endphp
    @if($stories->isNotEmpty())
        <section class="theme-section block-{{ $layout }}">
            <div class="section-heading">
                <h2>{{ \App\Themes\Edition::sectionTitle($section,$cat) }} <span class="heading-mark" aria-hidden="true"></span></h2>
                <a class="small-link section-more" href="{{ \App\Themes\Edition::route('category',$cat->slug) }}" aria-label="All {{ $cat->name_en }} stories">{{ \App\Themes\Edition::say('सबै','View all') }} <span aria-hidden="true">→</span></a>
            </div>
            @if($layout==='feature')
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
                        @endforeach
                    </div>
                    <div class="spotlight-right">
                        @foreach($stories->slice(4,2) as $item)
                            @include('themes.story',['lead'=>false,'excerpt'=>false])
                        @endforeach
                    </div>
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
