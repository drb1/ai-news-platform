@extends('layout')
@php
    $original=$article->sourceLanguage()===($english?'en':'ne');
    $headline=$article->editionTitle($english);
    $body=$article->editionBody($english);
    $format=$article->editionFormat($english);
    $readingMinutes=\App\Editorial\ArticleText::readingMinutes($body,$format);
    $readingLabel=$english?$readingMinutes.' min read':strtr((string)$readingMinutes,array_combine(str_split('0123456789'),['०','१','२','३','४','५','६','७','८','९'])).' मिनेट पढाइ';
    $summary=$article->approved('summary');
    $summaryPoints=$original?($summary?->payload['points']??[]):($translation?->payload['summary_points']??[]);
    $audioKind=$english?'audio_en':'audio';
    $audio=$article->approved($audioKind);
    if($audio&&!\App\Editorial\Narration::matches($article,$audioKind,$audio->payload))$audio=null;
    $shareUrl=\App\Editorial\ArticleSocialPreview::articleUrl($article,$english);
    $shareDescription=\Illuminate\Support\Str::limit(($original && $article->seo_description)?$article->seo_description:\App\Editorial\ArticleText::plain($body,$format),160);
    $editionImage=$article->editionImage($english);$editionCredit=$article->editionCredit($english);
    $readerImage=$editionImage?\App\Editorial\CentralMedia::featured($article,$english,true,false):null;
    $shareImage=\App\Editorial\ArticleSocialPreview::imageUrl($article,$english);
    $shareSite=app(\App\Themes\Design::class)->current()['name'];
@endphp
@section('lang', $english?'en':'ne')
@section('title', $headline.' | '.app(\App\Themes\Design::class)->current()['name'])
@section('description', $shareDescription)
@section('meta')
<meta property="og:type" content="article">
<meta property="og:site_name" content="{{ $shareSite }}">
<meta property="og:title" content="{{ $headline }}">
<meta property="og:description" content="{{ $shareDescription }}">
<meta property="og:url" content="{{ $shareUrl }}">
<meta property="og:locale" content="{{ $english?'en_GB':'ne_NP' }}">
<meta property="og:image" content="{{ $shareImage }}">
@if(str_starts_with($shareImage,'https://'))
<meta property="og:image:secure_url" content="{{ $shareImage }}">
@endif
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="{{ \App\Editorial\ArticleSocialPreview::WIDTH }}">
<meta property="og:image:height" content="{{ \App\Editorial\ArticleSocialPreview::HEIGHT }}">
<meta property="og:image:alt" content="{{ $headline }}">
<meta property="article:published_time" content="{{ $article->published_at->toAtomString() }}">
<meta property="article:modified_time" content="{{ $article->updated_at->toAtomString() }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $headline }}">
<meta name="twitter:description" content="{{ $shareDescription }}">
<meta name="twitter:image" content="{{ $shareImage }}">
<meta name="twitter:image:alt" content="{{ $headline }}">
@if($article->is_demo)
<meta name="robots" content="noindex,nofollow">
@endif
<link rel="canonical" href="{{ $shareUrl }}">
@if($article->hasEdition(false))
<link rel="alternate" hreflang="ne" href="{{ \App\Editorial\ArticleSocialPreview::articleUrl($article,false) }}">
@endif
@if($article->hasEdition(true))
<link rel="alternate" hreflang="en" href="{{ \App\Editorial\ArticleSocialPreview::articleUrl($article,true) }}">
@endif
<script src="/js/article-sticky-ads.js?v=4" defer></script>
@include('themes.breadcrumbs-json',['crumbs'=>[['name'=>$english?'Home':'गृहपृष्ठ','url'=>route($english?'home.en':'home')],['name'=>$english?$article->category->name_en:$article->category->name_ne,'url'=>route($english?'category.en':'category',$article->category->slug)],['name'=>$headline,'url'=>$shareUrl]]])
@if(!$article->is_demo)
<script type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'NewsArticle','headline'=>$headline,'description'=>$shareDescription,'datePublished'=>$article->published_at->toAtomString(),'dateModified'=>$article->updated_at->toAtomString(),'inLanguage'=>$english?'en':'ne','mainEntityOfPage'=>$shareUrl,'author'=>['@type'=>'Person','name'=>$article->byline()],'publisher'=>['@type'=>'Organization','name'=>$shareSite],'image'=>$shareImage?[$shareImage]:[]],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) !!}</script>
@endif
@endsection
@section('content')
@php
    $articleDesign=app(\App\Themes\Design::class)->current();
    $isNepalHd=$articleDesign['template']==='nepal-hd';
    $adService=app(\App\Editorial\PublicAdvertisements::class);
    $verticalRails=[];
    $verticalStyles=[];
    // Known dimensions are resolved before rendering, not when a browser starts playback.
    foreach(\App\Themes\Design::ARTICLE_VERTICAL_SLOTS as $side=>$placement){
        $banners=$adService->banners($placement,$articleDesign);
        if($banners->isEmpty())continue;
        $verticalRails[$side]=$placement;
        $factor=max(.01,$banners->sum(fn($banner)=>1/\App\Editorial\AdCreative::layoutRatio(\App\Editorial\AdCreative::articlePresentation($banner->media)['dimensions'],$placement)));
        $verticalStyles[]="--article-{$side}-factor:".$factor;
        $verticalStyles[]="--article-{$side}-gaps:".(max(0,$banners->count()-1)*4)."px";
    }
    $hasVerticalAds=!empty($verticalRails);
    $hasArticleSidebar=$isNepalHd||$hasVerticalAds;
