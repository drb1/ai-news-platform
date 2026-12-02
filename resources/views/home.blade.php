@extends('layout')
@php
    $d=app(\App\Themes\Design::class)->current();
    $isLead=$d['template']==='lead';
    request()->attributes->set('demo.has_articles',\App\Editorial\DemoNews::allowed() && \App\Models\Article::visible()->where('is_demo',true)->exists());
@endphp
@section('title',($search??'')!==''?'Search | '.$d['name']:($category?$category->name_ne.' | '.$d['name']:$d['name']))
@section('content')
@if($category || ($search??'')!=='' || $articles->currentPage()>1)
    <div class="section-heading"><h1>{{ ($search??'')!==''?'Search: '.$search:($category?->name_ne??'थप समाचार') }}</h1></div>
    <div class="more-grid">
        @forelse($articles as $item)
            @include('themes.story',['lead'=>false,'excerpt'=>false])
        @empty
            <p>No published stories found.</p>
        @endforelse
    </div>
@else
    @if($articles->count())
        @if($isLead)
            @php($hero=$articles->first())
            <div class="breaking-bar">
                <strong>ताजा अपडेट</strong>
                <a href="{{ route('article',$hero->slug) }}">{{ $hero->title }}</a>
                <span class="breaking-live" aria-hidden="true"></span>
            </div>
            <section class="headline-stack" aria-label="प्रमुख समाचार">
                @foreach($articles->take(3) as $item)
                    @if($loop->first)
                        <h1 class="first-headline"><a href="{{ route('article',$item->slug) }}">{{ $item->title }}</a></h1>
                    @else
                        <h2 class="support-headline"><a href="{{ route('article',$item->slug) }}">{{ $item->title }}</a></h2>
                    @endif
                @endforeach
                <div class="hero-divider"></div>
                <a class="hero-visual" href="{{ route('article',$hero->slug) }}" aria-label="{{ $hero->title }}">
                    @if($hero->image_path)
                        <img src="{{ route('article.image',$hero->slug) }}" alt="" fetchpriority="high">
                    @else
                        <div class="image-placeholder">{{ $d['name'] }}</div>
                    @endif
                    @if($hero->youtube_id)
                        <span class="play-indicator" aria-label="Watch video">▶</span>
                    @endif
                    <span class="hero-open" aria-hidden="true">↗</span>
                </a>
            </section>
            @include('advertisement',['placement'=>'home_top'])
            <div class="lead-stream">
                <section id="latest-news" class="theme-section latest-strip">
                    <div class="section-heading"><h2>ताजा समाचार <span class="heading-mark" aria-hidden="true"></span></h2><span class="section-dot" aria-hidden="true"></span></div>
                    <div class="latest-carousel">
                        <button type="button" class="latest-arrow prev" data-scroll="-1" aria-label="Previous news">‹</button>
                        <div class="latest-scroll">
                            @foreach(\App\Models\Article::visible()->with('category')->latest('published_at')->limit(12)->get() as $item)
                                <a href="{{ route('article',$item->slug) }}" class="latest-tile">
                                    @if($item->image_path)
                                        <img src="{{ route('article.image',$item->slug) }}" alt="" loading="lazy">
                                    @endif
                                    <span class="latest-copy"><strong>{{ $item->title }}</strong><time>{{ $item->published_at->format('d M · H:i') }}</time></span>
                                </a>
                            @endforeach
                        </div>
                        <button type="button" class="latest-arrow next" data-scroll="1" aria-label="Next news">›</button>
                    </div>
                </section>
        @else
            <section class="theme-section"><div class="section-heading"><h1>प्रमुख समाचार</h1></div><div class="lead-grid">@foreach($articles->take(3) as $item) @include('themes.story',['lead'=>$loop->first,'excerpt'=>$loop->first]) @endforeach</div></section>
            @if($articles->count()>3)
                <section class="theme-section"><div class="section-heading"><h2>ताजा समाचार</h2></div><div class="more-grid">@foreach($articles->skip(3) as $item) @include('themes.story',['lead'=>false,'excerpt'=>false]) @endforeach</div></section>
            @endif
        @endif
        @include('advertisement',['placement'=>'home_between'])
        @php($position=0)
        @foreach($d['sections'] as $section)
            @php($cat=\App\Models\Category::find($section['category_id']))
            @if($cat)
                @php($stories=$cat->articles()->visible()->when(in_array($section['layout'],['video','shorts'],true),fn($q)=>$q->where(fn($v)=>$v->whereNotNull('youtube_id')->when(\App\Editorial\DemoNews::allowed(),fn($v)=>$v->orWhere(fn($demo)=>$demo->where('is_demo',true)->where('demo_media_type',$section['layout'])))))->with('category')->latest('published_at')->limit(in_array($section['layout'],['wide','grid4','shorts'],true)?5:6)->get())
                @if($stories->isNotEmpty())
                    @php($position=$loop->iteration)
                    <section class="theme-section block-{{ $section['layout'] }}">
                        <div class="section-heading">
                            <h2>{{ $section['title']?:$cat->name_ne }} <span class="heading-mark" aria-hidden="true"></span></h2>
                            <a class="small-link section-more" href="{{ route('category',$cat->slug) }}" aria-label="All {{ $cat->name_en }} stories">सबै <span aria-hidden="true">→</span></a>
                        </div>
                        <div class="section-grid">
                            @foreach($stories as $item)
                                @include('themes.story',['lead'=>in_array($section['layout'],['feature','spotlight','wide'],true)&&$loop->first,'excerpt'=>false,'programme'=>$section['layout']==='video','short'=>$section['layout']==='shorts'])
                            @endforeach
                        </div>
                    </section>
                    @if($isLead)
                        @include('advertisement',['placement'=>'home_after_'.$position])
                        @include('advertisement',['placement'=>'home_after_'.$position.'_extra'])
                    @endif
                @endif
            @endif
        @endforeach
        @if($isLead)
            </div>
        @endif
    @else
        <div class="empty"><span class="eyebrow">{{ $d['name'] }}</span><h2>समाचार चाँडै प्रकाशित हुनेछन्</h2><p>No published stories yet.</p></div>
    @endif
    @include('advertisement',['placement'=>'home_bottom'])
@endif
<div class="pagination">
    @if($articles->previousPageUrl())
        <a class="button secondary" href="{{ $articles->previousPageUrl() }}">← Previous</a>
    @endif
    @if($articles->nextPageUrl())
        <a class="button secondary" href="{{ $articles->nextPageUrl() }}">Next →</a>
    @endif
</div>
@endsection