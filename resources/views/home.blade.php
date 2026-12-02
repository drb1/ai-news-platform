@extends('layout')
@php
    $d=app(\App\Themes\Design::class)->current();
    $isLead=$d['template']==='lead';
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
            <div class="breaking-bar"><strong>ताजा अपडेट</strong><a href="{{ route('article',$hero->slug) }}">{{ $hero->title }}</a>@if($d['show_date'])<time>{{ now()->format('d M Y') }}</time>@endif</div>
            <section class="headline-stack" aria-label="प्रमुख समाचार">
                @foreach($articles->take(3) as $item)
                    <h1 class="{{ $loop->first?'first-headline':'support-headline' }}"><a href="{{ route('article',$item->slug) }}">{{ $item->title }}</a></h1>
                @endforeach
                <a class="hero-visual" href="{{ route('article',$hero->slug) }}" aria-label="{{ $hero->title }}">
                    @if($hero->image_path)
                        <img src="{{ route('article.image',$hero->slug) }}" alt="" fetchpriority="high">
                    @else
                        <div class="image-placeholder">{{ $d['name'] }}</div>
                    @endif
                    <span class="hero-label">प्रमुख समाचार <span>↗</span></span>
                </a>
            </section>
            @include('advertisement',['placement'=>'home_top'])
            <section class="theme-section latest-strip">
                <div class="section-heading"><h2>ताजा समाचार</h2><span class="section-dot" aria-hidden="true"></span></div>
                <div class="latest-scroll">
                    @foreach($articles->take(9) as $item)
                        <a href="{{ route('article',$item->slug) }}" class="latest-tile"><span class="eyebrow">{{ $item->category->name_ne }}</span><strong>{{ $item->title }}</strong><time>{{ $item->published_at->format('d M · H:i') }}</time></a>
                    @endforeach
                </div>
            </section>
        @else
            <section class="theme-section"><div class="section-heading"><h1>प्रमुख समाचार</h1></div><div class="lead-grid">@foreach($articles->take(3) as $item) @include('themes.story',['lead'=>$loop->first,'excerpt'=>$loop->first]) @endforeach</div></section>
            @if($articles->count()>3)
                <section class="theme-section"><div class="section-heading"><h2>ताजा समाचार</h2></div><div class="more-grid">@foreach($articles->skip(3) as $item) @include('themes.story',['lead'=>false,'excerpt'=>false]) @endforeach</div></section>
            @endif
        @endif
        @include('advertisement',['placement'=>'home_between'])
        @foreach($d['sections'] as $section)
            @php($cat=\App\Models\Category::find($section['category_id']))
            @if($cat)
                @php($stories=$cat->articles()->visible()->when(in_array($section['layout'],['video','shorts'],true),fn($q)=>$q->where(fn($v)=>$v->whereNotNull('youtube_id')->when(\App\Editorial\DemoNews::allowed(),fn($v)=>$v->orWhere(fn($demo)=>$demo->where('is_demo',true)->where('demo_media_type',$section['layout'])))))->with('category')->latest('published_at')->limit(6)->get())
                @if($stories->isNotEmpty())
                    <section class="theme-section block-{{ $section['layout'] }}">
                        <div class="section-heading"><h2>{{ $section['title']?:$cat->name_ne }}</h2><a class="small-link" href="{{ route('category',$cat->slug) }}">सबै <span aria-hidden="true">→</span></a></div>
                        <div class="section-grid">
                            @foreach($stories as $item)
                                @include('themes.story',['lead'=>$section['layout']==='feature'&&$loop->first,'excerpt'=>false])
                            @endforeach
                        </div>
                    </section>
                @endif
            @endif
        @endforeach
    @else
        <div class="empty"><span class="eyebrow">{{ $d['name'] }}</span><h2>समाचार चाँडै प्रकाशित हुनेछन्</h2><p>No published stories yet.</p></div>
    @endif
    @include('advertisement',['placement'=>'home_bottom'])
@endif
<div class="pagination">@if($articles->previousPageUrl())<a class="button secondary" href="{{ $articles->previousPageUrl() }}">← Previous</a>@endif @if($articles->nextPageUrl())<a class="button secondary" href="{{ $articles->nextPageUrl() }}">Next →</a>@endif</div>
@endsection