@endphp
<script>
(()=>{const header=document.querySelector('.site-header'),root=document.documentElement;if(!header)return;const style=getComputedStyle(header);const anchor=['sticky','fixed'].includes(style.position)?Math.max(0,Math.ceil(header.getBoundingClientRect().height+(parseFloat(style.top)||0))):0;root.style.setProperty('--article-ad-anchor',anchor+'px');root.style.setProperty('--article-ad-available',Math.max(1,Math.floor(Math.min(innerHeight,root.clientHeight||innerHeight,window.visualViewport?.height||innerHeight))-anchor-8)+'px');})();
</script>
@if($hasArticleSidebar)
<div class="article-sidebar-layout{{ $isNepalHd?' nnh-article-layout':'' }}{{ $hasVerticalAds?' has-vertical-ad':'' }}" @if($hasVerticalAds) style="{{ implode(';',$verticalStyles) }}" @endif>
    <div class="article-sidebar-main{{ $isNepalHd?' nnh-article-column':'' }}">
@endif
<article class="article-page" data-gallery>
    @include('advertisement',['placement'=>'article_top'])
    @if($articleDesign['article_show_category'])
        <a class="eyebrow article-category-label" href="{{ \App\Themes\Edition::route('category',$article->category->slug) }}">{{ $english?$article->category->name_en:$article->category->name_ne }}</a>
    @endif
    <h1>{{ $headline }}</h1>
@if($article->sponsor_name)<div class="sponsored-disclosure">{{ $english?'Sponsored content · Paid partnership with':'प्रायोजित सामग्री · प्रायोजक' }} <strong>{{ $article->sponsor_name }}</strong>@if($article->sponsor_url) · <a href="{{ $article->sponsor_url }}" rel="sponsored noopener noreferrer" target="_blank">{{ $english?'Sponsor website':'प्रायोजकको वेबसाइट' }}</a>@endif</div>@endif
<div class="article-utility"><div class="article-meta">
@if($articleDesign['article_show_author']||$articleDesign['article_show_date'])
    <div class="article-byline-date">
        @if($articleDesign['article_show_author'])<span class="article-author">{{ $article->byline() }}</span>@endif
        @if($articleDesign['article_show_date'])<time class="article-date" datetime="{{ $article->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($article->published_at,false,true) }} {{ $article->published_at->copy()->setTimezone(\App\Themes\Edition::timezone())->format('T') }}</time>@endif
    </div>
@endif
<span class="article-reading-time" title="{{ $english?'Estimated reading time':'अनुमानित पढ्ने समय' }}"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>{{ $readingLabel }}</span></span></div>
@include('themes.share')
@if($translation)<a class="button secondary edition-article" href="{{ $article->publicUrl(!$english) }}">{{ $english?'नेपालीमा पढ्नुहोस्':'Read in English' }} ↗</a>@endif
</div>
@if($article->retainedEdition($english))
    <p class="edition-notice" role="note">{{ $english?'You are reading an earlier approved English edition. The updated translation is awaiting editorial review.':'यो पहिले स्वीकृत नेपाली संस्करण हो। नयाँ अनुवाद सम्पादकीय समीक्षामा छ।' }}</p>
@endif
@if(is_string($article->youtube_id) && preg_match('/^[A-Za-z0-9_-]{11}$/D',$article->youtube_id))
    @include('themes.article-video',['videoId'=>$article->youtube_id,'videoTitle'=>$headline])
@elseif($editionImage)
    <figure>
        <img class="article-image" @if($responsiveSources=\App\Editorial\NewsImage::srcset($readerImage)) srcset="{{ $responsiveSources }}" sizes="(max-width: 900px) 96vw, 900px" @endif src="{{ $readerImage }}" alt="{{ $headline }}" data-gallery-image decoding="async" fetchpriority="high">
        @if($editionCredit)
            <figcaption>{{ $editionCredit==='AI-generated illustration'?($english?'Digitally generated illustration (not a photograph)':'डिजिटल रूपमा सिर्जित चित्र (वास्तविक तस्बिर होइन)'):'Photo: '.$editionCredit }}</figcaption>
        @endif
    </figure>
@endif



@if($audio)
    <div class="article-tools">
        <span class="audio-label">{{ $english?'Listen to this article':'समाचार सुन्नुहोस्' }}</span>
    </div>
    <div class="audio-box">
        <span class="eyebrow">{{ $english?'ENGLISH AUDIO':'नेपाली अडियो' }}</span>
        <audio controls preload="none" src="{{ route('article.audio',['article'=>$article->slug,'edition'=>$english?'en':'ne']) }}">Audio is not supported by your browser.</audio>
        <small>{{ $english?'Synthetic narration.':'कृत्रिम आवाजमा वाचन।' }}</small>
    </div>
@endif

@if($summaryPoints)
<section class="summary">
    <h2>{{ $english?'Article summary':'समाचार सारांश' }}</h2>
    <ul>
    @foreach($summaryPoints as $point)
        <li>{{ $point }}</li>
    @endforeach
    </ul>
</section>
@endif

<div class="article-body formatted">
@foreach(app(\App\Editorial\ArticleBlocks::class)->forReader($article,$body,$english) as $block)
    @if($block['type']==='text')
        {!! $block['html'] !!}
    @elseif($block['type']==='image')
        @php($inlineImageUrl=\App\Editorial\CentralMedia::inline($article,(int)$block['asset']->id,$english))
         <figure class="inline-news-image"><img @if($responsiveSources=\App\Editorial\NewsImage::srcset($inlineImageUrl)) srcset="{{ $responsiveSources }}" sizes="(max-width: 900px) 96vw, 900px" @endif src="{{ $inlineImageUrl }}" alt="{{ $block['asset']->alt_text??'' }}" data-gallery-image loading="lazy" decoding="async"><figcaption>{{ $block['caption'] }} @if($block['asset']->credit) · {{ $block['asset']->credit }} @endif</figcaption></figure>
    @else
        @include('advertisement',['placement'=>$block['slot']])
    @endif
@endforeach
</div> @include('advertisement',['placement'=>'article_bottom'])
</article>
@include('themes.gallery')
@include('themes.comments')
@if($hasArticleSidebar)
    </div>
    @foreach($verticalRails as $side=>$placement)
        <aside class="article-sidebar-rail article-sidebar-{{ $side }}" data-article-ad-side="{{ $side }}">
            <div class="article-vertical-track">
                <div class="article-vertical-ads" data-article-vertical-ads>
                    @include('advertisement',['placement'=>$placement])
                </div>
            </div>
        </aside>
    @endforeach
    @if($isNepalHd&&!$hasVerticalAds)
        <aside class="article-sidebar-rail nnh-article-sidebar">
            @include('themes.related')
        </aside>
    @endif
</div>
@endif
@if(!$isNepalHd||$hasVerticalAds)
    @include('themes.related')
@endif
@endsection
